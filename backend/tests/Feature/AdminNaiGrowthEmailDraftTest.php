<?php

namespace Tests\Feature;

use App\Models\AppSetting;
use App\Models\NaiGrowthEmailDraft;
use App\Models\User;
use App\Services\Greenmail\FakeMailGateway;
use App\Services\Greenmail\MailGateway;
use App\Services\Greenmail\MailSender;
use App\Notifications\NaiGrowthSendFailed;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mime\RawMessage;
use Tests\TestCase;

class AdminNaiGrowthEmailDraftTest extends TestCase
{
    use RefreshDatabase;

    private FakeMailGateway $mail;

    /** @var array<int, array{message: RawMessage, username: string, password: string}> */
    private array $sent = [];

    private ?string $smtpError = null;

    protected function setUp(): void
    {
        parent::setUp();

        // 10:00 in Lagos: inside sending hours.
        Carbon::setTestNow(Carbon::parse('2026-12-18 10:00:00', 'Africa/Lagos'));
        Notification::fake();

        $this->mail = new FakeMailGateway;
        $this->mail->addAccount('caleb@naitalk.com', 'mailbox-pass');
        $this->app->instance(MailGateway::class, $this->mail);

        $sent = &$this->sent;
        $error = &$this->smtpError;
        $this->app->instance(MailSender::class, new class($sent, $error) extends MailSender
        {
            public function __construct(private array &$log, private ?string &$error) {}

            protected function transmit(RawMessage $message, ?Envelope $envelope, string $username, string $password): void
            {
                if ($this->error) {
                    throw new TransportException($this->error);
                }

                $this->log[] = ['message' => $message, 'username' => $username, 'password' => $password];
            }
        });
    }

    private function actingAsAdmin(): User
    {
        $user = User::factory()->create(['role' => 'super_admin']);
        Sanctum::actingAs($user, [], 'sanctum');

        return $user;
    }

    private function connectMailbox(): void
    {
        $this->putJson('/api/v1/admin/naigrowth/sender', [
            'email' => 'caleb@naitalk.com', 'name' => 'Caleb Adeleye', 'phone' => '07087057654', 'password' => 'mailbox-pass',
        ])->assertOk()->assertJsonPath('data.connected', true);
    }

    private function makeDraft(User $creator, array $overrides = []): NaiGrowthEmailDraft
    {
        return NaiGrowthEmailDraft::query()->create(array_merge([
            'created_by_user_id' => $creator->id,
            'recipient_email' => 'jane@example.com',
            'recipient_name' => 'Jane Doe',
            'subject' => 'Following up',
            'body' => "Hi Jane,\n\nQuick question about your shop.",
            'status' => 'pending_review',
        ], $overrides));
    }

    public function test_the_sender_defaults_to_caleb_and_starts_unconnected(): void
    {
        $this->actingAsAdmin();

        $this->getJson('/api/v1/admin/naigrowth/sender')
            ->assertOk()
            ->assertJsonPath('data.email', 'caleb@naitalk.com')
            ->assertJsonPath('data.name', 'Caleb Adeleye')
            ->assertJsonPath('data.phone', '07087057654')
            ->assertJsonPath('data.connected', false)
            ->assertJsonMissingPath('data.password_encrypted');
    }

    public function test_a_wrong_mailbox_password_is_refused_and_not_kept(): void
    {
        $this->actingAsAdmin();

        $this->putJson('/api/v1/admin/naigrowth/sender', [
            'email' => 'caleb@naitalk.com', 'name' => 'Caleb Adeleye', 'phone' => '07087057654', 'password' => 'wrong',
        ])->assertStatus(422);

        $this->assertNull(AppSetting::get('naigrowth.sender'));
    }

    public function test_the_password_is_stored_only_encrypted(): void
    {
        $this->actingAsAdmin();
        $this->connectMailbox();

        $saved = AppSetting::get('naigrowth.sender');
        $this->assertNotSame('mailbox-pass', $saved['password_encrypted']);
        $this->assertStringNotContainsString('mailbox-pass', json_encode($saved));
    }

    public function test_approving_sends_from_caleb_with_his_signature_and_files_it_in_sent(): void
    {
        $admin = $this->actingAsAdmin();
        $this->connectMailbox();
        $draft = $this->makeDraft($admin);

        $this->postJson("/api/v1/admin/naigrowth/email-drafts/{$draft->id}/approve")
            ->assertOk()
            ->assertJsonPath('data.status', 'sent');

        $this->assertCount(1, $this->sent);
        $this->assertSame('caleb@naitalk.com', $this->sent[0]['username']);
        $this->assertSame('mailbox-pass', $this->sent[0]['password']);

        $raw = $this->sent[0]['message']->toString();
        $this->assertStringContainsString('From: Caleb Adeleye <caleb@naitalk.com>', $raw);
        $this->assertStringContainsString('To: jane@example.com', $raw);
        $this->assertStringContainsString('07087057654', $raw);

        $this->assertCount(1, $this->mail->appended);
        $this->assertSame('Sent', $this->mail->appended[0]['folder']);
        $this->assertStringContainsString('Subject: Following up', $this->mail->appended[0]['raw']);

        $draft->refresh();
        $this->assertSame('sent', $draft->status);
        $this->assertNotNull($draft->sent_at);
        $this->assertSame($admin->id, $draft->reviewed_by_user_id);
    }

    public function test_approving_before_the_mailbox_is_connected_says_what_to_do(): void
    {
        $admin = $this->actingAsAdmin();
        $draft = $this->makeDraft($admin);

        $this->postJson("/api/v1/admin/naigrowth/email-drafts/{$draft->id}/approve")
            ->assertStatus(502)
            ->assertJsonFragment(['message' => 'Could not send this email — Connect the sending mailbox (caleb@naitalk.com) above before sending.']);

        $this->assertSame([], $this->sent);
        $this->assertSame('pending_review', $draft->fresh()->status);
    }

    public function test_a_changed_mailbox_password_disconnects_and_keeps_the_draft(): void
    {
        $admin = $this->actingAsAdmin();
        $this->connectMailbox();
        $draft = $this->makeDraft($admin);
        $this->smtpError = '535 5.7.8 Error: authentication failed';

        $this->postJson("/api/v1/admin/naigrowth/email-drafts/{$draft->id}/approve")
            ->assertStatus(502)
            ->assertJsonFragment(['message' => 'Could not send this email — The password for caleb@naitalk.com has changed. Enter the new one in Sending mailbox, then approve again.']);

        $this->assertSame('pending_review', $draft->fresh()->status);
        $this->getJson('/api/v1/admin/naigrowth/sender')->assertJsonPath('data.connected', false);
    }

    private function approve(NaiGrowthEmailDraft $draft)
    {
        return $this->postJson("/api/v1/admin/naigrowth/email-drafts/{$draft->id}/approve")->assertOk();
    }

    public function test_emails_approved_in_a_burst_are_spaced_out_through_the_queue(): void
    {
        $admin = $this->actingAsAdmin();
        $this->connectMailbox();
        $first = $this->makeDraft($admin, ['recipient_email' => 'a@shop.ng']);
        $second = $this->makeDraft($admin, ['recipient_email' => 'b@shop.ng']);
        $third = $this->makeDraft($admin, ['recipient_email' => 'c@shop.ng']);

        $this->approve($first)->assertJsonPath('data.status', 'sent');
        $this->approve($second)->assertJsonPath('data.status', 'queued')->assertJsonPath('message', 'Queued (#1) — emails go out at least 90 seconds apart. It goes out automatically.');
        $this->approve($third)->assertJsonPath('data.status', 'queued');
        $this->assertCount(1, $this->sent);

        $this->artisan('naigrowth:send-queued')->assertSuccessful();
        $this->assertCount(1, $this->sent, 'Nothing goes out before the gap has passed.');

        Carbon::setTestNow(now()->addSeconds(91));
        $this->artisan('naigrowth:send-queued')->assertSuccessful();
        $this->assertCount(2, $this->sent, 'Only one per gap.');
        $this->assertSame('sent', $second->fresh()->status);
        $this->assertSame('queued', $third->fresh()->status);

        Carbon::setTestNow(now()->addSeconds(91));
        $this->artisan('naigrowth:send-queued');
        $this->assertSame('sent', $third->fresh()->status);
        $this->assertCount(3, $this->mail->appended, 'Every one is filed in Sent.');
    }

    public function test_nothing_goes_out_outside_sending_hours_and_the_queue_catches_up_in_the_morning(): void
    {
        $admin = $this->actingAsAdmin();
        $this->connectMailbox();
        Carbon::setTestNow(Carbon::parse('2026-12-18 21:30:00', 'Africa/Lagos'));
        $draft = $this->makeDraft($admin);

        $this->approve($draft)->assertJsonPath('data.status', 'queued');
        $this->artisan('naigrowth:send-queued');
        $this->assertSame([], $this->sent);

        Carbon::setTestNow(Carbon::parse('2026-12-19 08:01:00', 'Africa/Lagos'));
        $this->artisan('naigrowth:send-queued');
        $this->assertSame('sent', $draft->fresh()->status);
    }

    public function test_the_hourly_and_daily_limits_hold_emails_back(): void
    {
        config(['services.naigrowth.send_per_hour' => 2, 'services.naigrowth.send_min_gap_seconds' => 0]);
        $admin = $this->actingAsAdmin();
        $this->connectMailbox();
        $drafts = collect(range(1, 3))->map(fn ($i) => $this->makeDraft($admin, ['recipient_email' => "shop{$i}@shop.ng"]));

        $drafts->each(fn ($draft) => $this->approve($draft));
        $this->artisan('naigrowth:send-queued');

        $this->assertSame(['sent', 'sent', 'queued'], $drafts->map(fn ($d) => $d->fresh()->status)->all());

        Carbon::setTestNow(now()->addMinutes(61));
        $this->artisan('naigrowth:send-queued');
        $this->assertSame('sent', $drafts[2]->fresh()->status);
    }

    public function test_a_disconnected_mailbox_pauses_the_queue_and_tells_info_once(): void
    {
        $admin = $this->actingAsAdmin();
        $this->connectMailbox();
        $this->approve($this->makeDraft($admin, ['recipient_email' => 'a@shop.ng']));
        $queued = $this->makeDraft($admin, ['recipient_email' => 'b@shop.ng']);
        $this->approve($queued)->assertJsonPath('data.status', 'queued');

        $this->smtpError = '535 5.7.8 Error: authentication failed';
        Carbon::setTestNow(now()->addMinutes(2));
        $this->artisan('naigrowth:send-queued');
        Carbon::setTestNow(now()->addMinutes(2));
        $this->artisan('naigrowth:send-queued');

        $this->assertSame('queued', $queued->fresh()->status, 'It stays in line, not failed.');
        Notification::assertSentOnDemandTimes(NaiGrowthSendFailed::class, 1);
        Notification::assertSentOnDemand(NaiGrowthSendFailed::class, fn ($n, $channels, $notifiable) => $notifiable->routes['mail'] === 'info@naitalk.com');

        $this->smtpError = null;
        $this->connectMailbox();
        Carbon::setTestNow(now()->addMinutes(2));
        $this->artisan('naigrowth:send-queued');
        $this->assertSame('sent', $queued->fresh()->status);
    }

    public function test_an_email_the_server_keeps_refusing_ends_failed_and_info_is_told(): void
    {
        $admin = $this->actingAsAdmin();
        $this->connectMailbox();
        $this->approve($this->makeDraft($admin, ['recipient_email' => 'a@shop.ng']));
        $queued = $this->makeDraft($admin, ['recipient_email' => 'b@shop.ng']);
        $this->approve($queued);
        $this->smtpError = '550 5.1.1 Recipient address rejected';

        foreach (range(1, 3) as $ignored) {
            Carbon::setTestNow(now()->addMinutes(2));
            $this->artisan('naigrowth:send-queued');
        }

        $queued->refresh();
        $this->assertSame('failed', $queued->status);
        $this->assertSame(3, $queued->send_attempts);
        $this->assertStringContainsString('550', $queued->last_error);
        Notification::assertSentOnDemandTimes(NaiGrowthSendFailed::class, 1);
    }

    public function test_a_queued_email_can_still_be_discarded(): void
    {
        $admin = $this->actingAsAdmin();
        $this->connectMailbox();
        $this->approve($this->makeDraft($admin, ['recipient_email' => 'a@shop.ng']));
        $queued = $this->makeDraft($admin, ['recipient_email' => 'b@shop.ng']);
        $this->approve($queued);

        $this->postJson("/api/v1/admin/naigrowth/email-drafts/{$queued->id}/discard")->assertOk();
        Carbon::setTestNow(now()->addMinutes(2));
        $this->artisan('naigrowth:send-queued');

        $this->assertCount(1, $this->sent);
        $this->assertSame('discarded', $queued->fresh()->status);
    }

    public function test_discarding_a_pending_draft_never_sends_it(): void
    {
        $admin = $this->actingAsAdmin();
        $this->connectMailbox();
        $draft = $this->makeDraft($admin);

        $this->postJson("/api/v1/admin/naigrowth/email-drafts/{$draft->id}/discard")
            ->assertOk()
            ->assertJsonPath('data.status', 'discarded');

        $this->assertSame([], $this->sent);
        $this->assertSame('discarded', $draft->fresh()->status);
    }

    public function test_an_already_sent_draft_cannot_be_approved_again(): void
    {
        $admin = $this->actingAsAdmin();
        $this->connectMailbox();
        $draft = $this->makeDraft($admin, ['status' => 'sent', 'sent_at' => now()]);

        $this->postJson("/api/v1/admin/naigrowth/email-drafts/{$draft->id}/approve")
            ->assertStatus(422);

        $this->assertSame([], $this->sent);
    }

    public function test_editing_a_pending_draft_updates_subject_and_body(): void
    {
        $admin = $this->actingAsAdmin();
        $draft = $this->makeDraft($admin);

        $this->putJson("/api/v1/admin/naigrowth/email-drafts/{$draft->id}", [
            'subject' => 'Edited subject',
            'body' => 'Edited body',
        ])->assertOk()->assertJsonPath('data.subject', 'Edited subject');

        $this->assertSame('Edited body', $draft->fresh()->body);
    }

    public function test_a_non_admin_cannot_reach_the_approval_queue_or_the_sender(): void
    {
        $user = User::factory()->create(['role' => 'client']);
        Sanctum::actingAs($user, [], 'sanctum');

        $this->getJson('/api/v1/admin/naigrowth/email-drafts')->assertStatus(403);
        $this->getJson('/api/v1/admin/naigrowth/sender')->assertStatus(403);
    }
}
