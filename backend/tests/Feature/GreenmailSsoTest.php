<?php

namespace Tests\Feature;

use App\Models\Greenmail\GreenmailSession;
use App\Models\Sso\SsoGrant;
use App\Models\User;
use App\Services\Greenmail\FakeMailGateway;
use App\Services\Greenmail\MailGateway;
use App\Services\Sso\Jwt;
use App\Services\Sso\Totp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class GreenmailSsoTest extends TestCase
{
    use RefreshDatabase;

    private const CALLBACK = 'http://localhost:3000/greenmail/sso/callback';

    private FakeMailGateway $mail;

    private static ?string $keyPath = null;

    protected function setUp(): void
    {
        parent::setUp();
        self::$keyPath ??= sys_get_temp_dir().'/naitalk-sso-gm-test-'.getmypid().'.pem';

        config(['sso.key_path' => self::$keyPath, 'sso.issuer' => 'http://localhost/api/v1/sso', 'sso.greenmail_redirect_uri' => self::CALLBACK, 'services.ntfy.url' => null]);
        Http::fake();
        $this->artisan('sso:install')->assertSuccessful();

        $this->mail = new FakeMailGateway;
        $this->mail->addAccount('info@naitalk.com', 'info-pass');
        $this->mail->addAccount('billing@naitalk.com', 'billing-pass');
        $this->app->instance(MailGateway::class, $this->mail);
    }

    private function staff(bool $grant = true): User
    {
        $user = User::factory()->create(['role' => 'admin_staff', 'password' => Hash::make('right-password')]);
        $user->forceFill(['totp_secret' => Totp::newSecret(), 'totp_confirmed_at' => now()])->save();

        if ($grant) {
            SsoGrant::create(['user_id' => $user->id, 'client_id' => 'greenmail']);
        }

        return $user;
    }

    /** Full NAI TALK sign-in round trip for GreenMail. @return array{code: string, verifier: string, nonce: string} */
    private function ssoCode(User $user): array
    {
        $verifier = Jwt::b64(random_bytes(48));
        $nonce = 'n'.bin2hex(random_bytes(6));
        $state = 's'.bin2hex(random_bytes(6));

        $this->get('/api/v1/sso/authorize?'.http_build_query([
            'response_type' => 'code', 'client_id' => 'greenmail', 'redirect_uri' => self::CALLBACK, 'scope' => 'openid',
            'state' => $state, 'nonce' => $nonce, 'code_challenge' => Jwt::b64(hash('sha256', $verifier, true)), 'code_challenge_method' => 'S256',
        ]));

        if (! session(\App\Services\Sso\IdentityProvider::SESSION_KEY)) {
            $this->post('/api/v1/sso/login', ['email' => $user->email, 'password' => 'right-password']);
            $this->travel(31)->seconds();
            $response = $this->post('/api/v1/sso/code', ['code' => Totp::codeAt(Totp::base32Decode($user->fresh()->totp_secret), intdiv(now()->getTimestamp(), 30))]);
        } else {
            $response = $this->get('/api/v1/sso/authorize?'.http_build_query([
                'response_type' => 'code', 'client_id' => 'greenmail', 'redirect_uri' => self::CALLBACK, 'scope' => 'openid',
                'state' => $state, 'nonce' => $nonce, 'code_challenge' => Jwt::b64(hash('sha256', $verifier, true)), 'code_challenge_method' => 'S256',
            ]));
        }

        parse_str((string) parse_url((string) $response->headers->get('Location'), PHP_URL_QUERY), $query);
        $this->assertArrayHasKey('code', $query, 'NAI TALK sign-in returned a code');

        return ['code' => $query['code'], 'verifier' => $verifier, 'nonce' => $nonce];
    }

    private function mailboxToken(string $email, string $password): string
    {
        return $this->postJson('/api/v1/greenmail/session', ['email' => $email, 'password' => $password])->assertCreated()->json('token');
    }

    private function link(User $user, string $email, string $password): void
    {
        $token = $this->mailboxToken($email, $password);
        $sso = $this->ssoCode($user);
        $this->withHeader('X-Greenmail-Token', $token)->postJson('/api/v1/greenmail/sso/link', [
            'code' => $sso['code'], 'code_verifier' => $sso['verifier'], 'nonce' => $sso['nonce'],
        ])->assertOk();
        $this->flushHeaders();
    }

    public function test_linked_mailboxes_open_with_nai_talk_sign_in_and_nothing_else(): void
    {
        $user = $this->staff();
        $this->link($user, 'info@naitalk.com', 'info-pass');

        $sso = $this->ssoCode($user);
        $response = $this->postJson('/api/v1/greenmail/sso/session', ['code' => $sso['code'], 'code_verifier' => $sso['verifier'], 'nonce' => $sso['nonce']])->assertOk();

        $this->assertSame(['info@naitalk.com'], array_column($response->json('accounts'), 'email'), 'billing@ was never linked');
        $this->withHeader('X-Greenmail-Token', $response->json('accounts.0.token'))->getJson('/api/v1/greenmail/session')->assertOk()->assertJsonPath('email', 'info@naitalk.com');
        $this->assertSame((string) $user->id, (string) GreenmailSession::where('email', 'info@naitalk.com')->whereNotNull('sso_user_id')->value('sso_user_id'));
    }

    public function test_link_needs_both_the_mailbox_password_session_and_nai_talk_sign_in(): void
    {
        $user = $this->staff();
        $sso = $this->ssoCode($user);

        $this->postJson('/api/v1/greenmail/sso/link', ['code' => $sso['code'], 'code_verifier' => $sso['verifier'], 'nonce' => $sso['nonce']])->assertUnauthorized();

        $token = $this->mailboxToken('info@naitalk.com', 'info-pass');
        $this->withHeader('X-Greenmail-Token', $token)->postJson('/api/v1/greenmail/sso/link', ['code' => 'made-up', 'code_verifier' => $sso['verifier'], 'nonce' => $sso['nonce']])->assertStatus(422);

        $this->assertSame(0, DB::table('greenmail_sso_links')->count());
    }

    public function test_a_session_opened_by_sso_cannot_be_used_to_link_again(): void
    {
        $user = $this->staff();
        $this->link($user, 'info@naitalk.com', 'info-pass');
        $other = $this->staff();

        $sso = $this->ssoCode($user);
        $token = $this->postJson('/api/v1/greenmail/sso/session', ['code' => $sso['code'], 'code_verifier' => $sso['verifier'], 'nonce' => $sso['nonce']])->json('accounts.0.token');

        // A second person signs in on the same browser (the first one's sign-in is simply forgotten here,
        // not signed out, so the GreenMail session opened by SSO is still alive).
        session()->forget(\App\Services\Sso\IdentityProvider::SESSION_KEY);
        $sso2 = $this->ssoCode($other);
        $this->withHeader('X-Greenmail-Token', $token)->postJson('/api/v1/greenmail/sso/link', ['code' => $sso2['code'], 'code_verifier' => $sso2['verifier'], 'nonce' => $sso2['nonce']])->assertStatus(422);
        $this->assertSame(0, DB::table('greenmail_sso_links')->where('user_id', $other->id)->count());
    }

    public function test_without_a_greenmail_grant_nothing_opens(): void
    {
        $user = $this->staff(grant: false);
        SsoGrant::create(['user_id' => $user->id, 'client_id' => 'naitalk-admin']);

        $verifier = Jwt::b64(random_bytes(48));
        $this->get('/api/v1/sso/authorize?'.http_build_query([
            'response_type' => 'code', 'client_id' => 'greenmail', 'redirect_uri' => self::CALLBACK, 'scope' => 'openid',
            'state' => 's1', 'nonce' => 'n1', 'code_challenge' => Jwt::b64(hash('sha256', $verifier, true)), 'code_challenge_method' => 'S256',
        ]));
        $this->post('/api/v1/sso/login', ['email' => $user->email, 'password' => 'right-password']);
        $location = (string) $this->post('/api/v1/sso/code', ['code' => Totp::codeAt(Totp::base32Decode($user->fresh()->totp_secret), intdiv(now()->getTimestamp(), 30))])->headers->get('Location');

        $this->assertStringContainsString('error=access_denied', $location);
    }

    public function test_changed_mailbox_password_drops_the_link(): void
    {
        $user = $this->staff();
        $this->link($user, 'info@naitalk.com', 'info-pass');
        $this->mail->addAccount('info@naitalk.com', 'changed-elsewhere');

        $sso = $this->ssoCode($user);
        $this->postJson('/api/v1/greenmail/sso/session', ['code' => $sso['code'], 'code_verifier' => $sso['verifier'], 'nonce' => $sso['nonce']])
            ->assertOk()->assertJsonPath('accounts', [])->assertJsonPath('relink', ['info@naitalk.com']);

        $this->assertSame(0, DB::table('greenmail_sso_links')->count());
    }

    public function test_sign_out_everywhere_ends_greenmail_sessions_opened_by_sso_only(): void
    {
        $user = $this->staff();
        $this->link($user, 'info@naitalk.com', 'info-pass');
        $passwordSession = $this->mailboxToken('billing@naitalk.com', 'billing-pass');

        $sso = $this->ssoCode($user);
        $ssoToken = $this->postJson('/api/v1/greenmail/sso/session', ['code' => $sso['code'], 'code_verifier' => $sso['verifier'], 'nonce' => $sso['nonce']])->json('accounts.0.token');

        $this->post('/api/v1/sso/logout-everywhere');

        $this->withHeader('X-Greenmail-Token', $ssoToken)->getJson('/api/v1/greenmail/session')->assertUnauthorized();
        $this->withHeader('X-Greenmail-Token', $passwordSession)->getJson('/api/v1/greenmail/session')->assertOk();
    }

    public function test_unlink_from_inside_the_mailbox(): void
    {
        $user = $this->staff();
        $this->link($user, 'info@naitalk.com', 'info-pass');
        $token = $this->mailboxToken('info@naitalk.com', 'info-pass');

        $this->withHeader('X-Greenmail-Token', $token)->postJson('/api/v1/greenmail/sso/unlink')->assertOk();
        $this->assertSame(0, DB::table('greenmail_sso_links')->count());
    }
}
