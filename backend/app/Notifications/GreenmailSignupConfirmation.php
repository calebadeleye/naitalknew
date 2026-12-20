<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * "Please confirm your subscription" for a Green Mail sign-up form on a
 * customer's website. Replies go to the mailbox that owns the list. Sent
 * straight away (not queued).
 */
class GreenmailSignupConfirmation extends Notification
{
    use Queueable;

    public function __construct(
        public readonly string $listTitle,
        public readonly string $owner,
        public readonly string $confirmUrl,
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject("Please confirm your subscription to {$this->listTitle}")
            ->replyTo($this->owner)
            ->greeting('Almost done!')
            ->line("Someone — hopefully you — asked to get emails from **{$this->listTitle}** at this address.")
            ->action('Yes, subscribe me', $this->confirmUrl)
            ->line("If you didn't ask for this, ignore this email and you won't hear from us. The link works for 7 days.")
            ->salutation("Sent by Green Mail for {$this->owner}");
    }
}
