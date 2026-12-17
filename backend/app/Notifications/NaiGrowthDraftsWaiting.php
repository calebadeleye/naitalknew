<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Tells info@ that NaiGrowth has drafted emails waiting for someone to approve them. */
class NaiGrowthDraftsWaiting extends Notification
{
    /**
     * @param  array<int, array{recipient: string, subject: string}>  $newDrafts
     */
    public function __construct(
        public readonly array $newDrafts,
        public readonly int $totalWaiting,
    ) {
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $count = count($this->newDrafts);
        $message = (new MailMessage)
            ->subject($count === 1 ? 'NaiGrowth: 1 email draft waiting for approval' : "NaiGrowth: {$count} email drafts waiting for approval")
            ->line($count === 1 ? 'NaiGrowth has drafted a new email:' : "NaiGrowth has drafted {$count} new emails:");

        foreach (array_slice($this->newDrafts, 0, 15) as $draft) {
            $message->line("• {$draft['recipient']} — {$draft['subject']}");
        }

        if ($count > 15) {
            $message->line('…and '.($count - 15).' more.');
        }

        return $message
            ->line("{$this->totalWaiting} in total are waiting. Nothing is sent until someone reads and approves it.")
            ->action('Review in the Approval Queue', rtrim((string) config('app.frontend_url'), '/').'/admin/naigrowth');
    }
}
