<?php

namespace App\Http\Controllers\Api\Greenmail;

use App\Http\Controllers\Controller;
use App\Models\Greenmail\GreenmailSignupForm;
use App\Services\Greenmail\SignupForms;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Validator;

/**
 * The public side of sign-up forms (no Green Mail sign-in): websites post
 * here, and the confirmation and leave-the-list links land here.
 *
 * A plain HTML <form> gets a page back (or is sent on to the form's
 * redirect_url); fetch() and servers asking for JSON get JSON. Opening a
 * link only shows a button — link scanners open every URL and mustn't
 * subscribe or unsubscribe anyone.
 */
class SubscribeController extends Controller
{
    public const SECRET_HEADER = 'X-Greenmail-Form-Secret';

    public function __construct(private readonly SignupForms $forms) {}

    public function subscribe(Request $request, string $key): Response|JsonResponse|RedirectResponse
    {
        $form = GreenmailSignupForm::query()->where('key', $key)->first();

        if (! $form) {
            return $this->reply($request, null, 404, 'Sign-up form not found', 'This sign-up form does not exist any more.');
        }

        $trusted = $form->secretMatches($request->header(self::SECRET_HEADER));

        if (! $trusted && $form->server_only) {
            return $this->reply($request, $form, 403, 'Not allowed', 'This list only takes sign-ups from its own website’s server.');
        }

        if (! $trusted && ! $this->originAllowed($form, $request->header('Origin'))) {
            return $this->reply($request, $form, 403, 'Not allowed', 'This website may not add people to this list.');
        }

        // A field people never see: bots fill it in. Pretend it worked.
        if (filled($request->input('gm_hp'))) {
            return $this->reply($request, $form, 200, 'Check your inbox', 'Almost done — please open the email we just sent you to confirm.', 'pending');
        }

        $validator = Validator::make($request->all(), [
            'email' => ['required', 'string', 'email:rfc', 'max:190'],
            'name' => ['nullable', 'string', 'max:160'],
            'ip' => ['nullable', 'ip'],
        ], ['email.required' => 'Please enter your email address.', 'email.email' => 'Please enter a valid email address.', 'email.*' => 'Please enter a valid email address.']);

        if ($validator->fails()) {
            if ($this->wantsJson($request)) {
                return response()->json(['message' => $validator->errors()->first(), 'errors' => $validator->errors()], 422);
            }

            return $this->page('Please check your email address', '<p>'.e($validator->errors()->first()).'</p>'.$this->backLink($form), 422);
        }

        $data = $validator->validated();
        $ip = $trusted && ! empty($data['ip']) ? $data['ip'] : $request->ip();
        $status = $this->forms->subscribe($form, $data['email'], $data['name'] ?? null, $ip);

        return $status === 'subscribed'
            ? $this->reply($request, $form, 200, 'You’re already subscribed', 'You’re already on this list — thank you!', 'subscribed')
            : $this->reply($request, $form, 200, 'Check your inbox', 'Almost done — please open the email we just sent you to confirm.', 'pending');
    }

    public function showConfirm(string $key, string $token): Response
    {
        $form = GreenmailSignupForm::query()->where('key', $key)->first();
        $signup = $form ? $this->forms->pending($form, $token) : null;

        if (! $signup) {
            return $this->expired($form);
        }

        return $this->page('Confirm your subscription', '<p>Get emails from <strong>'.e($form->title).'</strong> at <strong>'.e($signup->email).'</strong>?</p>'
            .'<form method="post"><button type="submit">Yes, subscribe me</button></form>');
    }

    public function confirm(string $key, string $token): Response
    {
        $form = GreenmailSignupForm::query()->where('key', $key)->first();
        $signup = $form ? $this->forms->confirm($form, $token) : null;

        if (! $signup) {
            return $this->expired($form);
        }

        $leave = $this->forms->url($form, 'unsubscribe/'.$signup->unsubscribeToken());

        return $this->page('You’re subscribed', '<p>Thank you — <strong>'.e($signup->email).'</strong> will now get emails from <strong>'.e($form->title).'</strong>.</p>'
            .$this->backLink($form)
            .'<p class="small">Changed your mind? <a href="'.e($leave).'">Unsubscribe</a> — every email has this link too.</p>');
    }

    public function showUnsubscribe(string $key, string $token): Response
    {
        $form = GreenmailSignupForm::query()->where('key', $key)->first();
        $signup = $form ? $this->forms->findByUnsubscribeToken($form, $token) : null;

        if (! $signup) {
            return $this->page('Link not recognised', '<p>This unsubscribe link is not valid any more.</p>', 404);
        }

        return $this->page('Unsubscribe', '<p>Stop getting emails from <strong>'.e($form->title).'</strong>?</p>'
            .'<form method="post"><button type="submit">Unsubscribe '.e($signup->email).'</button></form>');
    }

    public function unsubscribe(string $key, string $token): Response
    {
        $form = GreenmailSignupForm::query()->where('key', $key)->first();
        $signup = $form ? $this->forms->findByUnsubscribeToken($form, $token) : null;
        abort_unless($signup, 404);

        $this->forms->unsubscribe($signup);

        return $this->page('Unsubscribed', '<p>Done — <strong>'.e($signup->email).'</strong> will not get emails from <strong>'.e($form->title).'</strong> any more.</p>');
    }

    private function originAllowed(GreenmailSignupForm $form, ?string $origin): bool
    {
        $allowed = $form->origins();

        // No list set: any website may use the form. No Origin header: not a browser (or a very old one).
        return $allowed === [] || $origin === null || in_array(rtrim(strtolower($origin), '/'), $allowed, true);
    }

    private function wantsJson(Request $request): bool
    {
        return $request->expectsJson() || $request->isJson();
    }

    private function reply(Request $request, ?GreenmailSignupForm $form, int $status, string $title, string $message, ?string $state = null): Response|JsonResponse|RedirectResponse
    {
        if ($this->wantsJson($request)) {
            return response()->json(array_filter(['status' => $state, 'message' => $message]), $status);
        }

        if ($state && $form?->redirect_url) {
            $separator = str_contains($form->redirect_url, '?') ? '&' : '?';

            return redirect()->away($form->redirect_url.$separator.'greenmail='.$state, 303);
        }

        return $this->page($title, '<p>'.e($message).'</p>'.($form ? $this->backLink($form) : ''), $status);
    }

    private function expired(?GreenmailSignupForm $form): Response
    {
        return $this->page('Link expired', '<p>This confirmation link has already been used or is more than '.SignupForms::CONFIRM_DAYS.' days old. Please sign up again.</p>'
            .($form ? $this->backLink($form) : ''), 404);
    }

    private function backLink(GreenmailSignupForm $form): string
    {
        $url = $form->redirect_url ?: ($form->origins()[0] ?? null);
        $parts = $url ? parse_url($url) : false;

        if (! $parts || ! in_array($parts['scheme'] ?? '', ['http', 'https'], true) || empty($parts['host'])) {
            return '';
        }

        return '<p><a href="'.e($parts['scheme'].'://'.$parts['host'].(isset($parts['port']) ? ':'.$parts['port'] : '')).'">Back to '.e($parts['host']).'</a></p>';
    }

    private function page(string $title, string $body, int $status = 200): Response
    {
        $html = '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex">'
            .'<title>'.e($title).'</title><style>body{font-family:system-ui,sans-serif;background:#f3f5f7;color:#0f172a;display:flex;min-height:100vh;align-items:center;justify-content:center;margin:0;padding:16px}'
            .'main{background:#fff;border-radius:16px;padding:32px;max-width:440px;box-shadow:0 10px 30px rgba(15,23,42,.08)}h1{font-size:22px;margin:0 0 12px}a{color:#15803d}.small{font-size:13px;color:#64748b}'
            .'button{background:#15803d;color:#fff;border:0;border-radius:10px;padding:12px 18px;font-weight:700;font-size:15px;cursor:pointer;margin-top:8px}</style></head>'
            .'<body><main><h1>'.e($title).'</h1>'.$body.'</main></body></html>';

        return response($html, $status, ['Content-Type' => 'text/html; charset=utf-8', 'X-Robots-Tag' => 'noindex']);
    }
}
