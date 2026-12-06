<?php

namespace App\Services\Sso;

use App\Models\Sso\SsoClient;
use App\Models\Sso\SsoGrant;
use App\Models\Sso\SsoSession;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * NAI TALK sign-in: sessions at the sign-in page, one-time codes, ID tokens
 * and sign-out. OpenID Connect authorization-code flow, PKCE (S256) always
 * required, no refresh or access tokens: a service signs you in once with
 * the ID token and runs its own short session.
 */
class IdentityProvider
{
    public const SESSION_KEY = 'sso_session_id';

    public function __construct(
        private readonly SigningKey $key,
        private readonly SsoAudit $audit,
        private readonly Ntfy $ntfy,
    ) {
    }

    public function client(?string $clientId): ?SsoClient
    {
        return is_string($clientId) && $clientId !== '' ? SsoClient::where('client_id', $clientId)->first() : null;
    }

    public function hasGrant(User $user, string $clientId): bool
    {
        return SsoGrant::where('user_id', $user->id)->where('client_id', $clientId)->exists();
    }

    public function hasAnyGrant(User $user): bool
    {
        return SsoGrant::where('user_id', $user->id)->exists();
    }

    /** Called once password and authenticator code are both right. */
    public function startSession(User $user, Request $request): SsoSession
    {
        $deviceHash = DeviceCookie::hash($request);

        $session = SsoSession::create([
            'user_id' => $user->id,
            'device_hash' => $deviceHash,
            'ip' => $request->ip(),
            'user_agent' => mb_substr((string) $request->userAgent(), 0, 512),
            'last_seen_at' => now(),
            'expires_at' => now()->addMinutes((int) config('sso.session_absolute_minutes')),
        ]);

        $request->session()->regenerate();
        $request->session()->put(self::SESSION_KEY, $session->id);
        $this->rememberDevice($user, $request, $deviceHash);
        $this->audit->record('signin_ok', $request, $user, null, ['sid' => $session->id]);
        $user->forceFill(['last_login_at' => now(), 'last_login_ip' => $request->ip(), 'last_login_user_agent' => $request->userAgent()])->save();

        return $session;
    }

    public function activeSession(Request $request): ?SsoSession
    {
        $id = $request->hasSession() ? $request->session()->get(self::SESSION_KEY) : null;
        $session = is_string($id) ? SsoSession::find($id) : null;

        if (! $session || ! $session->isActive()) {
            return null;
        }

        $session->forceFill(['last_seen_at' => now()])->save();

        return $session;
    }

    public function issueCode(SsoSession $session, SsoClient $client, string $redirectUri, string $codeChallenge, string $nonce): string
    {
        $code = Str::random(48);

        DB::table('sso_auth_codes')->insert([
            'code_hash' => hash('sha256', $code),
            'client_id' => $client->client_id,
            'user_id' => $session->user_id,
            'sso_session_id' => $session->id,
            'redirect_uri' => $redirectUri,
            'code_challenge' => $codeChallenge,
            'nonce' => $nonce,
            'expires_at' => now()->addSeconds((int) config('sso.code_ttl_seconds')),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $code;
    }

    /**
     * Swap a one-time code for an ID token. Every check that fails says only "invalid_grant".
     *
     * @return array{id_token: string, expires_in: int, user: User, session: SsoSession}
     */
    public function redeemCode(SsoClient $client, string $code, string $redirectUri, string $codeVerifier, ?Request $request = null): array
    {
        // Checks run inside a transaction that never throws, so "code used" and a replay's
        // session revoke are committed even when the redemption is refused.
        $result = DB::transaction(function () use ($client, $code, $redirectUri, $codeVerifier) {
            $row = DB::table('sso_auth_codes')->where('code_hash', hash('sha256', $code))->lockForUpdate()->first();

            if (! $row) {
                return ['refused' => 'unknown code', 'user_id' => null];
            }

            $refuse = fn (string $why) => ['refused' => $why, 'user_id' => $row->user_id];

            if ($row->used_at !== null) {
                // A replayed code: end the session it came from (OAuth 2.0 security best practice).
                SsoSession::whereKey($row->sso_session_id)->update(['revoked_at' => now()]);

                return $refuse('code used twice; session revoked');
            }

            DB::table('sso_auth_codes')->where('id', $row->id)->update(['used_at' => now(), 'updated_at' => now()]);

            if (now()->greaterThan($row->expires_at)) {
                return $refuse('code expired');
            }

            if (! hash_equals($row->client_id, $client->client_id) || ! hash_equals($row->redirect_uri, $redirectUri)) {
                return $refuse('client or redirect mismatch');
            }

            if (! preg_match('/^[A-Za-z0-9\-._~]{43,128}$/', $codeVerifier) || ! hash_equals($row->code_challenge, Jwt::b64(hash('sha256', $codeVerifier, true)))) {
                return $refuse('PKCE verifier mismatch');
            }

            $session = SsoSession::find($row->sso_session_id);
            $user = User::find($row->user_id);

            if (! $session || ! $session->isActive() || ! $user || $user->account_status === 'suspended' || ! $this->hasGrant($user, $client->client_id)) {
                return $refuse('session ended or access withdrawn');
            }

            return ['row' => $row, 'session' => $session, 'user' => $user];
        });

        if (isset($result['refused'])) {
            $this->audit->record('token_refused', $request, $result['user_id'] ? User::find($result['user_id']) : null, $client->client_id, ['reason' => $result['refused']]);

            throw new SsoError('invalid_grant', 'The sign-in code is not valid.');
        }

        ['row' => $row, 'session' => $session, 'user' => $user] = $result;
        $ttl = (int) config('sso.id_token_ttl_seconds');
        $now = time();
        $idToken = Jwt::sign([
            'iss' => config('sso.issuer'),
            'sub' => (string) $user->id,
            'aud' => $client->client_id,
            'azp' => $client->client_id,
            'iat' => $now,
            'exp' => $now + $ttl,
            'auth_time' => $session->created_at->getTimestamp(),
            'nonce' => $row->nonce,
            'sid' => $session->id,
            'amr' => ['pwd', 'otp'],
            'email' => $user->email,
            'name' => $user->name,
        ], $this->key->private(), $this->key->kid());

        $this->audit->record('token_issued', $request, $user, $client->client_id, ['sid' => $session->id]);

        return ['id_token' => $idToken, 'expires_in' => $ttl, 'user' => $user, 'session' => $session];
    }

    public function jwks(): array
    {
        return ['keys' => [$this->key->jwk()]];
    }

    /** Sign out one browser: its sign-in session and every service session started from it. */
    public function signOutSession(SsoSession $session, ?Request $request = null): void
    {
        $session->forceFill(['revoked_at' => now()])->save();
        $user = $session->user;
        $this->endServiceSessions($user, $session->id);
        $this->audit->record('signout', $request, $user, null, ['sid' => $session->id]);
    }

    /** Sign out every browser and every service at once (lost phone, suspected break-in). */
    public function signOutEverywhere(User $user, ?Request $request = null, string $reason = 'signed out everywhere'): int
    {
        $count = SsoSession::where('user_id', $user->id)->whereNull('revoked_at')->update(['revoked_at' => now()]);
        $this->endServiceSessions($user, null);
        $this->audit->record('revoked', $request, $user, null, ['reason' => $reason, 'sessions' => $count]);

        return $count;
    }

    private function endServiceSessions(User $user, ?string $sid): void
    {
        // This app's own admin: its Sanctum tokens carry the sign-in session id in their name.
        $tokens = $user->tokens();
        $sid ? $tokens->where('name', 'admin-sso:'.$sid) : $tokens->where('name', 'like', 'admin-sso:%');
        $tokens->delete();

        // GreenMail sessions opened through NAI TALK sign-in.
        $greenmail = \App\Models\Greenmail\GreenmailSession::query()->where('sso_user_id', $user->id);
        if ($sid) {
            $greenmail->where('sso_session_id', $sid);
        }
        $greenmail->delete();

        $clientIds = SsoGrant::where('user_id', $user->id)->pluck('client_id');

        SsoClient::whereIn('client_id', $clientIds)->whereNotNull('backchannel_logout_uri')->get()
            ->each(fn (SsoClient $client) => $this->sendBackchannelLogout($client, $user, $sid));
    }

    /** OpenID Connect back-channel logout: tell the service to end its sessions for this person. */
    private function sendBackchannelLogout(SsoClient $client, User $user, ?string $sid): void
    {
        $now = time();
        $claims = [
            'iss' => config('sso.issuer'),
            'aud' => $client->client_id,
            'iat' => $now,
            'exp' => $now + 120,
            'jti' => (string) Str::uuid(),
            'sub' => (string) $user->id,
            'events' => ['http://schemas.openid.net/event/backchannel-logout' => new \stdClass()],
        ];

        if ($sid) {
            $claims['sid'] = $sid;
        }

        try {
            $response = Http::asForm()->timeout(5)->post($client->backchannel_logout_uri, [
                'logout_token' => Jwt::sign($claims, $this->key->private(), $this->key->kid(), 'logout+jwt'),
            ]);
            $ok = $response->successful();
        } catch (\Throwable) {
            $ok = false;
        }

        if (! $ok) {
            Log::warning("SSO back-channel logout to {$client->client_id} failed; its sessions end on their own expiry.");
            $this->audit->record('backchannel_failed', null, $user, $client->client_id);
        }
    }

    private function rememberDevice(User $user, Request $request, ?string $deviceHash): void
    {
        if ($deviceHash === null) {
            return;
        }

        $known = DB::table('sso_devices')->where('user_id', $user->id)->where('device_hash', $deviceHash)->first();

        if ($known) {
            DB::table('sso_devices')->where('id', $known->id)->update(['last_seen_at' => now(), 'ip' => $request->ip()]);

            return;
        }

        DB::table('sso_devices')->insert([
            'user_id' => $user->id,
            'device_hash' => $deviceHash,
            'user_agent' => mb_substr((string) $request->userAgent(), 0, 512),
            'ip' => $request->ip(),
            'first_seen_at' => now(),
            'last_seen_at' => now(),
        ]);

        $this->audit->record('new_device', $request, $user);
        $this->ntfy->send(
            'NAI TALK sign-in from a new device',
            "{$user->email} signed in from a device not seen before.\nIP: {$request->ip()}\nBrowser: ".mb_substr((string) $request->userAgent(), 0, 160)."\nNot you? Sign out everywhere and change your password.",
        );
    }
}
