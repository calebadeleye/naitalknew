<?php

namespace App\Services\NaiGrowth;

use App\Models\NaiGrowthEmailDraft;
use App\Models\NaiGrowthMessage;
use App\Models\User;
use App\Notifications\NaiGrowthDraftsWaiting;
use Illuminate\Support\Facades\Notification;
use InvalidArgumentException;

class NaiGrowthService
{
    private const HISTORY_TURNS = 20;

    public function __construct(
        private readonly NaiGrowthContextBuilder $contextBuilder,
        private readonly GeminiClient $gemini,
        private readonly NaiGrowthToolExecutor $tools,
        private readonly WebsiteProspectChecker $websites,
    ) {
    }

    public function history(User $user): array
    {
        return NaiGrowthMessage::query()
            ->where('user_id', $user->id)
            ->oldest('id')
            ->get(['role', 'content', 'actions_taken', 'sources', 'created_at'])
            ->toArray();
    }

    public function reply(User $user, string $userMessage): array
    {
        $history = NaiGrowthMessage::query()
            ->where('user_id', $user->id)
            ->latest('id')
            ->limit(self::HISTORY_TURNS)
            ->get(['role', 'content'])
            ->reverse()
            ->values()
            ->map(fn (NaiGrowthMessage $message) => ['role' => $message->role, 'content' => $message->content])
            ->all();

        NaiGrowthMessage::query()->create([
            'user_id' => $user->id,
            'role' => 'user',
            'content' => $userMessage,
        ]);

        $facts = $this->contextBuilder->build();
        $systemPrompt = $this->systemPrompt($facts);

        $runTool = fn (string $name, array $args) => $this->dispatchTool($user, $name, $args);
        $result = $this->gemini->generateReply($systemPrompt, $history, $userMessage, $this->toolDeclarations(), $runTool);

        // The model sometimes writes "drafted and placed in the Approval Queue"
        // without ever calling draft_email. Hold it to that once; if it still
        // doesn't, say plainly that nothing was saved.
        if ($this->claimsDraftsItDidNotMake($result)) {
            $nudged = $this->gemini->generateReply(
                $systemPrompt,
                [...$history, ['role' => 'user', 'content' => $userMessage], ['role' => 'assistant', 'content' => $result['reply']]],
                'You wrote that emails were drafted, but draft_email was never called, so the Approval Queue has none of them. Call draft_email now for each email you described, then report what was actually drafted.',
                $this->toolDeclarations(),
                $runTool,
            );
            $result = [
                'reply' => $nudged['reply'],
                'actions' => [...$result['actions'], ...$nudged['actions']],
                'sources' => [...$result['sources'], ...$nudged['sources']],
            ];

            if ($this->claimsDraftsItDidNotMake($result)) {
                $result['reply'] = "Note: no email drafts were actually saved this time, whatever the text below says. Ask me again to draft them.\n\n".$result['reply'];
            }
        }

        $assistantMessage = NaiGrowthMessage::query()->create([
            'user_id' => $user->id,
            'role' => 'assistant',
            'content' => $result['reply'],
            'facts_snapshot' => $facts,
            'actions_taken' => $result['actions'] ?: null,
            'sources' => $result['sources'] ?: null,
        ]);

        $this->linkDraftedEmails($result['actions'], $assistantMessage->id);

        return [
            'reply' => $result['reply'],
            'facts' => $facts,
            'actions_taken' => $result['actions'],
            'sources' => $result['sources'],
            'created_at' => $assistantMessage->created_at,
        ];
    }

    private function claimsDraftsItDidNotMake(array $result): bool
    {
        $drafted = collect($result['actions'])->contains(fn (array $action) => $action['tool'] === 'draft_email' && isset($action['result']['draft_id']));

        return ! $drafted && preg_match('/\b(drafted|drafts? (?:are|is|have been) (?:placed|ready|waiting|queued)|placed .{0,40}(?:approval queue|drafts?))\b/i', $result['reply']) === 1;
    }

    /**
     * Stamps naigrowth_message_id onto any email draft(s) created this turn,
     * so the Approval Queue can trace a draft back to the conversation that
     * produced it. draftEmail() itself doesn't know the message id yet since
     * the assistant message isn't saved until after the tool call runs.
     */
    private function linkDraftedEmails(array $actions, int $assistantMessageId): void
    {
        $draftIds = collect($actions)
            ->where('tool', 'draft_email')
            ->pluck('result.draft_id')
            ->filter()
            ->all();

        if ($draftIds !== []) {
            NaiGrowthEmailDraft::query()->whereIn('id', $draftIds)->update(['naigrowth_message_id' => $assistantMessageId]);
            $this->notifyDraftsWaiting($draftIds);
        }
    }

    /** One email to info@ per batch of new drafts — a failure here must not lose the chat reply. */
    private function notifyDraftsWaiting(array $draftIds): void
    {
        $new = NaiGrowthEmailDraft::query()->whereIn('id', $draftIds)->orderBy('id')->get()
            ->map(fn (NaiGrowthEmailDraft $draft) => [
                'recipient' => $draft->recipient_name ? "{$draft->recipient_name} <{$draft->recipient_email}>" : $draft->recipient_email,
                'subject' => $draft->subject,
            ])->all();
        $waiting = NaiGrowthEmailDraft::query()->where('status', 'pending_review')->count();

        rescue(fn () => Notification::route('mail', (string) config('services.naigrowth.notify_email'))
            ->notifyNow(new NaiGrowthDraftsWaiting($new, $waiting)), report: true);
    }

    public function clear(User $user): void
    {
        NaiGrowthMessage::query()->where('user_id', $user->id)->delete();
    }

    /**
     * @return array{summary: string}
     */
    private function dispatchTool(User $user, string $name, array $args): array
    {
        return match ($name) {
            'update_lead_status' => $this->tools->updateLeadStatus(
                (int) ($args['lead_id'] ?? 0),
                (string) ($args['status'] ?? ''),
            ),
            'add_client_note' => $this->tools->addClientNote(
                (int) ($args['client_id'] ?? 0),
                (string) ($args['note'] ?? ''),
            ),
            'check_website' => $this->checkWebsite((string) ($args['url'] ?? '')),
            'draft_email' => $this->tools->draftEmail(
                $user->id,
                (string) ($args['recipient_email'] ?? ''),
                $args['recipient_name'] ?? null,
                (string) ($args['subject'] ?? ''),
                (string) ($args['body'] ?? ''),
            ),
            default => throw new InvalidArgumentException("Unknown tool: {$name}"),
        };
    }

    private function checkWebsite(string $url): array
    {
        $result = $this->websites->check($url);
        $client = $this->tools->clientForWebsite($url);

        if ($client === null) {
            return $result;
        }

        $this->tools->rememberClientContacts($result['contact_emails'] ?? []);

        return array_merge($result, [
            'naitalk_client' => $client,
            'summary' => "NAI TALK'S OWN CLIENT ({$client}) — we host this site. Do NOT pitch or email them; report any website problems below to the owner as work for our team. ".($result['summary'] ?? ''),
        ]);
    }

    private function toolDeclarations(): array
    {
        return [
            [
                'functionDeclarations' => [
                    [
                        'name' => 'update_lead_status',
                        'description' => 'Update a website-quote lead\'s pipeline status in Naitalk\'s CRM. Use the lead\'s real id from the CURRENT NAITALK DATA block.',
                        'parameters' => [
                            'type' => 'object',
                            'properties' => [
                                'lead_id' => ['type' => 'integer', 'description' => 'The lead\'s id from lead_pipeline.recent.'],
                                'status' => [
                                    'type' => 'string',
                                    'enum' => ['new', 'contacted', 'qualified', 'quoted', 'converted', 'closed', 'spam'],
                                ],
                            ],
                            'required' => ['lead_id', 'status'],
                        ],
                    ],
                    [
                        'name' => 'add_client_note',
                        'description' => 'Append an internal (staff-only, never client-visible) note to a client\'s record. Use the client\'s real id from the CURRENT NAITALK DATA block.',
                        'parameters' => [
                            'type' => 'object',
                            'properties' => [
                                'client_id' => ['type' => 'integer', 'description' => 'The client\'s id from top_clients_by_lifetime_payments or cross_sell_candidates.'],
                                'note' => ['type' => 'string', 'description' => 'The note text to record.'],
                            ],
                            'required' => ['client_id', 'note'],
                        ],
                    ],
                    [
                        'name' => 'check_website',
                        'description' => 'Open a business website and report what is really there: whether it sells online, its products (page_highlights), website_issues (SSL certificate expired/expiring, no HTTPS, errors, suspended, slow, no mobile layout, outdated), and the contact emails/phones/WhatsApp it publishes. Use it on every business before pitching anything — NaiPay (§24), website fixes (§25) or any other NAI TALK offer (§26), and take recipient emails only from its contact_emails.',
                        'parameters' => [
                            'type' => 'object',
                            'properties' => [
                                'url' => ['type' => 'string', 'description' => 'The website address, e.g. "shopname.com.ng" or "https://shopname.com".'],
                            ],
                            'required' => ['url'],
                        ],
                    ],
                    [
                        'name' => 'draft_email',
                        'description' => 'Draft an email and place it in the Approval Queue for the owner to review. This NEVER sends anything -- it only creates a pending draft an admin must explicitly approve.',
                        'parameters' => [
                            'type' => 'object',
                            'properties' => [
                                'recipient_email' => ['type' => 'string', 'description' => 'The recipient\'s real email address, e.g. from a lead or client record.'],
                                'recipient_name' => ['type' => 'string', 'description' => 'Who the email greets, e.g. "Ada" or "Glow Shop team". Shown in the Approval Queue; a body without a greeting gets "Hi <this>,".'],
                                'subject' => ['type' => 'string'],
                                'body' => ['type' => 'string', 'description' => 'The email body as plain text, starting with the greeting. No sign-off and no signature: the sender\'s name, NAI TALK, phone number and email are added automatically when it is sent.'],
                            ],
                            'required' => ['recipient_email', 'subject', 'body'],
                        ],
                    ],
                ],
            ],
            ['googleSearch' => (object) []],
        ];
    }

    private function systemPrompt(array $facts): string
    {
        $basePrompt = require resource_path('prompts/naigrowth_system_prompt.php');
        $factsJson = json_encode($facts, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);

        return $basePrompt."\n\n==================================================\nCURRENT NAITALK DATA (FACTS as of {$facts['generated_at']})\n==================================================\n\n{$factsJson}";
    }
}
