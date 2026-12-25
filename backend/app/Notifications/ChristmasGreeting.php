<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * The yearly Christmas card to clients. The design shows in the body (hosted
 * on the website) and is also attached so it can be saved or shared.
 */
class ChristmasGreeting extends Notification
{
    use Queueable;

    public const IMAGE_PATH = 'images/greetings/christmas-2026.jpg';

    public function __construct(public readonly string $name = '')
    {
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $image = 'https://www.naitalk.com/'.self::IMAGE_PATH;

        $mail = (new MailMessage)
            ->subject('Merry Christmas from all of us at NAI TALK')
            ->replyTo('info@naitalk.com', 'NAI TALK')
            ->greeting(NoServiceFollowUp::greetingFor($this->name))
            ->line("![Merry Christmas from NAI TALK]({$image})")
            ->line('Thank you for trusting us with your website, email and domains this year. It is a joy to work with you.')
            ->line('We wish you and your loved ones a joyful Christmas and a new year full of good things.')
            ->salutation("With love,  \nCaleb Adeleye  \nCEO, Naitalk  \ninfo@naitalk.com · 0708 705 7654 · www.naitalk.com");

        $file = base_path('../public/'.self::IMAGE_PATH);
        if (is_file($file)) {
            $mail->attach($file, ['as' => 'Merry-Christmas-from-NAI-TALK.jpg', 'mime' => 'image/jpeg']);
        }

        return $mail;
    }
}
