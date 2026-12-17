<?php

namespace App\Services\NaiGrowth;

use App\Models\AppSetting;
use App\Models\NaiGrowthEmailDraft;
use App\Services\Greenmail\Exceptions\MailAuthenticationFailed;
use App\Services\Greenmail\FolderRoles;
use App\Services\Greenmail\MailGateway;
use App\Services\Greenmail\MailSender;
use App\Services\NaiGrowth\Exceptions\SenderNotConnected;
use Illuminate\Support\Facades\Crypt;
use RuntimeException;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Throwable;

/**
 * Approved NaiGrowth emails go out from a real person's mailbox (by default
 * Caleb Adeleye, caleb@naitalk.com) through our own mail server, signed with
 * their name and phone number, and a copy is filed in that mailbox's Sent
 * folder — so replies land in their GreenMail inbox and the whole thread can
 * be continued there like any other email.
 *
 * The mailbox password is entered once in the admin, checked against the
 * mail server, and stored only encrypted.
 */
class NaiGrowthSender
{
    private const SETTING = 'naigrowth.sender';

    public function __construct(
        private readonly MailSender $mailSender,
        private readonly MailGateway $mail,
    ) {
    }

    /** @return array{email: string, name: string, phone: string, connected: bool, signature: string} */
    public function status(): array
    {
        $settings = $this->settings();

        return [
            'email' => $settings['email'],
            'name' => $settings['name'],
            'phone' => $settings['phone'],
            'connected' => $settings['password_encrypted'] !== null,
            'signature' => $this->signatureText($settings),
        ];
    }

    /**
     * Save who the emails come from. A new password is checked by signing in
     * to the mailbox before it is kept; changing the address needs one.
     *
     * @throws MailAuthenticationFailed when the password is wrong
     */
    public function save(string $email, string $name, string $phone, ?string $password): array
    {
        $current = $this->settings();
        $email = strtolower(trim($email));
        $encrypted = $email === $current['email'] ? $current['password_encrypted'] : null;

        if ($password !== null && $password !== '') {
            $this->mail->open($email, $password);
            $this->mail->close();
            $encrypted = Crypt::encryptString($password);
        }

        AppSetting::put(self::SETTING, [
            'email' => $email,
            'name' => trim($name),
            'phone' => trim($phone),
            'password_encrypted' => $encrypted,
        ]);

        return $this->status();
    }

    /**
     * Send one approved draft and file it in Sent.
     *
     * @throws SenderNotConnected when there is no working mailbox password
     * @throws RuntimeException with a message fit for the admin
     */
    public function send(NaiGrowthEmailDraft $draft): void
    {
        $settings = $this->settings();

        if ($settings['password_encrypted'] === null) {
            throw new SenderNotConnected("Connect the sending mailbox ({$settings['email']}) above before sending.");
        }

        $password = Crypt::decryptString($settings['password_encrypted']);

        try {
            $raw = $this->mailSender->send($settings['email'], $settings['name'], $password, [
                'to' => [$draft->recipient_email],
                'subject' => $draft->subject,
                'html' => $this->html($draft->body, $settings),
                'text' => trim($draft->body)."\n\n".$this->signatureText($settings),
            ]);
        } catch (TransportExceptionInterface $exception) {
            if (preg_match('/\b535\b|authenticat/i', $exception->getMessage())) {
                $this->forgetPassword();

                throw new SenderNotConnected("The password for {$settings['email']} has changed. Enter the new one in Sending mailbox, then approve again.", 0, $exception);
            }

            throw new RuntimeException('The mail server did not accept this email: '.$exception->getMessage(), 0, $exception);
        }

        // The email has gone; a Sent copy that fails to file must not make it look unsent.
        rescue(function () use ($settings, $password, $raw) {
            $this->mail->open($settings['email'], $password);

            try {
                $this->mail->append(FolderRoles::pathFor($this->mail->folders(), 'sent') ?? 'Sent', $raw, ['\\Seen']);
            } finally {
                $this->mail->close();
            }
        }, report: true);
    }

    /** @return array{email: string, name: string, phone: string, password_encrypted: ?string} */
    private function settings(): array
    {
        $saved = (array) AppSetting::get(self::SETTING, []);

        return [
            'email' => (string) ($saved['email'] ?? config('services.naigrowth.sender_email')),
            'name' => (string) ($saved['name'] ?? config('services.naigrowth.sender_name')),
            'phone' => (string) ($saved['phone'] ?? config('services.naigrowth.sender_phone')),
            'password_encrypted' => $saved['password_encrypted'] ?? null,
        ];
    }

    private function forgetPassword(): void
    {
        $saved = (array) AppSetting::get(self::SETTING, []);
        $saved['password_encrypted'] = null;
        AppSetting::put(self::SETTING, $saved);
    }

    private function signatureText(array $settings): string
    {
        return implode("\n", array_filter([
            $settings['name'],
            'NAI TALK',
            $settings['phone'],
            $settings['email'],
            'www.naitalk.com',
        ]));
    }

    /** Plain paragraphs, like a person typed it — not a newsletter template. */
    private function html(string $body, array $settings): string
    {
        $paragraphs = collect(preg_split("/\R{2,}/", trim($body)))
            ->map(fn (string $paragraph) => '<p style="margin:0 0 14px">'.$this->linkify(nl2br(e(trim($paragraph)), false)).'</p>')
            ->implode('');

        $phoneLink = $settings['phone'] !== ''
            ? '<a href="tel:'.e(preg_replace('/[^\d+]/', '', $settings['phone'])).'" style="color:#1f2937">'.e($settings['phone']).'</a><br>'
            : '';

        $signature = '<p style="margin:22px 0 0;color:#1f2937">'
            .'<strong>'.e($settings['name']).'</strong><br>'
            .'NAI TALK<br>'
            .$phoneLink
            .'<a href="mailto:'.e($settings['email']).'" style="color:#1f2937">'.e($settings['email']).'</a><br>'
            .'<a href="https://www.naitalk.com" style="color:#15803d">www.naitalk.com</a></p>';

        return '<div style="font-family:Arial,Helvetica,sans-serif;font-size:15px;line-height:1.55;color:#111827">'.$paragraphs.$signature.'</div>';
    }

    private function linkify(string $escapedHtml): string
    {
        return (string) preg_replace_callback(
            '~\b(https?://[^\s<]+[^\s<.,;:!?)])~i',
            fn (array $match) => '<a href="'.$match[1].'" style="color:#15803d">'.$match[1].'</a>',
            $escapedHtml,
        );
    }
}
