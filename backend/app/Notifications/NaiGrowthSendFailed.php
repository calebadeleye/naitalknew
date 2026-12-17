<?php

namespace App\Notifications;

use App\Models\NaiGrowthEmailDraft;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Tells info@ that an approved NaiGrowth email could not go out. */
class NaiGrowthSendFailed extends Notification
{
    public function __construct(
        public readonly NaiGrowthEmailDraft $draft,
        public readonly string $error,
        public readonly string $whatNow,
    ) {
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject("NaiGrowth: an approved email couldn't be sent ({$this->draft->recipient_email})")
            ->line("The email \"{$this->draft->subject}\" to {$this->draft->recipient_email} could not be sent.")
            ->line("Reason: {$this->error}")
            ->line($this->whatNow)
            ->action('Open NaiGrowth', rtrim((string) config('app.frontend_url'), '/').'/admin/naigrowth');
    }
}
