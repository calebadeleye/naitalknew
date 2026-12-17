<?php

namespace App\Services\NaiGrowth;

use App\Models\Client;
use App\Models\HostingService;
use App\Models\NaiGrowthEmailDraft;
use App\Models\WebsiteQuoteRequest;
use InvalidArgumentException;

/**
 * The only place NaiGrowth actually mutates Naitalk's data.
 *
 * updateLeadStatus and addClientNote are internal record-keeping — not
 * external sends, spend, or contractual commitments — so they run
 * automatically. draftEmail is different: it only ever writes a
 * pending_review row. Nothing is sent until an admin explicitly approves it
 * from the Approval Queue (NaiGrowthEmailDraftController::approve) — sending
 * external email is a Category C action per the system prompt's own rules.
 */
class NaiGrowthToolExecutor
{
    // Mirrors WebsiteQuoteController::STATUSES so NaiGrowth can't set a lead
    // to a status the rest of the admin UI doesn't understand.
    private const LEAD_STATUSES = ['new', 'contacted', 'qualified', 'quoted', 'converted', 'closed', 'spam'];

    /** Emails found on our own clients' sites during this request — never pitched. */
    private array $clientContactEmails = [];

    /**
     * The NAI TALK client a website belongs to, if we host it. Our clients are
     * never cold-pitched; their website problems are work for our team.
     */
    public function clientForWebsite(string $url): ?string
    {
        $host = $this->bareHost($url);

        if ($host === '') {
            return null;
        }

        $service = HostingService::query()
            ->with('client.user')
            ->whereIn('primary_domain', [$host, "www.{$host}"])
            ->first();

        return $service ? ($service->client?->company_name ?: $service->client?->user?->name ?: "client #{$service->client_id}") : null;
    }

    /** @param  array<int, string>  $emails */
    public function rememberClientContacts(array $emails): void
    {
        foreach ($emails as $email) {
            $this->clientContactEmails[] = strtolower(trim($email));
        }
    }

    private function clientOwning(string $email): ?string
    {
        if (in_array($email, $this->clientContactEmails, true)) {
            return 'a NAI TALK client (this address is on their website)';
        }

        if ($client = $this->clientForWebsite((string) substr(strrchr($email, '@') ?: '', 1))) {
            return $client;
        }

        $owner = Client::query()
            ->with('user')
            ->where(fn ($query) => $query
                ->whereRaw('LOWER(support_email) = ?', [$email])
                ->orWhereRaw('LOWER(billing_email) = ?', [$email])
                ->orWhereHas('user', fn ($user) => $user->whereRaw('LOWER(email) = ?', [$email])))
            ->first();

        return $owner ? ($owner->company_name ?: $owner->user?->name ?: "client #{$owner->id}") : null;
    }

    private function bareHost(string $url): string
    {
        $url = trim(strtolower($url));
        $host = (string) (parse_url(str_contains($url, '://') ? $url : "https://{$url}", PHP_URL_HOST) ?? '');

        return (string) preg_replace('/^www\./', '', $host);
    }

    /**
     * @return array{summary: string, lead: array}
     */
    public function updateLeadStatus(int $leadId, string $status): array
    {
        if (! in_array($status, self::LEAD_STATUSES, true)) {
            throw new InvalidArgumentException(
                "\"{$status}\" is not a valid lead status. Use one of: ".implode(', ', self::LEAD_STATUSES).'.'
            );
        }

        $lead = WebsiteQuoteRequest::query()->find($leadId);

        if (! $lead) {
            throw new InvalidArgumentException("No lead found with id {$leadId}.");
        }

        $lead->status = $status;

        if ($status === 'contacted' && ! $lead->contacted_at) {
            $lead->contacted_at = now();
        }

        if ($status === 'converted' && ! $lead->converted_at) {
            $lead->converted_at = now();
        }

        $lead->save();

        return [
            'summary' => "Marked lead #{$lead->id} ({$lead->name}) as {$status}.",
            'lead' => ['id' => $lead->id, 'name' => $lead->name, 'status' => $lead->status],
        ];
    }

    /**
     * @return array{summary: string, client: array}
     */
    public function addClientNote(int $clientId, string $note): array
    {
        $note = trim($note);

        if ($note === '') {
            throw new InvalidArgumentException('Note text cannot be empty.');
        }

        $client = Client::query()->find($clientId);

        if (! $client) {
            throw new InvalidArgumentException("No client found with id {$clientId}.");
        }

        $stamped = '['.now()->toDateTimeString().' — NaiGrowth] '.$note;
        $client->internal_notes = trim(($client->internal_notes ? $client->internal_notes."\n" : '').$stamped);
        $client->save();

        $clientName = $client->user?->name ?? $client->company_name ?? "Client #{$client->id}";

        return [
            'summary' => "Added a note to {$clientName}'s internal record.",
            'client' => ['id' => $client->id, 'name' => $clientName],
        ];
    }

    /** Our own pages a pitch may link to — a mistyped one (e.g. "www.naipay…") is a dead link. */
    public const OWN_PAGES = [
        'https://naipay.naitalk.com',
        'https://naipay.naitalk.com/for-sellers',
        'https://naipay.naitalk.com/how-it-works',
        'https://naipay.naitalk.com/fees',
        'https://www.naitalk.com',
        'https://www.naitalk.com/ssl-certificate',
        'https://www.naitalk.com/website-care-plans',
        'https://www.naitalk.com/website-design',
        'https://www.naitalk.com/web-hosting',
        'https://www.naitalk.com/seo-services',
        'https://www.naitalk.com/business-email-hosting',
        'https://www.naitalk.com/naitalk-call',
        'https://www.naitalk.com/portfolio',
        'https://www.naitalk.com/get-a-website',
        'https://www.naitalk.com/contact',
        'https://www.naitalk.com/domains',
    ];

    /**
     * The model often drops the greeting or puts the link after the closing
     * question; fix both so every draft reads the same way.
     */
    private function tidyBody(string $body, ?string $recipientName): string
    {
        $paragraphs = preg_split("/\n\s*\n/", trim(str_replace("\r\n", "\n", $body))) ?: [];
        $count = count($paragraphs);

        if ($count >= 2
            && preg_match('~https?://~', $paragraphs[$count - 1])
            && ! preg_match('~https?://~', $paragraphs[$count - 2])
            && str_ends_with(rtrim($paragraphs[$count - 2]), '?')) {
            [$paragraphs[$count - 2], $paragraphs[$count - 1]] = [$paragraphs[$count - 1], $paragraphs[$count - 2]];
        }

        if ($paragraphs !== [] && ! preg_match('/^(hi|hello|hey|dear|good (morning|afternoon|evening))\b/i', ltrim($paragraphs[0]))) {
            $name = trim((string) $recipientName);
            array_unshift($paragraphs, $name !== '' ? "Hi {$name}," : 'Hello,');
        }

        return implode("\n\n", $paragraphs);
    }

    private function assertOwnLinksExist(string $body): void
    {
        // Not preceded by "@" or a name character: caleb@naitalk.com is an address, not a link.
        preg_match_all('~(?<![@\w.-])(?:https?://)?(?:[a-z0-9-]+\.)*naitalk\.com[^\s<>"\')]*~i', $body, $found);

        foreach ($found[0] as $link) {
            $normalised = rtrim(strtolower($link), '/.,;:!?');
            $normalised = preg_match('~^https?://~', $normalised) ? (string) preg_replace('~^http://~', 'https://', $normalised) : 'https://'.$normalised;

            // naitalk.com/… redirects to www.naitalk.com/…, so both work.
            $normalised = (string) preg_replace('~^https://naitalk\.com~', 'https://www.naitalk.com', $normalised);

            if (in_array($normalised, self::OWN_PAGES, true)) {
                continue;
            }

            throw new InvalidArgumentException("The link \"{$link}\" is not one of our pages and would be dead. Use one of these exactly: ".implode(', ', self::OWN_PAGES).'.');
        }
    }

    /**
     * @return array{summary: string, draft_id: int}
     */
    public function draftEmail(
        int $creatorUserId,
        string $recipientEmail,
        ?string $recipientName,
        string $subject,
        string $body,
    ): array {
        $recipientEmail = strtolower(trim($recipientEmail));

        if (! filter_var($recipientEmail, FILTER_VALIDATE_EMAIL)) {
            throw new InvalidArgumentException("\"{$recipientEmail}\" is not a valid email address.");
        }

        if (trim($subject) === '' || trim($body) === '') {
            throw new InvalidArgumentException('Both subject and body are required to draft an email.');
        }

        if ($client = $this->clientOwning($recipientEmail)) {
            throw new InvalidArgumentException("{$recipientEmail} belongs to {$client}, one of NAI TALK's own clients. Never pitch our clients — report their website problems to the owner as work for our team instead.");
        }

        $this->assertOwnLinksExist($body);
        $body = $this->tidyBody($body, $recipientName);

        $earlier = NaiGrowthEmailDraft::query()
            ->where('recipient_email', $recipientEmail)
            ->whereIn('status', ['pending_review', 'queued', 'sending', 'sent', 'failed'])
            ->latest('id')
            ->first();

        // One pitch per business: a second cold email to the same address
        // annoys them and hurts the sending mailbox's reputation.
        if ($earlier) {
            throw new InvalidArgumentException($earlier->status === 'sent'
                ? "{$recipientEmail} was already emailed on {$earlier->sent_at?->toDateString()} (\"{$earlier->subject}\"). Don't draft another; any follow-up happens in the owner's mailbox thread."
                : "There is already an email to {$recipientEmail} ({$earlier->status}: \"{$earlier->subject}\").");
        }

        $draft = NaiGrowthEmailDraft::query()->create([
            'created_by_user_id' => $creatorUserId,
            'recipient_email' => $recipientEmail,
            'recipient_name' => $recipientName,
            'subject' => $subject,
            'body' => $body,
            'status' => 'pending_review',
        ]);

        $displayName = $recipientName ? "{$recipientName} <{$recipientEmail}>" : $recipientEmail;

        return [
            'summary' => "Drafted an email to {$displayName} — waiting for your approval in the Approval Queue.",
            'draft_id' => $draft->id,
        ];
    }
}
