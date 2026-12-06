<?php

namespace Tests\Feature;

use App\Models\Sso\SsoClient;
use App\Models\Sso\SsoGrant;
use App\Models\Sso\SsoSession;
use App\Models\User;
use App\Services\Sso\DeviceCookie;
use App\Services\Sso\Jwt;
use App\Services\Sso\Totp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SsoFlowTest extends TestCase
{
    use RefreshDatabase;

    private const SPA_CALLBACK = 'http://localhost:3000/admin/sso/callback';

    private const NTFY = 'https://ntfy.test/naitalk-topic';

    private static ?string $keyPath = null;

    protected function setUp(): void
    {
        parent::setUp();

        if (self::$keyPath === null) {
            self::$keyPath = sys_get_temp_dir().'/naitalk-sso-test-'.getmypid().'.pem';
            @unlink(self::$keyPath);
        }

        config([
            'sso.key_path' => self::$keyPath,
            'sso.issuer' => 'http://localhost/api/v1/sso',
            'sso.admin_redirect_uri' => self::SPA_CALLBACK,
            'services.ntfy.url' => self::NTFY,
            'mail.default' => 'array',
        ]);

        Http::fake(['*' => Http::response('ok')]);
        $this->artisan('sso:install')->assertSuccessful();
    }

    // ---------------------------------------------------------------- helpers

    private function admin(array $attributes = [], bool $grant = true, bool $totp = true): User
    {
        $user = User::factory()->create(['role' => 'super_admin', 'password' => Hash::make('right-password'), ...$attributes]);

        if ($totp) {
            $user->forceFill(['totp_secret' => Totp::newSecret(), 'totp_confirmed_at' => now()])->save();
        }

        if ($grant) {
            SsoGrant::create(['user_id' => $user->id, 'client_id' => 'naitalk-admin']);
        }

        return $user;
    }

    /** @return array{0: string, 1: string, 2: string, 3: string} verifier, challenge, state, nonce */
    private function pkce(): array
    {
        $verifier = Jwt::b64(random_bytes(48));

        return [$verifier, Jwt::b64(hash('sha256', $verifier, true)), 'state-'.bin2hex(random_bytes(4)), 'nonce-'.bin2hex(random_bytes(4))];
    }

    private function authorizeUrl(string $challenge, string $state, string $nonce, array $override = []): string
    {
        return '/api/v1/sso/authorize?'.http_build_query([
            'response_type' => 'code',
            'client_id' => 'naitalk-admin',
            'redirect_uri' => self::SPA_CALLBACK,
            'scope' => 'openid email',
            'state' => $state,
            'nonce' => $nonce,
            'code_challenge' => $challenge,
            'code_challenge_method' => 'S256',
            ...$override,
        ]);
    }

    private function currentCode(User $user): string
    {
        return Totp::codeAt(Totp::base32Decode($user->fresh()->totp_secret), intdiv(now()->getTimestamp(), 30));
    }

    /** Runs authorize → password → code and returns the query the browser is sent back with. */
    private function signInThroughIdp(User $user, string $challenge, string $state, string $nonce): array
    {
        $this->get($this->authorizeUrl($challenge, $state, $nonce))->assertRedirect(route('sso.login'));
        $this->post('/api/v1/sso/login', ['email' => $user->email, 'password' => 'right-password'])->assertRedirect(route('sso.code'));
        $response = $this->post('/api/v1/sso/code', ['code' => $this->currentCode($user)]);
        $location = (string) $response->headers->get('Location');
        $this->assertStringStartsWith(self::SPA_CALLBACK.'?', $location);
        parse_str((string) parse_url($location, PHP_URL_QUERY), $query);

        return $query;
    }

    private function ntfyPushes(string $titleContains): int
    {
        return Http::recorded(fn (HttpRequest $r) => $r->url() === self::NTFY && str_contains($r->header('Title')[0] ?? '', $titleContains))->count();
    }

    // ---------------------------------------------------------------- the full pilot flow

    public function test_admin_signs_in_through_sso_and_gets_a_12_hour_admin_token(): void
    {
        $user = $this->admin();
        [$verifier, $challenge, $state, $nonce] = $this->pkce();

        $query = $this->signInThroughIdp($user, $challenge, $state, $nonce);
        $this->assertSame($state, $query['state']);

        $response = $this->postJson('/api/v1/auth/sso', ['code' => $query['code'], 'code_verifier' => $verifier, 'nonce' => $nonce])->assertOk();
        $token = $response->json('token');

        $stored = $user->tokens()->firstOrFail();
        $this->assertStringStartsWith('admin-sso:', $stored->name);
        $this->assertTrue($stored->expires_at->between(now()->addHours(11), now()->addHours(13)));

        $this->withToken($token)->getJson('/api/v1/admin/sso/audit')->assertOk();

        $events = \App\Models\Sso\SsoAuditEvent::where('user_id', $user->id)->pluck('event')->all();
        foreach (['signin_ok', 'code_issued', 'token_issued', 'service_signin'] as $event) {
            $this->assertContains($event, $events);
        }

        $this->assertSame(1, $this->ntfyPushes('new device'), 'first sign-in from this browser is pushed');
    }

    public function test_signed_in_browser_gets_a_code_without_asking_again(): void
    {
        $user = $this->admin();
        [, $challenge, $state, $nonce] = $this->pkce();
        $this->signInThroughIdp($user, $challenge, $state, $nonce);

        [, $challenge2, $state2, $nonce2] = $this->pkce();
        $location = $this->get($this->authorizeUrl($challenge2, $state2, $nonce2))->headers->get('Location');

        $this->assertStringStartsWith(self::SPA_CALLBACK.'?code=', $location);
        $this->assertStringContainsString('state='.$state2, $location);
    }

    // ---------------------------------------------------------------- code redemption

    public function test_code_can_be_used_once_and_a_replay_ends_the_session(): void
    {
        $user = $this->admin();
        [$verifier, $challenge, $state, $nonce] = $this->pkce();
        $query = $this->signInThroughIdp($user, $challenge, $state, $nonce);

        $this->postJson('/api/v1/auth/sso', ['code' => $query['code'], 'code_verifier' => $verifier, 'nonce' => $nonce])->assertOk();
        $this->postJson('/api/v1/auth/sso', ['code' => $query['code'], 'code_verifier' => $verifier, 'nonce' => $nonce])->assertStatus(422);

        $this->assertNotNull(SsoSession::where('user_id', $user->id)->first()->revoked_at, 'replay revokes the sign-in session');
    }

    public function test_wrong_pkce_verifier_or_nonce_is_refused(): void
    {
        $user = $this->admin();
        [$verifier, $challenge, $state, $nonce] = $this->pkce();
        $query = $this->signInThroughIdp($user, $challenge, $state, $nonce);
        $this->postJson('/api/v1/auth/sso', ['code' => $query['code'], 'code_verifier' => $verifier.'x', 'nonce' => $nonce])->assertStatus(422);

        [$verifier, $challenge, $state, $nonce] = $this->pkce();
        $this->get($this->authorizeUrl($challenge, $state, $nonce));
        $location = (string) $this->get($this->authorizeUrl($challenge, $state, $nonce))->headers->get('Location');
        parse_str((string) parse_url($location, PHP_URL_QUERY), $query);
        $this->postJson('/api/v1/auth/sso', ['code' => $query['code'], 'code_verifier' => $verifier, 'nonce' => 'another-nonce'])->assertStatus(422);

        $this->assertSame(0, $user->tokens()->count());
    }

    public function test_expired_code_is_refused(): void
    {
        $user = $this->admin();
        [$verifier, $challenge, $state, $nonce] = $this->pkce();
        $query = $this->signInThroughIdp($user, $challenge, $state, $nonce);

        $this->travel(61)->seconds();
        $this->postJson('/api/v1/auth/sso', ['code' => $query['code'], 'code_verifier' => $verifier, 'nonce' => $nonce])->assertStatus(422);
    }

    // ---------------------------------------------------------------- authorize request checks

    public function test_unknown_redirect_uri_or_client_shows_an_error_and_never_redirects(): void
    {
        [, $challenge, $state, $nonce] = $this->pkce();

        $this->get($this->authorizeUrl($challenge, $state, $nonce, ['redirect_uri' => 'https://evil.example/cb']))->assertStatus(400)->assertDontSee('evil.example');
        $this->get($this->authorizeUrl($challenge, $state, $nonce, ['redirect_uri' => self::SPA_CALLBACK.'/extra']))->assertStatus(400);
        $this->get($this->authorizeUrl($challenge, $state, $nonce, ['client_id' => 'nope']))->assertStatus(400);
    }

    public function test_missing_pkce_state_or_nonce_is_refused(): void
    {
        [, $challenge, $state, $nonce] = $this->pkce();

        foreach ([['code_challenge_method' => 'plain'], ['code_challenge' => ''], ['nonce' => ''], ['state' => ''], ['scope' => 'email'], ['response_type' => 'token']] as $bad) {
            $location = (string) $this->get($this->authorizeUrl($challenge, $state, $nonce, $bad))->headers->get('Location');
            $this->assertStringStartsWith(self::SPA_CALLBACK.'?error=', $location, json_encode($bad));
            $this->assertStringNotContainsString('code=', $location);
        }
    }

    // ---------------------------------------------------------------- authorization: sign-in grants nothing by itself

    public function test_account_without_any_grant_cannot_sign_in(): void
    {
        $user = $this->admin(grant: false);
        $this->post('/api/v1/sso/login', ['email' => $user->email, 'password' => 'right-password'])
            ->assertStatus(422)->assertSee('Email, password or code is wrong.');
    }

    public function test_grant_for_another_service_does_not_open_this_one(): void
    {
        $user = $this->admin(grant: false);
        SsoClient::create(['client_id' => 'naipay', 'name' => 'NaiPay', 'redirect_uris' => ['https://naipay.test/cb']]);
        SsoGrant::create(['user_id' => $user->id, 'client_id' => 'naipay']);
        [, $challenge, $state, $nonce] = $this->pkce();

        $this->get($this->authorizeUrl($challenge, $state, $nonce));
        $this->post('/api/v1/sso/login', ['email' => $user->email, 'password' => 'right-password']);
        $location = (string) $this->post('/api/v1/sso/code', ['code' => $this->currentCode($user)])->headers->get('Location');

        $this->assertStringContainsString('error=access_denied', $location);
        $this->assertStringNotContainsString('code=', $location);
    }

    public function test_granted_user_who_is_not_an_admin_gets_no_admin_token(): void
    {
        $user = $this->admin(['role' => 'client']);
        [$verifier, $challenge, $state, $nonce] = $this->pkce();
        $query = $this->signInThroughIdp($user, $challenge, $state, $nonce);

        $this->postJson('/api/v1/auth/sso', ['code' => $query['code'], 'code_verifier' => $verifier, 'nonce' => $nonce])->assertForbidden();
        $this->assertSame(0, $user->tokens()->count());
    }

    // ---------------------------------------------------------------- 2FA, lockout, recovery

    public function test_wrong_authenticator_code_does_not_sign_in(): void
    {
        $user = $this->admin();
        $this->post('/api/v1/sso/login', ['email' => $user->email, 'password' => 'right-password']);
        $this->post('/api/v1/sso/code', ['code' => '000000'])->assertStatus(422);
        $this->assertSame(0, SsoSession::count());
    }

    public function test_ten_wrong_attempts_lock_the_account_and_push_an_alert(): void
    {
        $user = $this->admin();

        for ($i = 0; $i < 10; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.'.$i])
                ->post('/api/v1/sso/login', ['email' => $user->email, 'password' => 'wrong-'.$i]);
        }

        $this->withServerVariables(['REMOTE_ADDR' => '10.0.1.1'])
            ->post('/api/v1/sso/login', ['email' => $user->email, 'password' => 'right-password'])->assertStatus(429);
        $this->assertSame(1, $this->ntfyPushes('locked'));
    }

    public function test_first_sign_in_sets_up_the_authenticator_with_an_email_code(): void
    {
        $user = $this->admin(totp: false);

        $this->post('/api/v1/sso/login', ['email' => $user->email, 'password' => 'right-password'])->assertRedirect(route('sso.enrol'));
        $this->get('/api/v1/sso/setup')->assertOk();

        $mail = app('mailer')->getSymfonyTransport()->messages()->last()->getOriginalMessage();
        preg_match('/code is (\d{6})/', $mail->getTextBody(), $m);
        $secret = session('sso.enrol')['secret'];
        $code = Totp::codeAt(Totp::base32Decode($secret), intdiv(now()->getTimestamp(), 30));

        $this->post('/api/v1/sso/setup', ['email_code' => '000000', 'code' => $code])->assertStatus(422);
        $this->assertNull($user->fresh()->totp_confirmed_at, 'password alone (wrong email code) cannot attach an authenticator');

        $page = $this->post('/api/v1/sso/setup', ['email_code' => $m[1], 'code' => $code])->assertOk()->assertSee('recovery codes');
        $this->assertNotNull($user->fresh()->totp_confirmed_at);
        $this->assertSame(10, \DB::table('sso_recovery_codes')->where('user_id', $user->id)->count());
        $this->assertSame(1, $this->ntfyPushes('authenticator set up'));

        // A recovery code works once.
        preg_match_all('/[A-Z0-9]{5}-[A-Z0-9]{5}/', $page->getContent(), $codes);
        $this->post('/api/v1/sso/logout');
        $this->post('/api/v1/sso/login', ['email' => $user->email, 'password' => 'right-password']);
        $this->post('/api/v1/sso/code', ['code' => $codes[0][0]])->assertOk()->assertSee("You're signed in", false);
        $this->post('/api/v1/sso/logout');
        $this->post('/api/v1/sso/login', ['email' => $user->email, 'password' => 'right-password']);
        $this->post('/api/v1/sso/code', ['code' => $codes[0][0]])->assertStatus(422);
    }

    // ---------------------------------------------------------------- sign-out

    public function test_sign_out_everywhere_ends_admin_tokens_and_tells_other_services(): void
    {
        $user = $this->admin();
        SsoClient::create(['client_id' => 'naipay', 'name' => 'NaiPay', 'redirect_uris' => ['https://naipay.test/cb'], 'backchannel_logout_uri' => 'https://naipay.test/sso/logout']);
        SsoGrant::create(['user_id' => $user->id, 'client_id' => 'naipay']);
        [$verifier, $challenge, $state, $nonce] = $this->pkce();
        $query = $this->signInThroughIdp($user, $challenge, $state, $nonce);
        $this->postJson('/api/v1/auth/sso', ['code' => $query['code'], 'code_verifier' => $verifier, 'nonce' => $nonce])->assertOk();
        $user->createToken('react-client');

        $this->post('/api/v1/sso/logout-everywhere')->assertRedirect(route('sso.login'));

        $this->assertSame(['react-client'], $user->tokens()->pluck('name')->all(), 'only SSO admin tokens are ended');
        $this->assertSame(0, SsoSession::whereNull('revoked_at')->count());

        $sent = Http::recorded(fn (HttpRequest $r) => $r->url() === 'https://naipay.test/sso/logout')->first();
        $this->assertNotNull($sent);
        $claims = Jwt::verify($sent[0]['logout_token'], $this->get('/api/v1/sso/jwks')->json('keys'), 'http://localhost/api/v1/sso', 'naipay');
        $this->assertSame((string) $user->id, $claims['sub']);
        $this->assertArrayHasKey('http://schemas.openid.net/event/backchannel-logout', $claims['events']);
    }

    public function test_idle_or_expired_sign_in_session_asks_again(): void
    {
        $user = $this->admin();
        [, $challenge, $state, $nonce] = $this->pkce();
        $this->signInThroughIdp($user, $challenge, $state, $nonce);

        $this->travel(121)->minutes();
        $this->get($this->authorizeUrl($challenge, $state, $nonce))->assertRedirect(route('sso.login'));
    }

    // ---------------------------------------------------------------- outside services: token endpoint

    public function test_confidential_client_swaps_code_for_a_verifiable_id_token(): void
    {
        $user = $this->admin(grant: false);
        $this->artisan('sso:client', ['client_id' => 'naipay', '--name' => 'NaiPay', '--redirect' => ['http://localhost:8077/sso/callback']])->assertSuccessful();
        $secret = 'known-secret-for-test';
        SsoClient::where('client_id', 'naipay')->update(['secret_hash' => Hash::make($secret)]);
        $this->artisan('sso:grant', ['email' => $user->email, 'client_id' => 'naipay'])->assertSuccessful();

        [$verifier, $challenge, $state, $nonce] = $this->pkce();
        $this->get($this->authorizeUrl($challenge, $state, $nonce, ['client_id' => 'naipay', 'redirect_uri' => 'http://localhost:8077/sso/callback']));
        $this->post('/api/v1/sso/login', ['email' => $user->email, 'password' => 'right-password']);
        $location = (string) $this->post('/api/v1/sso/code', ['code' => $this->currentCode($user)])->headers->get('Location');
        parse_str((string) parse_url($location, PHP_URL_QUERY), $query);

        $form = ['grant_type' => 'authorization_code', 'code' => $query['code'], 'redirect_uri' => 'http://localhost:8077/sso/callback', 'code_verifier' => $verifier];

        $this->postJson('/api/v1/sso/token', [...$form, 'client_id' => 'naipay', 'client_secret' => 'wrong'])->assertStatus(401)->assertJson(['error' => 'invalid_client']);

        $response = $this->withHeader('Authorization', 'Basic '.base64_encode('naipay:'.$secret))->postJson('/api/v1/sso/token', $form)->assertOk();
        $this->assertSame('no-store, private', $response->headers->get('Cache-Control'));

        $discovery = $this->getJson('/api/v1/sso/.well-known/openid-configuration')->assertOk()->json();
        $claims = Jwt::verify($response->json('id_token'), $this->getJson('/api/v1/sso/jwks')->json('keys'), $discovery['issuer'], 'naipay', $nonce);
        $this->assertSame((string) $user->id, $claims['sub']);
        $this->assertSame(['pwd', 'otp'], $claims['amr']);
        $this->assertLessThanOrEqual(300, $claims['exp'] - $claims['iat']);
    }

    public function test_client_command_refuses_unsafe_redirects(): void
    {
        $this->artisan('sso:client', ['client_id' => 'bad', '--redirect' => ['http://naipay.naitalk.com/cb']])->assertFailed();
        $this->artisan('sso:client', ['client_id' => 'bad', '--redirect' => ['https://naipay.naitalk.com/cb#x']])->assertFailed();
        $this->assertSame(0, SsoClient::where('client_id', 'bad')->count());
    }

    // ---------------------------------------------------------------- break-glass password login

    public function test_break_glass_off_refuses_admins_but_not_clients(): void
    {
        config(['sso.local_admin_login' => 'off']);
        $admin = $this->admin();
        $client = User::factory()->create(['role' => 'client', 'password' => Hash::make('right-password')]);

        $this->postJson('/api/v1/auth/login', ['email' => $admin->email, 'password' => 'right-password'])->assertForbidden();
        $this->postJson('/api/v1/auth/login', ['email' => $client->email, 'password' => 'right-password'])->assertOk();
    }

    public function test_break_glass_allowlist_checks_the_ip(): void
    {
        config(['sso.local_admin_login' => 'allowlist', 'sso.local_admin_ips' => ['203.0.113.9']]);
        $admin = $this->admin(totp: false);

        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.1'])->postJson('/api/v1/auth/login', ['email' => $admin->email, 'password' => 'right-password'])->assertForbidden();
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.9'])->postJson('/api/v1/auth/login', ['email' => $admin->email, 'password' => 'right-password'])->assertOk();
        $this->assertSame(1, $this->ntfyPushes('password sign-in'));
    }

    public function test_break_glass_needs_the_authenticator_code_once_set_up_and_tokens_expire(): void
    {
        $admin = $this->admin();

        $this->postJson('/api/v1/auth/login', ['email' => $admin->email, 'password' => 'right-password'])->assertStatus(422)->assertJsonValidationErrors('totp_code');
        $this->postJson('/api/v1/auth/login', ['email' => $admin->email, 'password' => 'right-password', 'totp_code' => '000000'])->assertStatus(422);
        $this->postJson('/api/v1/auth/login', ['email' => $admin->email, 'password' => 'right-password', 'totp_code' => $this->currentCode($admin)])->assertOk();

        $token = $admin->tokens()->firstOrFail();
        $this->assertSame('admin-breakglass', $token->name);
        $this->assertNotNull($token->expires_at);
    }

    public function test_sign_in_pages_cannot_be_framed_or_cached(): void
    {
        $response = $this->get('/api/v1/sso/login')->assertOk();
        $this->assertSame('DENY', $response->headers->get('X-Frame-Options'));
        $this->assertStringContainsString("frame-ancestors 'none'", $response->headers->get('Content-Security-Policy'));
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $this->assertSame('no-referrer', $response->headers->get('Referrer-Policy'));
    }

    public function test_known_device_is_not_pushed_again(): void
    {
        $user = $this->admin();
        $device = DeviceCookie::fresh();
        $this->withCookie(DeviceCookie::NAME, $device);

        [, $challenge, $state, $nonce] = $this->pkce();
        $this->signInThroughIdp($user, $challenge, $state, $nonce);
        $this->post('/api/v1/sso/logout');
        [, $challenge, $state, $nonce] = $this->pkce();
        $this->travel(31)->seconds();
        $this->signInThroughIdp($user, $challenge, $state, $nonce);

        $this->assertSame(1, $this->ntfyPushes('new device'));
    }
}
