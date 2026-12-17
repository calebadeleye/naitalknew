<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\NaiGrowthEmailDraft;
use App\Services\Greenmail\Exceptions\MailAuthenticationFailed;
use App\Services\Greenmail\Exceptions\MailServerUnavailable;
use App\Services\NaiGrowth\NaiGrowthOutbox;
use App\Services\NaiGrowth\NaiGrowthSendPacer;
use App\Services\NaiGrowth\NaiGrowthSender;
use Illuminate\Http\Request;
use RuntimeException;

class NaiGrowthEmailDraftController extends Controller
{
    public function __construct(
        private readonly NaiGrowthSender $sender,
        private readonly NaiGrowthOutbox $outbox,
        private readonly NaiGrowthSendPacer $pacer,
    ) {
    }

    /** @return array<string, mixed> */
    private function senderStatus(): array
    {
        return $this->sender->status() + [
            'pace' => $this->pacer->describe(),
            'queued' => NaiGrowthEmailDraft::query()->where('status', 'queued')->count(),
        ];
    }

    public function index()
    {
        return response()->json([
            'data' => NaiGrowthEmailDraft::query()->latest('id')->get(),
        ]);
    }

    /** Who approved emails come from, and whether the mailbox is connected. */
    public function sender()
    {
        return response()->json(['data' => $this->senderStatus()]);
    }

    public function updateSender(Request $request)
    {
        $validated = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:40'],
            'password' => ['nullable', 'string', 'max:255'],
        ]);

        try {
            $this->sender->save($validated['email'], $validated['name'], (string) ($validated['phone'] ?? ''), $validated['password'] ?? null);
        } catch (MailAuthenticationFailed) {
            return response()->json(['message' => "That password didn't open {$validated['email']}. Use the password you sign in to GreenMail with."], 422);
        } catch (MailServerUnavailable) {
            return response()->json(['message' => 'The mail server is not responding. Please try again in a moment.'], 503);
        }

        return response()->json(['data' => $this->senderStatus()]);
    }

    public function update(Request $request, NaiGrowthEmailDraft $naiGrowthEmailDraft)
    {
        if ($naiGrowthEmailDraft->status !== 'pending_review') {
            return response()->json(['message' => 'Only a pending draft can be edited.'], 422);
        }

        $validated = $request->validate([
            'subject' => ['required', 'string', 'max:255'],
            'body' => ['required', 'string'],
        ]);

        $naiGrowthEmailDraft->update($validated);

        return response()->json(['data' => $naiGrowthEmailDraft->refresh()]);
    }

    public function approve(Request $request, NaiGrowthEmailDraft $naiGrowthEmailDraft)
    {
        // A failed email can be approved again, which puts it back in line.
        if (! in_array($naiGrowthEmailDraft->status, ['pending_review', 'failed'], true)) {
            return response()->json(['message' => 'This draft has already been '.$naiGrowthEmailDraft->status.'.'], 422);
        }

        $naiGrowthEmailDraft->update(['send_attempts' => 0]);

        try {
            $result = $this->outbox->approve($naiGrowthEmailDraft, $request->user());
        } catch (RuntimeException $exception) {
            report($exception);

            return response()->json(['message' => "Could not send this email — {$exception->getMessage()}"], 502);
        }

        return response()->json(['data' => $naiGrowthEmailDraft->refresh(), 'message' => $result['message']]);
    }

    public function discard(Request $request, NaiGrowthEmailDraft $naiGrowthEmailDraft)
    {
        // Queued and failed emails haven't gone out, so they can still be dropped.
        if (! in_array($naiGrowthEmailDraft->status, ['pending_review', 'queued', 'failed'], true)) {
            return response()->json(['message' => 'This draft has already been '.$naiGrowthEmailDraft->status.'.'], 422);
        }

        $naiGrowthEmailDraft->update([
            'status' => 'discarded',
            'reviewed_by_user_id' => $request->user()->id,
        ]);

        return response()->json(['data' => $naiGrowthEmailDraft->refresh()]);
    }
}
