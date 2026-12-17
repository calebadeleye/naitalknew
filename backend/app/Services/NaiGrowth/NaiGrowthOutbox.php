<?php

namespace App\Services\NaiGrowth;

use App\Models\NaiGrowthEmailDraft;
use App\Models\User;
use App\Notifications\NaiGrowthSendFailed;
use App\Services\NaiGrowth\Exceptions\SenderNotConnected;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Approved NaiGrowth emails: sent at once when the pace allows, otherwise
 * queued and sent by naigrowth:send-queued (every minute) as soon as it does.
 */
class NaiGrowthOutbox
{
    private const MAX_ATTEMPTS = 3;

    /** Prefix of last_error while the queue waits for the mailbox to be reconnected. */
    private const PAUSED = 'Paused: ';

    public function __construct(
        private readonly NaiGrowthSender $sender,
        private readonly NaiGrowthSendPacer $pacer,
    ) {
    }

    /**
     * @return array{status: string, message: string}
     *
     * @throws RuntimeException when sending now failed (the draft stays pending)
     */
    public function approve(NaiGrowthEmailDraft $draft, User $reviewer): array
    {
        $senderEmail = $this->sender->status()['email'];
        $wait = $this->pacer->reasonToWait($senderEmail);

        if ($wait !== null) {
            if (! $this->sender->status()['connected']) {
                throw new SenderNotConnected("Connect the sending mailbox ({$senderEmail}) above before sending.");
            }

            $draft->update(['status' => 'queued', 'queued_at' => now(), 'reviewed_by_user_id' => $reviewer->id, 'last_error' => null]);
            $position = NaiGrowthEmailDraft::query()->where('status', 'queued')->where('queued_at', '<=', $draft->queued_at)->count();

            return ['status' => 'queued', 'message' => "Queued (#{$position}) — {$wait}. It goes out automatically."];
        }

        $this->sender->send($draft);
        $draft->update(['status' => 'sent', 'sent_at' => now(), 'reviewed_by_user_id' => $reviewer->id, 'last_error' => null]);

        return ['status' => 'sent', 'message' => 'Sent.'];
    }

    /** Send queued emails while the pace allows. @return int emails sent */
    public function sendQueued(int $max = 3): int
    {
        $sent = 0;
        $senderEmail = $this->sender->status()['email'];

        while ($sent < $max && $this->pacer->reasonToWait($senderEmail, isQueuedItem: true) === null) {
            $draft = NaiGrowthEmailDraft::query()->where('status', 'queued')->orderBy('queued_at')->orderBy('id')->first();

            if (! $draft) {
                break;
            }

            // Claim it, so an overlapping run can't send it twice.
            if (NaiGrowthEmailDraft::query()->whereKey($draft->id)->where('status', 'queued')->update(['status' => 'sending']) !== 1) {
                continue;
            }

            // Work on the claimed row: putting it back to "queued" must be a real change.
            $draft->refresh();

            try {
                $this->sender->send($draft);
                $draft->update(['status' => 'sent', 'sent_at' => now(), 'last_error' => null]);
                $sent++;
            } catch (SenderNotConnected $exception) {
                // Nothing can go out until the mailbox is reconnected: put it back and stop.
                $draft->update(['status' => 'queued']);
                $this->alertOnce($draft, self::PAUSED.$exception->getMessage(), 'The queue is paused until the mailbox password is entered again in NaiGrowth → Approval Queue → Sending mailbox.');
                break;
            } catch (RuntimeException $exception) {
                report($exception);
                $attempts = $draft->send_attempts + 1;
                $failed = $attempts >= self::MAX_ATTEMPTS;
                $draft->update(['status' => $failed ? 'failed' : 'queued', 'send_attempts' => $attempts, 'last_error' => Str::limit($exception->getMessage(), 480)]);

                if ($failed) {
                    $this->alertOnce($draft, $exception->getMessage(), "It was tried {$attempts} times and has been taken out of the queue.");
                }

                break;
            }
        }

        return $sent;
    }

    private function alertOnce(NaiGrowthEmailDraft $draft, string $error, string $whatNow): void
    {
        // "Password changed" and then "not connected" are the same pause: one alert.
        if (str_starts_with($error, self::PAUSED) && str_starts_with((string) $draft->last_error, self::PAUSED)) {
            return;
        }

        $draft->update(['last_error' => Str::limit($error, 480)]);

        rescue(fn () => Notification::route('mail', (string) config('services.naigrowth.notify_email'))
            ->notifyNow(new NaiGrowthSendFailed($draft, $error, $whatNow)), report: true);
    }
}
