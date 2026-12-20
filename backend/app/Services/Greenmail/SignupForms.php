<?php

namespace App\Services\Greenmail;

use App\Models\Greenmail\GreenmailContact;
use App\Models\Greenmail\GreenmailSignup;
use App\Models\Greenmail\GreenmailSignupForm;
use App\Models\Greenmail\GreenmailUnsubscribe;
use App\Notifications\GreenmailSignupConfirmation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

/**
 * Sign-ups from a mailbox's own website (double opt-in): the address gets an
 * email with a confirmation link, and only once it is opened does the person
 * join the form's contact group. Every list can be left again with one link,
 * and campaigns carry their own unsubscribe link as always.
 */
class SignupForms
{
    /** A confirmation link works for this long. */
    public const CONFIRM_DAYS = 7;

    /** Signing up again within this time doesn't send another email. */
    public const RESEND_MINUTES = 10;

    /**
     * @return string "pending" (a confirmation email is on its way, or went
     *                recently) or "subscribed" (already on the list: nothing sent)
     */
    public function subscribe(GreenmailSignupForm $form, string $email, ?string $name, ?string $ip): string
    {
        $email = strtolower(trim($email));
        $name = $this->clean($name);

        $signup = GreenmailSignup::query()->firstOrNew(['form_id' => $form->id, 'email' => $email]);

        if ($signup->exists && $this->isSubscribed($form, $signup)) {
            return 'subscribed';
        }

        if ($signup->token_hash && $signup->requested_at?->gt(now()->subMinutes(self::RESEND_MINUTES))) {
            return 'pending';
        }

        $token = Str::random(40);
        $signup->forceFill([
            'name' => $name ?? $signup->name,
            'token_hash' => hash('sha256', $token),
            'ip' => $ip,
            'requested_at' => now(),
        ])->save();

        Notification::route('mail', $email)->notifyNow(new GreenmailSignupConfirmation(
            $form->title,
            $form->owner_email,
            $this->url($form, "confirm/{$token}"),
        ));

        return 'pending';
    }

    /** The confirmation link: the person joins the group. Null if the link is unknown or too old. */
    public function confirm(GreenmailSignupForm $form, string $token): ?GreenmailSignup
    {
        $signup = $this->pending($form, $token);

        if (! $signup) {
            return null;
        }

        DB::transaction(function () use ($form, $signup): void {
            $contact = GreenmailContact::query()->firstOrCreate(
                ['owner_email' => $form->owner_email, 'email' => $signup->email],
                ['name' => $signup->name],
            );

            if (blank($contact->name) && $signup->name) {
                $contact->update(['name' => $signup->name]);
            }

            $form->group->contacts()->syncWithoutDetaching([$contact->id]);
            // Signing up again is a fresh yes, even after unsubscribing from a campaign.
            GreenmailUnsubscribe::query()->where('owner_email', $form->owner_email)->where('email', $signup->email)->delete();

            $signup->forceFill(['confirmed_at' => now(), 'unsubscribed_at' => null, 'token_hash' => null])->save();
        });

        return $signup;
    }

    /** A confirmation link that would work, without using it (the page before the click). */
    public function pending(GreenmailSignupForm $form, string $token): ?GreenmailSignup
    {
        if ($token === '') {
            return null;
        }

        return GreenmailSignup::query()
            ->where('form_id', $form->id)
            ->where('token_hash', hash('sha256', $token))
            ->where('requested_at', '>', now()->subDays(self::CONFIRM_DAYS))
            ->first();
    }

    /** Leaves the list: out of the group, and no campaigns from this mailbox any more. */
    public function unsubscribe(GreenmailSignup $signup): void
    {
        $form = $signup->form;

        GreenmailUnsubscribe::query()->firstOrCreate(['owner_email' => $form->owner_email, 'email' => $signup->email]);

        $contactId = GreenmailContact::query()->where('owner_email', $form->owner_email)->where('email', $signup->email)->value('id');
        if ($contactId) {
            $form->group->contacts()->detach($contactId);
        }

        $signup->forceFill(['unsubscribed_at' => now(), 'token_hash' => null])->save();
    }

    public function findByUnsubscribeToken(GreenmailSignupForm $form, string $token): ?GreenmailSignup
    {
        [$id] = explode('.', $token, 2) + [null];
        $signup = ctype_digit((string) $id) ? GreenmailSignup::query()->where('form_id', $form->id)->find((int) $id) : null;

        return $signup && hash_equals($signup->unsubscribeToken(), $token) ? $signup : null;
    }

    public function url(GreenmailSignupForm $form, string $path = ''): string
    {
        return rtrim((string) config('greenmail.api_url'), '/').'/api/v1/greenmail/forms/'.$form->key.($path !== '' ? '/'.$path : '');
    }

    private function isSubscribed(GreenmailSignupForm $form, GreenmailSignup $signup): bool
    {
        if (! $signup->confirmed_at || $signup->unsubscribed_at) {
            return false;
        }

        if (GreenmailUnsubscribe::query()->where('owner_email', $form->owner_email)->where('email', $signup->email)->exists()) {
            return false;
        }

        return $form->group->contacts()->where('greenmail_contacts.email', $signup->email)->exists();
    }

    private function clean(?string $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : Str::limit($value, 160, '');
    }
}
