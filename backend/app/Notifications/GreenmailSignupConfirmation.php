<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * "Please confirm your subscription" for a Green Mail sign-up form on a
 * customer's website, in the list's name and without NAI TALK branding.
 * Sent straight away (not queued).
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

    /**
     * Sent from NAI TALK's mail service (so it works while the owner is
     * signed out) but in the list's own name and look, with replies going
     * to the mailbox that owns the list.
     */
    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->from((string) config('mail.from.address'), $this->listTitle)
            ->replyTo($this->owner)
            ->subject("Please confirm your subscription to {$this->listTitle}")
            ->view(
                ['html' => 'greenmail.signup-confirmation', 'text' => 'greenmail.signup-confirmation-text'],
                ['listTitle' => $this->listTitle, 'owner' => $this->owner, 'confirmUrl' => $this->confirmUrl],
            );
    }
}
