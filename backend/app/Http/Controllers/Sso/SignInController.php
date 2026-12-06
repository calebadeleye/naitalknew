<?php

namespace App\Http\Controllers\Sso;

use App\Http\Controllers\Controller;
use App\Models\Sso\SsoAuditEvent;
use App\Models\Sso\SsoClient;
use App\Models\Sso\SsoGrant;
use App\Models\Sso\SsoSession;
use App\Models\User;
use App\Services\Sso\DeviceCookie;
use App\Services\Sso\IdentityProvider;
use App\Services\Sso\Ntfy;
use App\Services\Sso\SsoAudit;
use App\Services\Sso\Totp;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * The NAI TALK sign-in pages: authorize, password, authenticator code,
 * first-time authenticator set-up, signed-in page and sign-out.
 */
class SignInController extends Controller
{
    private const PENDING = 'sso.pending';   // the authorize request waiting for sign-in

    private const HALF = 'sso.half';         // password was right, code still needed

    private const ENROL = 'sso.enrol';       // first-time authenticator set-up

    private const GENERIC_FAILURE = 'Email, password or code is wrong.';

    public function __construct(
        private readonly IdentityProvider $idp,
        private readonly SsoAudit $audit,
        private readonly Ntfy $ntfy,
    ) {
    }

    public function start(Request $request): Response
    {
        $client = $this->idp->client($request->query('client_id'));
        $redirectUri = (string) $request->query('redirect_uri', '');

        // Until client and redirect URI are known to be right, never redirect anywhere.
        if (! $client || ! $client->allowsRedirect($redirectUri)) {
            $this->audit->record('authorize_refused', $request, null, $client?->client_id, ['reason' => 'unknown client or redirect_uri']);

            return $this->page('sso.error', ['message' => 'This sign-in link is not valid. Go back to the service and try again.'], 400);
        }

        $state = (string) $request->query('state', '');
        $nonce = (string) $request->query('nonce', '');
        $challenge = (string) $request->query('code_challenge', '');
        $scopes = explode(' ', (string) $request->query('scope', ''));

        $problem = match (true) {
            $request->query('response_type') !== 'code' => ['unsupported_response_type', 'Only response_type=code is supported.'],
            ! in_array('openid', $scopes, true) => ['invalid_scope', 'The openid scope is required.'],
            $request->query('code_challenge_method') !== 'S256' || ! preg_match('/^[A-Za-z0-9\-_]{43}$/', $challenge) => ['invalid_request', 'PKCE with S256 is required.'],
            $state === '' || strlen($state) > 512 => ['invalid_request', 'state is required.'],
            $nonce === '' || strlen($nonce) > 255 => ['invalid_request', 'nonce is required.'],
            default => null,
        };

        if ($problem) {
            return $this->redirectWithError($redirectUri, $state, $problem[0], $problem[1]);
        }

        $pending = ['client_id' => $client->client_id, 'redirect_uri' => $redirectUri, 'state' => $state, 'nonce' => $nonce, 'code_challenge' => $challenge];
        $session = $this->idp->activeSession($request);

        if ($session) {
            return $this->finish($request, $session, $pending);
        }

        $request->session()->put(self::PENDING, $pending);

        return redirect()->route('sso.login');
    }

    public function showLogin(Request $request): Response
    {
        if ($session = $this->idp->activeSession($request)) {
            return $this->resume($request, $session);
        }

        return $this->page('sso.login', ['client' => $this->pendingClient($request)]);
    }

    public function login(Request $request): Response
    {
        $data = $request->validate(['email' => ['required', 'string', 'max:190'], 'password' => ['required', 'string', 'max:500']]);
        $email = Str::lower(trim($data['email']));
        $user = User::whereRaw('lower(email) = ?', [$email])->first();

        if ($this->isLocked($email)) {
            $this->audit->record('signin_locked', $request, $user, null, [], $email);

            return $this->page('sso.login', ['error' => 'Too many wrong attempts. Wait 15 minutes and try again.', 'client' => $this->pendingClient($request)], 429);
        }

        if (! $user || ! Hash::check($data['password'], $user->password)) {
            return $this->failed($request, $email, $user, 'signin_failed', 'sso.login');
        }

        // People with no service grant (for example clients) can't use NAI TALK sign-in. Same message, so nothing leaks.
        if ($user->account_status === 'suspended' || ! $this->idp->hasAnyGrant($user)) {
            $this->audit->record('no_grant', $request, $user);

            return $this->page('sso.login', ['error' => self::GENERIC_FAILURE, 'client' => $this->pendingClient($request)], 422);
        }

        $request->session()->regenerate();
        $request->session()->put(self::HALF, ['user_id' => $user->id, 'at' => time()]);

        return $user->hasTotp() ? redirect()->route('sso.code') : redirect()->route('sso.enrol');
    }

    public function showCode(Request $request): Response
    {
        if (! $this->halfUser($request)) {
            return redirect()->route('sso.login');
        }

        return $this->page('sso.code');
    }

    public function code(Request $request): Response
    {
        $user = $this->halfUser($request);

        if (! $user) {
            return redirect()->route('sso.login');
        }

        $code = (string) $request->validate(['code' => ['required', 'string', 'max:40']])['code'];
        $email = Str::lower($user->email);

        if ($this->isLocked($email)) {
            return $this->page('sso.code', ['error' => 'Too many wrong attempts. Wait 15 minutes and try again.'], 429);
        }

        $step = Totp::verify($user->totp_secret, $code, $user->totp_last_step, now()->getTimestamp());

        if ($step !== null) {
            $user->forceFill(['totp_last_step' => $step])->save();
        } elseif (! $this->useRecoveryCode($user, $code, $request)) {
            return $this->failed($request, $email, $user, 'code_failed', 'sso.code');
        }

        return $this->completeSignIn($request, $user);
    }

    public function showEnrol(Request $request): Response
    {
        $user = $this->halfUser($request);

        if (! $user) {
            return redirect()->route('sso.login');
        }

        if ($user->hasTotp()) {
            return redirect()->route('sso.code');
        }

        $enrol = $request->session()->get(self::ENROL);

        if (! $enrol || $enrol['user_id'] !== $user->id || $enrol['expires'] < time()) {
            // The password alone must not be enough to attach an authenticator: a code also goes to the account's email.
            $emailCode = (string) random_int(100000, 999999);
            $enrol = ['user_id' => $user->id, 'secret' => Totp::newSecret(), 'email_code' => hash('sha256', $emailCode), 'expires' => time() + 900, 'tries' => 0];
            $request->session()->put(self::ENROL, $enrol);

            Mail::raw(
                "Your NAI TALK sign-in set-up code is {$emailCode}.\n\nIt is valid for 15 minutes. If you didn't try to set up an authenticator app, change your password now.",
                fn ($m) => $m->to($user->email)->subject('NAI TALK sign-in set-up code'),
            );
            $this->audit->record('totp_enrol_started', $request, $user);
        }

        return $this->page('sso.enrol', [
            'secret' => trim(chunk_split($enrol['secret'], 4, ' ')),
            'uri' => Totp::uri($enrol['secret'], $user->email),
            'email' => $user->email,
        ]);
    }

    public function enrol(Request $request): Response
    {
        $user = $this->halfUser($request);
        $enrol = $request->session()->get(self::ENROL);

        if (! $user || ! $enrol || $enrol['user_id'] !== $user->id || $enrol['expires'] < time() || $user->hasTotp()) {
            return redirect()->route('sso.login');
        }

        $data = $request->validate(['email_code' => ['required', 'string', 'max:10'], 'code' => ['required', 'string', 'max:10']]);
        $enrol['tries']++;
        $request->session()->put(self::ENROL, $enrol);

        if ($enrol['tries'] > 5) {
            $request->session()->forget([self::ENROL, self::HALF]);
            $this->audit->record('totp_enrol_failed', $request, $user, null, ['reason' => 'too many tries']);

            return redirect()->route('sso.login');
        }

        $step = Totp::verify($enrol['secret'], $data['code'], null, now()->getTimestamp());

        if (! hash_equals($enrol['email_code'], hash('sha256', trim($data['email_code']))) || $step === null) {
            $this->audit->record('totp_enrol_failed', $request, $user);

            return $this->page('sso.enrol', [
                'error' => 'One of the codes is wrong. Check the email and your authenticator app, then try again.',
                'secret' => trim(chunk_split($enrol['secret'], 4, ' ')),
                'uri' => Totp::uri($enrol['secret'], $user->email),
                'email' => $user->email,
            ], 422);
        }

        $user->forceFill(['totp_secret' => $enrol['secret'], 'totp_confirmed_at' => now(), 'totp_last_step' => $step, 'two_factor_enabled' => true])->save();
        $recoveryCodes = $this->newRecoveryCodes($user);
        $request->session()->forget(self::ENROL);
        $this->audit->record('totp_enrolled', $request, $user);
        $this->ntfy->send('NAI TALK authenticator set up', "{$user->email} set up an authenticator app for NAI TALK sign-in from {$request->ip()}. Not you? Run `php artisan sso:reset-totp {$user->email}` on the server and change the password.");

        $response = $this->completeSignIn($request, $user, false);

        return $this->page('sso.recovery-codes', ['codes' => $recoveryCodes, 'continue' => route('sso.continue')], 200, $response);
    }

    /** After the recovery-codes page: go back to the service that asked, if any. */
    public function continue(Request $request): Response
    {
        $session = $this->idp->activeSession($request);

        return $session ? $this->resume($request, $session) : redirect()->route('sso.login');
    }

    public function logout(Request $request): RedirectResponse
    {
        if ($session = $this->idp->activeSession($request)) {
            $this->idp->signOutSession($session, $request);
        }

        $request->session()->invalidate();

        return redirect()->route('sso.login')->with('status', 'You are signed out.');
    }

    public function logoutEverywhere(Request $request): RedirectResponse
    {
        $session = $this->idp->activeSession($request);

        if ($session) {
            $this->idp->signOutEverywhere($session->user, $request);
        }

        $request->session()->invalidate();

        return redirect()->route('sso.login')->with('status', 'You are signed out on every device and service.');
    }

    private function completeSignIn(Request $request, User $user, bool $resume = true): Response
    {
        $request->session()->forget(self::HALF);
        Cache::forget($this->failKey(Str::lower($user->email)));

        $deviceId = DeviceCookie::id($request);
        if (! $deviceId) {
            $deviceId = DeviceCookie::fresh();
            $request->cookies->set(DeviceCookie::NAME, $deviceId);
        }

        $session = $this->idp->startSession($user, $request);
        $response = $resume ? $this->resume($request, $session) : response('');
        $response->headers->setCookie(DeviceCookie::cookie($deviceId));

        return $response;
    }

    private function resume(Request $request, SsoSession $session): Response
    {
        $pending = $request->session()->pull(self::PENDING);

        if ($pending) {
            return $this->finish($request, $session, $pending);
        }

        $user = $session->user;
        $granted = SsoGrant::where('user_id', $user->id)->pluck('client_id');

        return $this->page('sso.signed-in', [
            'user' => $user,
            'services' => SsoClient::whereIn('client_id', $granted)->orderBy('name')->get(),
            'recent' => SsoAuditEvent::where('user_id', $user->id)->latest('id')->limit(12)->get(),
        ]);
    }

    /** Signed in: hand the service a one-time code, if this person may use it. */
    private function finish(Request $request, SsoSession $session, array $pending): Response
    {
        $client = $this->idp->client($pending['client_id']);
        $user = $session->user;

        if (! $client || ! $client->allowsRedirect($pending['redirect_uri'])) {
            return $this->page('sso.error', ['message' => 'This sign-in link is not valid. Go back to the service and try again.'], 400);
        }

        if (! $this->idp->hasGrant($user, $client->client_id)) {
            $this->audit->record('no_grant', $request, $user, $client->client_id);

            return $this->redirectWithError($pending['redirect_uri'], $pending['state'], 'access_denied', 'This account has no access to '.$client->name.'.');
        }

        $code = $this->idp->issueCode($session, $client, $pending['redirect_uri'], $pending['code_challenge'], $pending['nonce']);
        $this->audit->record('code_issued', $request, $user, $client->client_id, ['sid' => $session->id]);

        return redirect()->away($this->withQuery($pending['redirect_uri'], ['code' => $code, 'state' => $pending['state']]));
    }

    private function failed(Request $request, string $email, ?User $user, string $event, string $view): Response
    {
        $key = $this->failKey($email);
        $count = Cache::get($key, 0) + 1;
        Cache::put($key, $count, now()->addMinutes((int) config('sso.lockout_minutes')));
        $this->audit->record($event, $request, $user, null, ['attempt' => $count], $email);

        if ($count === (int) config('sso.lockout_attempts')) {
            $this->audit->record('locked', $request, $user, null, [], $email);
            $this->ntfy->send('NAI TALK sign-in locked', "{$email} was locked for ".config('sso.lockout_minutes')." minutes after {$count} wrong attempts. Last IP: {$request->ip()}", 'high', 'warning');
        }

        return $this->page($view, ['error' => self::GENERIC_FAILURE, 'client' => $this->pendingClient($request)], 422);
    }

    private function isLocked(string $email): bool
    {
        return Cache::get($this->failKey($email), 0) >= (int) config('sso.lockout_attempts');
    }

    private function failKey(string $email): string
    {
        return 'sso:fail:'.hash('sha256', $email);
    }

    private function halfUser(Request $request): ?User
    {
        $half = $request->session()->get(self::HALF);

        if (! $half || $half['at'] < time() - 600) {
            return null;
        }

        return User::find($half['user_id']);
    }

    private function useRecoveryCode(User $user, string $code, Request $request): bool
    {
        $code = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $code) ?? '');

        if (strlen($code) !== 10) {
            return false;
        }

        foreach (DB::table('sso_recovery_codes')->where('user_id', $user->id)->whereNull('used_at')->get() as $row) {
            if (Hash::check($code, $row->code_hash)) {
                DB::table('sso_recovery_codes')->where('id', $row->id)->update(['used_at' => now()]);
                $left = DB::table('sso_recovery_codes')->where('user_id', $user->id)->whereNull('used_at')->count();
                $this->audit->record('recovery_code_used', $request, $user, null, ['left' => $left]);
                $this->ntfy->send('NAI TALK recovery code used', "{$user->email} signed in with a recovery code from {$request->ip()}. {$left} left.");

                return true;
            }
        }

        return false;
    }

    /** @return list<string> shown once, stored only as hashes */
    private function newRecoveryCodes(User $user): array
    {
        DB::table('sso_recovery_codes')->where('user_id', $user->id)->delete();
        $codes = [];

        for ($i = 0; $i < 10; $i++) {
            $code = strtoupper(Str::random(10));
            $codes[] = substr($code, 0, 5).'-'.substr($code, 5);
            DB::table('sso_recovery_codes')->insert(['user_id' => $user->id, 'code_hash' => Hash::make($code), 'created_at' => now(), 'updated_at' => now()]);
        }

        return $codes;
    }

    private function pendingClient(Request $request): ?SsoClient
    {
        return $this->idp->client($request->session()->get(self::PENDING)['client_id'] ?? null);
    }

    private function redirectWithError(string $redirectUri, string $state, string $error, string $description): RedirectResponse
    {
        return redirect()->away($this->withQuery($redirectUri, array_filter(['error' => $error, 'error_description' => $description, 'state' => $state])));
    }

    private function withQuery(string $uri, array $params): string
    {
        return $uri.(str_contains($uri, '?') ? '&' : '?').http_build_query($params, '', '&', PHP_QUERY_RFC3986);
    }

    private function page(string $view, array $data = [], int $status = 200, ?Response $base = null): Response
    {
        $response = response()->view($view, $data, $status);

        if ($base) {
            foreach ($base->headers->getCookies() as $cookie) {
                $response->headers->setCookie($cookie);
            }
        }

        return $response;
    }
}
