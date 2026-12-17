<?php

namespace Tests\Feature;

use App\Models\AppSetting;
use App\Models\NaiGrowthEmailDraft;
use App\Models\User;
use App\Services\Greenmail\FakeMailGateway;
use App\Services\Greenmail\MailGateway;
use App\Services\Greenmail\MailSender;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
