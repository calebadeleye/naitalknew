<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\NaiTalkPasswordReset;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class PasswordResetTest extends TestCase
{
    use RefreshDatabase;

    private function client(): User
    {
        return User::factory()->create([
            'email' => 'client@example.com',
            'role' => 'client',
            'account_status' => 'active',
        ]);
    }

    /** @return list<string> the token from each reset email sent */
    private function sentTokens(User $user): array
    {
        $tokens = [];
        Notification::assertSentTo($user, NaiTalkPasswordReset::class, function (NaiTalkPasswordReset $n) use (&$tokens) {
            parse_str((string) parse_url($n->resetUrl, PHP_URL_QUERY), $query);
            $tokens[] = $query['token'];

            return true;
        });

        return $tokens;
    }

    private function reset(string $token)
    {
        return $this->postJson('/api/v1/auth/reset-password', [
            'email' => 'client@example.com',
            'token' => $token,
            'password' => 'a-new-password-1',
            'password_confirmation' => 'a-new-password-1',
        ]);
    }

    public function test_repeat_requests_send_the_same_link_so_an_older_email_still_works(): void
    {
        Notification::fake();
        $user = $this->client();

        $this->postJson('/api/v1/auth/forgot-password', ['email' => 'client@example.com'])->assertOk();
        $this->postJson('/api/v1/auth/forgot-password', ['email' => 'client@example.com'])->assertOk();
        $this->postJson('/api/v1/auth/forgot-password', ['email' => 'client@example.com'])->assertOk();

        $tokens = $this->sentTokens($user);
        $this->assertCount(3, $tokens);
        $this->assertCount(1, array_unique($tokens));

        $this->reset($tokens[0])->assertOk();
        $this->assertTrue(Hash::check('a-new-password-1', $user->fresh()->password));
        $this->assertSame(0, DB::table('password_reset_tokens')->count());
    }

    public function test_a_link_expires_after_sixty_minutes(): void
    {
        Notification::fake();
        $user = $this->client();

        $this->postJson('/api/v1/auth/forgot-password', ['email' => 'client@example.com'])->assertOk();
        $token = $this->sentTokens($user)[0];

        $this->travel(61)->minutes();

        $this->reset($token)->assertStatus(422)->assertJsonValidationErrors('email');
        $this->assertFalse(Hash::check('a-new-password-1', $user->fresh()->password));
    }

    public function test_a_request_after_expiry_issues_a_new_link(): void
    {
        Notification::fake();
        $user = $this->client();

        $this->postJson('/api/v1/auth/forgot-password', ['email' => 'client@example.com'])->assertOk();
        $this->travel(61)->minutes();
        $this->postJson('/api/v1/auth/forgot-password', ['email' => 'client@example.com'])->assertOk();

        [$old, $new] = $this->sentTokens($user);
        $this->assertNotSame($old, $new);
        $this->reset($old)->assertStatus(422);
        $this->reset($new)->assertOk();
    }

    public function test_a_wrong_token_is_rejected(): void
    {
        Notification::fake();
        $user = $this->client();

        $this->postJson('/api/v1/auth/forgot-password', ['email' => 'client@example.com'])->assertOk();

        $this->reset(str_repeat('x', 64))->assertStatus(422);
        $this->assertFalse(Hash::check('a-new-password-1', $user->fresh()->password));
    }

    public function test_a_hashed_token_saved_before_this_change_still_works(): void
    {
        $user = $this->client();
        DB::table('password_reset_tokens')->insert([
            'email' => 'client@example.com',
            'token' => Hash::make('legacy-token'),
            'created_at' => now(),
        ]);

        $this->reset('legacy-token')->assertOk();
        $this->assertTrue(Hash::check('a-new-password-1', $user->fresh()->password));
    }
}
