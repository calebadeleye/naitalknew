<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** The New Year card to clients, with the design in the body and attached. */
class NewYearGreeting extends Notification
{
    use Queueable;

    public const IMAGE_PATH = 'images/greetings/newyear-2027.jpg';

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
            ->from('hello@naitalk.com', 'Caleb Adeleye')
            ->subject('Happy New Year from NAI TALK')
            ->replyTo('info@naitalk.com', 'Caleb Adeleye')
            ->view(['emails.personal-greeting', 'emails.personal-greeting-text'], [
                'greeting' => NoServiceFollowUp::greetingFor($this->name),
                'lines' => [
                    'Happy New Year! Thank you for trusting us with your website, email and domains in 2026. We don’t take it for granted.',
                    'We wish you a 2027 full of growth, good health and great business. We are here whenever you need us, so just reply to this email or call or WhatsApp us on 0708 705 7654.',
                ],
                'image' => $image,
                'imageAlt' => 'Happy New Year from NAI TALK',
                'closing' => 'Happy New Year,',
            ]);

        $file = base_path('../public/'.self::IMAGE_PATH);
        if (is_file($file)) {
            $mail->attach($file, ['as' => 'Happy-New-Year-from-NAI-TALK.jpg', 'mime' => 'image/jpeg']);
        }

        return $mail;
    }
}
