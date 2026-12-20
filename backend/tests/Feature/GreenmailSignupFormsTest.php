<?php

namespace Tests\Feature;

use App\Models\Greenmail\GreenmailCampaign;
use App\Models\Greenmail\GreenmailContact;
use App\Models\Greenmail\GreenmailContactGroup;
use App\Models\Greenmail\GreenmailSignup;
use App\Models\Greenmail\GreenmailSignupForm;
use App\Models\Greenmail\GreenmailUnsubscribe;
use App\Notifications\GreenmailSignupConfirmation;
use App\Services\Greenmail\FakeMailGateway;
use App\Services\Greenmail\MailGateway;
use App\Services\Greenmail\SignupForms;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class GreenmailSignupFormsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $mail = new FakeMailGateway;
        $mail->addAccount('info@church.org', 'mailbox-pass');
        $mail->addAccount('other@example.com', 'other-pass');
        $this->app->instance(MailGateway::class, $mail);
        Notification::fake();
    }

    private function signIn(string $email = 'info@church.org', string $password = 'mailbox-pass'): string
    {
        return $this->postJson('/api/v1/greenmail/session', ['email' => $email, 'password' => $password])->assertCreated()->json('token');
    }

    private function gm(string $token): static
    {
        return $this->withHeader('X-Greenmail-Token', $token);
    }

    /** @return array<string, mixed> the form as the API shows it */
    private function makeForm(array $data = []): array
    {
        return $this->gm($this->signIn())->postJson('/api/v1/greenmail/signup-forms', $data + ['group_name' => 'Newsletter', 'title' => 'Church newsletter'])
            ->assertCreated()->json('form');
    }

    /** The confirmation link from the last email sent to this address. */
    private function confirmUrl(string $email): string
    {
        $url = null;
        Notification::assertSentTo(new AnonymousNotifiable, GreenmailSignupConfirmation::class, function ($notification, $channels, $notifiable) use ($email, &$url) {
            if (($notifiable->routes['mail'] ?? null) === $email) {
                $url = $notification->confirmUrl;
            }

            return true;
        });
        $this->assertNotNull($url, "No confirmation email went to {$email}");

        return (string) parse_url($url, PHP_URL_PATH);
    }

    public function test_a_mailbox_creates_a_form_for_a_new_group_with_a_public_key_and_a_secret(): void
    {
        $form = $this->makeForm(['allowed_origins' => 'https://www.church.org/, church.org']);

        $this->assertMatchesRegularExpression('/^gmf_[a-z0-9]{24}$/', $form['key']);
        $this->assertStringStartsWith('gms_', $form['secret']);
        $this->assertSame('Church newsletter', $form['title']);
        $this->assertSame('Newsletter', $form['group']['name']);
        $this->assertSame('https://www.church.org https://church.org', $form['allowed_origins']);
        $this->assertStringEndsWith("/api/v1/greenmail/forms/{$form['key']}/subscribe", $form['subscribe_url']);
        $this->assertStringNotContainsString($form['secret'], GreenmailSignupForm::firstOrFail()->secret_encrypted);

        // One form per group.
        $this->gm($this->signIn())->postJson('/api/v1/greenmail/signup-forms', ['group_id' => $form['group']['id']])
            ->assertStatus(422)->assertJsonValidationErrors('group_id');
    }

    public function test_form_addresses_use_the_greenmail_api_url_when_set(): void
    {
        config(['greenmail.api_url' => 'https://www.example.com']);

        $this->assertStringStartsWith('https://www.example.com/api/v1/greenmail/forms/gmf_', $this->makeForm()['subscribe_url']);
    }

    public function test_the_confirmation_email_is_in_the_lists_name_not_naitalks(): void
    {
        config(['mail.from.address' => 'hello@naitalk.com', 'mail.from.name' => 'NAI TALK']);
        $notification = new GreenmailSignupConfirmation('Redemption Hour Ministry', 'info@church.org', 'https://www.example.com/confirm/abc');

        $mail = $notification->toMail(new AnonymousNotifiable);

        $this->assertSame(['hello@naitalk.com', 'Redemption Hour Ministry'], $mail->from);
        $this->assertSame([['info@church.org', null]], $mail->replyTo);
        $this->assertSame('Please confirm your subscription to Redemption Hour Ministry', $mail->subject);

        $html = (string) $mail->render();
        $this->assertStringContainsString('Redemption Hour Ministry', $html);
        $this->assertStringContainsString('href="https://www.example.com/confirm/abc"', $html);
        $this->assertStringNotContainsString('NAI TALK', $html);
        $this->assertStringNotContainsString('naitalk', strtolower($html));
    }

    public function test_the_owner_sees_who_subscribed_who_is_waiting_and_who_left(): void
    {
        $form = $this->makeForm();
        foreach (['ada@example.com' => 'Ada', 'bola@example.com' => null, 'chi@example.com' => 'Chi'] as $email => $name) {
            $this->postJson("/api/v1/greenmail/forms/{$form['key']}/subscribe", ['email' => $email, 'name' => $name])->assertOk();
        }
        $this->post($this->confirmUrl('ada@example.com'))->assertOk();
        $this->post($this->confirmUrl('chi@example.com'))->assertOk();
        app(SignupForms::class)->unsubscribe(GreenmailSignup::query()->where('email', 'chi@example.com')->firstOrFail());

        $list = collect($this->gm($this->signIn())->getJson("/api/v1/greenmail/signup-forms/{$form['id']}/subscribers")->assertOk()->json('subscribers'))->keyBy('email');

        $this->assertSame('subscribed', $list['ada@example.com']['status']);
        $this->assertSame('Ada', $list['ada@example.com']['name']);
        $this->assertNotNull($list['ada@example.com']['confirmed_at']);
        $this->assertSame('pending', $list['bola@example.com']['status']);
        $this->assertSame('unsubscribed', $list['chi@example.com']['status']);
        $this->assertArrayNotHasKey('ip', $list['ada@example.com']);

        $this->travel(8)->days();
        $this->assertSame('expired', collect($this->gm($this->signIn())->getJson("/api/v1/greenmail/signup-forms/{$form['id']}/subscribers")->json('subscribers'))->firstWhere('email', 'bola@example.com')['status']);

        $other = $this->signIn('other@example.com', 'other-pass');
        $this->flushHeaders();
        $this->gm($other)->getJson("/api/v1/greenmail/signup-forms/{$form['id']}/subscribers")->assertNotFound();
    }

    public function test_a_list_can_be_renamed_and_a_blank_name_is_ignored(): void
    {
        $form = $this->makeForm();
        $token = $this->signIn();

        $this->gm($token)->putJson("/api/v1/greenmail/signup-forms/{$form['id']}", ['title' => 'Redemption Hour Ministries'])
            ->assertOk()->assertJsonPath('form.title', 'Redemption Hour Ministries');
        $this->gm($token)->putJson("/api/v1/greenmail/signup-forms/{$form['id']}", ['title' => '  '])
            ->assertOk()->assertJsonPath('form.title', 'Redemption Hour Ministries');
    }

    public function test_forms_belong_to_their_mailbox(): void
    {
        $form = $this->makeForm();
        $other = $this->signIn('other@example.com', 'other-pass');

        $this->gm($other)->getJson('/api/v1/greenmail/signup-forms')->assertOk()->assertJsonCount(0, 'forms');
        $this->gm($other)->putJson("/api/v1/greenmail/signup-forms/{$form['id']}", ['title' => 'Mine'])->assertNotFound();
        $this->gm($other)->deleteJson("/api/v1/greenmail/signup-forms/{$form['id']}")->assertNotFound();
        $otherGroup = GreenmailContactGroup::query()->where('owner_email', 'info@church.org')->firstOrFail();
        $this->gm($other)->postJson('/api/v1/greenmail/signup-forms', ['group_id' => $otherGroup->id])->assertNotFound();
    }

    public function test_signing_up_needs_the_emailed_confirmation_before_joining_the_group(): void
    {
        $form = $this->makeForm();

        $this->postJson("/api/v1/greenmail/forms/{$form['key']}/subscribe", ['email' => 'Ada@Example.com', 'name' => 'Ada Obi'])
            ->assertOk()->assertJson(['status' => 'pending']);

        $this->assertSame(0, GreenmailContact::query()->count());
        $path = $this->confirmUrl('ada@example.com');

        // Opening the link (or a link scanner opening it) only shows a button.
        $this->get($path)->assertOk()->assertSee('Yes, subscribe me')->assertSee('ada@example.com');
        $this->assertSame(0, GreenmailContact::query()->count());

        $this->post($path)->assertOk()->assertSee('You’re subscribed', false)->assertSee('Unsubscribe');

        $contact = GreenmailContact::query()->where('owner_email', 'info@church.org')->where('email', 'ada@example.com')->firstOrFail();
        $this->assertSame('Ada Obi', $contact->name);
        $this->assertTrue(GreenmailContactGroup::query()->findOrFail($form['group']['id'])->contacts()->whereKey($contact->id)->exists());

        // The link works once.
        $this->post($path)->assertNotFound();

        // Signing up again: already there, nothing sent.
        Notification::fake();
        $this->postJson("/api/v1/greenmail/forms/{$form['key']}/subscribe", ['email' => 'ada@example.com'])->assertOk()->assertJson(['status' => 'subscribed']);
        Notification::assertNothingSent();

        $counts = $this->gm($this->signIn())->getJson('/api/v1/greenmail/signup-forms')->json('forms.0');
        $this->assertSame(1, $counts['subscribed_count']);
        $this->assertSame(0, $counts['pending_count']);
    }

    public function test_confirmation_links_expire_and_repeat_sign_ups_dont_flood_the_inbox(): void
    {
        $form = $this->makeForm();

        $this->postJson("/api/v1/greenmail/forms/{$form['key']}/subscribe", ['email' => 'bola@example.com'])->assertOk();
        $this->postJson("/api/v1/greenmail/forms/{$form['key']}/subscribe", ['email' => 'bola@example.com'])->assertOk()->assertJson(['status' => 'pending']);
        Notification::assertSentTimes(GreenmailSignupConfirmation::class, 1);
        $path = $this->confirmUrl('bola@example.com');

        $this->travel(8)->days();
        $this->post($path)->assertNotFound()->assertSee('Link expired');
        $this->assertSame(0, GreenmailContact::query()->count());

        // Asking again later sends a fresh link.
        $this->postJson("/api/v1/greenmail/forms/{$form['key']}/subscribe", ['email' => 'bola@example.com'])->assertOk();
        Notification::assertSentTimes(GreenmailSignupConfirmation::class, 2);
    }

    public function test_leaving_the_list_takes_them_out_of_the_group_and_out_of_campaigns_until_they_sign_up_again(): void
    {
        $form = $this->makeForm();
        $this->postJson("/api/v1/greenmail/forms/{$form['key']}/subscribe", ['email' => 'chi@example.com'])->assertOk();
        $this->post($this->confirmUrl('chi@example.com'))->assertOk();

        $signup = GreenmailSignup::query()->firstOrFail();
        $leave = "/api/v1/greenmail/forms/{$form['key']}/unsubscribe/{$signup->unsubscribeToken()}";

        $this->get($leave)->assertOk()->assertSee('Unsubscribe chi@example.com');
        $this->get("/api/v1/greenmail/forms/{$form['key']}/unsubscribe/{$signup->id}.forged")->assertNotFound();
        $this->post($leave)->assertOk()->assertSee('Unsubscribed');

        $this->assertSame(0, GreenmailContactGroup::query()->findOrFail($form['group']['id'])->contacts()->count());
        $this->assertTrue(GreenmailUnsubscribe::query()->where('owner_email', 'info@church.org')->where('email', 'chi@example.com')->exists());

        // Signing up again (and confirming) is a fresh yes.
        Notification::fake();
        $this->postJson("/api/v1/greenmail/forms/{$form['key']}/subscribe", ['email' => 'chi@example.com'])->assertOk()->assertJson(['status' => 'pending']);
        $this->post($this->confirmUrl('chi@example.com'))->assertOk();
        $this->assertSame(1, GreenmailContactGroup::query()->findOrFail($form['group']['id'])->contacts()->count());
        $this->assertFalse(GreenmailUnsubscribe::query()->where('email', 'chi@example.com')->exists());
    }

    public function test_a_plain_html_form_gets_a_page_or_goes_on_to_the_thank_you_page(): void
    {
        $form = $this->makeForm();

        $this->post("/api/v1/greenmail/forms/{$form['key']}/subscribe", ['email' => 'dayo@example.com'])
            ->assertOk()->assertSee('Check your inbox');
        $this->post("/api/v1/greenmail/forms/{$form['key']}/subscribe", ['email' => 'not an address'])
            ->assertStatus(422)->assertSee('valid email address');

        $this->gm($this->signIn())->putJson("/api/v1/greenmail/signup-forms/{$form['id']}", ['redirect_url' => 'https://www.church.org/thanks?from=footer'])->assertOk();
        $this->post("/api/v1/greenmail/forms/{$form['key']}/subscribe", ['email' => 'efe@example.com'])
            ->assertStatus(303)->assertRedirect('https://www.church.org/thanks?from=footer&greenmail=pending');
    }

    public function test_bots_filling_the_hidden_field_are_ignored_quietly(): void
    {
        $form = $this->makeForm();

        $this->postJson("/api/v1/greenmail/forms/{$form['key']}/subscribe", ['email' => 'bot@example.com', 'gm_hp' => 'http://spam'])
            ->assertOk()->assertJson(['status' => 'pending']);
        Notification::assertNothingSent();
        $this->assertSame(0, GreenmailSignup::query()->count());
    }

    public function test_allowed_websites_server_only_forms_and_the_secret(): void
    {
        $form = $this->makeForm(['allowed_origins' => 'https://www.church.org']);
        $url = "/api/v1/greenmail/forms/{$form['key']}/subscribe";

        $this->withHeader('Origin', 'https://evil.example')->postJson($url, ['email' => 'a@example.com'])->assertForbidden();
        $this->withHeader('Origin', 'https://www.church.org')->postJson($url, ['email' => 'a@example.com'])->assertOk();

        $this->gm($this->signIn())->putJson("/api/v1/greenmail/signup-forms/{$form['id']}", ['server_only' => true])->assertOk();
        $this->flushHeaders();
        $this->postJson($url, ['email' => 'b@example.com'])->assertForbidden();
        $this->withHeader('X-Greenmail-Form-Secret', 'gms_wrong')->postJson($url, ['email' => 'b@example.com'])->assertForbidden();

        // The website's own server: the secret, and the visitor's address passed on.
        $this->withHeader('X-Greenmail-Form-Secret', $form['secret'])->postJson($url, ['email' => 'b@example.com', 'ip' => '203.0.113.9'])->assertOk()->assertJson(['status' => 'pending']);
        $this->assertSame('203.0.113.9', GreenmailSignup::query()->where('email', 'b@example.com')->value('ip'));

        // A new secret: the old one stops working.
        $this->flushHeaders();
        $rotated = $this->gm($this->signIn())->postJson("/api/v1/greenmail/signup-forms/{$form['id']}/secret")->assertOk()->json('form.secret');
        $this->assertNotSame($form['secret'], $rotated);
        $this->flushHeaders();
        $this->withHeader('X-Greenmail-Form-Secret', $form['secret'])->postJson($url, ['email' => 'c@example.com'])->assertForbidden();
    }

    public function test_sign_ups_are_rate_limited_per_visitor(): void
    {
        $form = $this->makeForm();

        foreach (range(1, 5) as $n) {
            $this->postJson("/api/v1/greenmail/forms/{$form['key']}/subscribe", ['email' => "p{$n}@example.com"])->assertOk();
        }
        $this->postJson("/api/v1/greenmail/forms/{$form['key']}/subscribe", ['email' => 'p6@example.com'])->assertStatus(429);
    }

    public function test_confirmed_subscribers_get_campaigns_sent_to_the_group(): void
    {
        $form = $this->makeForm();
        $this->postJson("/api/v1/greenmail/forms/{$form['key']}/subscribe", ['email' => 'funmi@example.com', 'name' => 'Funmi'])->assertOk();
        $this->post($this->confirmUrl('funmi@example.com'))->assertOk();

        $contacts = $this->gm($this->signIn())->getJson('/api/v1/greenmail/contacts?all=1')->assertOk();
        $this->assertSame(['funmi@example.com'], collect($contacts->json('contacts'))->pluck('email')->all());
        $this->assertSame([$form['group']['id']], $contacts->json('contacts.0.group_ids'));
        $this->assertSame(1, collect($contacts->json('groups'))->firstWhere('id', $form['group']['id'])['contacts_count']);
        $this->assertSame(0, GreenmailCampaign::query()->count());
    }

    public function test_deleting_a_form_keeps_the_group_and_its_people_and_unknown_forms_say_so(): void
    {
        $form = $this->makeForm();
        $this->postJson("/api/v1/greenmail/forms/{$form['key']}/subscribe", ['email' => 'gbenga@example.com'])->assertOk();
        $this->post($this->confirmUrl('gbenga@example.com'))->assertOk();

        $this->gm($this->signIn())->deleteJson("/api/v1/greenmail/signup-forms/{$form['id']}")->assertOk();
        $this->assertSame(1, GreenmailContactGroup::query()->findOrFail($form['group']['id'])->contacts()->count());

        $this->flushHeaders();
        $this->postJson("/api/v1/greenmail/forms/{$form['key']}/subscribe", ['email' => 'h@example.com'])->assertNotFound();
    }
}
