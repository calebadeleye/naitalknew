<?php

namespace Tests\Feature;

use App\Models\NaiGrowthEmailDraft;
use App\Models\User;
use App\Services\NaiGrowth\NaiGrowthToolExecutor;
use App\Services\NaiGrowth\WebsiteProspectChecker;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use Tests\TestCase;

class NaiGrowthProspectingTest extends TestCase
{
    use RefreshDatabase;

    /** A checker that treats every test host as a public website. */
    private function checker(): WebsiteProspectChecker
    {
        return new class extends WebsiteProspectChecker
        {
            protected function isPublicHost(string $host): bool
            {
                return ! in_array($host, ['localhost', '127.0.0.1', '10.0.0.5'], true);
            }
        };
    }

    public function test_it_recognises_an_online_shop_its_payments_and_its_contact_email(): void
    {
        Http::fake([
            'https://adunnifabrics.com.ng' => Http::response(<<<'HTML'
                <html><head><title>Adunni Fabrics | Ankara &amp; Lace</title>
                <link rel="stylesheet" href="/wp-content/plugins/woocommerce/style.css"></head>
                <body><a href="/contact-us">Contact</a>
                <div class="product-price">₦12,500</div><div>₦18,000</div><div>₦25,000</div>
                <button class="add_to_cart_button">Add to cart</button>
                <script src="https://js.paystack.co/v1/inline.js"></script>
                <img src="logo@2x.png"></body></html>
                HTML),
            'https://adunnifabrics.com.ng/contact-us' => Http::response('<p>Email: hello@adunnifabrics.com.ng or call 0803 123 4567</p><a href="https://wa.me/2348031234567">WhatsApp</a>'),
        ]);

        $result = $this->checker()->check('adunnifabrics.com.ng');

        $this->assertTrue($result['sells_online']);
        $this->assertSame(['WooCommerce (WordPress)'], $result['platform']);
        $this->assertSame(['Paystack'], $result['payment_providers_seen']);
        $this->assertSame(['hello@adunnifabrics.com.ng'], $result['contact_emails']);
        $this->assertSame(['08031234567'], $result['phones']);
        $this->assertSame('2348031234567', $result['whatsapp']);
        $this->assertSame('Adunni Fabrics | Ankara & Lace', $result['business_name']);
        $this->assertStringContainsString('sells online', $result['summary']);
    }

    public function test_only_the_businesses_own_addresses_are_offered_for_pitching(): void
    {
        Http::fake(['https://shop.example.ng' => Http::response(<<<'HTML'
            <html><title>Tola Wigs</title><body>
            <p>Questions? example@gmail.com support@starapps.studio jobs@shop.example.ng legal@example.ng</p>
            <p>Owner: tolawigs@gmail.com — Sales: sales@example.ng</p>
            <h1>Tola Wigs</h1><h2>Bone straight wigs</h2><h3 class="card__heading">Pixie Curl Bob 12"</h3><h2>Cart</h2>
            <script>var h = "<h2>not this</h2>";</script>
            </body></html>
            HTML)]);

        $result = $this->checker()->check('https://shop.example.ng');

        $this->assertSame(['sales@example.ng', 'tolawigs@gmail.com'], $result['contact_emails']);
        $this->assertSame(['Tola Wigs', 'Bone straight wigs', 'Pixie Curl Bob 12"'], $result['page_highlights']);
    }

    public function test_a_plain_company_site_is_not_called_a_shop(): void
    {
        Http::fake(['https://lawfirm.example.ng' => Http::response('<html><title>Okafor &amp; Co</title><p>Legal advice since 1998.</p></html>')]);

        $result = $this->checker()->check('https://lawfirm.example.ng');

        $this->assertFalse($result['sells_online']);
        $this->assertSame([], $result['contact_emails']);
    }

    public function test_a_charity_with_a_paystack_donation_page_is_not_a_shop(): void
    {
        Http::fake(['https://helpinghands.org.ng' => Http::response('<html><title>Helping Hands</title><a href="https://paystack.shop/pay/helpinghands">Donate</a><p>info@helpinghands.org.ng</p></html>')]);

        $result = $this->checker()->check('helpinghands.org.ng');

        $this->assertFalse($result['sells_online']);
        $this->assertSame(['Paystack'], $result['payment_providers_seen']);
    }

    public function test_an_unreachable_site_is_reported_not_guessed(): void
    {
        Http::fake(['*' => Http::response('', 503)]);

        $result = $this->checker()->check('deadshop.example.ng');

        $this->assertFalse($result['reachable']);
        $this->assertStringContainsString('Could not open', $result['summary']);
    }

    public function test_it_never_visits_our_own_network(): void
    {
        Http::fake();

        $this->assertFalse($this->checker()->check('http://127.0.0.1/admin')['reachable']);
        $this->assertFalse($this->checker()->check('http://10.0.0.5')['reachable']);
        Http::assertNothingSent();

        $this->expectException(InvalidArgumentException::class);
        $this->checker()->check('http://localhost:8080');
    }

    public function test_the_same_address_is_never_pitched_twice(): void
    {
        $admin = User::factory()->create(['role' => 'super_admin']);
        $tools = app(NaiGrowthToolExecutor::class);

        $tools->draftEmail($admin->id, 'Hello@AdunniFabrics.com.ng', 'Adunni Fabrics', 'Quick idea for Adunni Fabrics', 'Hi Adunni Fabrics team, ...');

        try {
            $tools->draftEmail($admin->id, 'hello@adunnifabrics.com.ng', 'Adunni Fabrics', 'Another idea', 'Hi again');
            $this->fail('A second draft to the same address was allowed.');
        } catch (InvalidArgumentException $exception) {
            $this->assertStringContainsString('already a draft', $exception->getMessage());
        }

        NaiGrowthEmailDraft::query()->update(['status' => 'sent', 'sent_at' => now()]);

        $this->expectExceptionMessage('was already emailed');
        $tools->draftEmail($admin->id, 'hello@adunnifabrics.com.ng', null, 'Follow up', 'Hi');
    }

    public function test_a_discarded_draft_does_not_block_a_new_one(): void
    {
        $admin = User::factory()->create(['role' => 'super_admin']);
        $tools = app(NaiGrowthToolExecutor::class);

        $tools->draftEmail($admin->id, 'shop@example.ng', null, 'One', 'Hi');
        NaiGrowthEmailDraft::query()->update(['status' => 'discarded']);

        $this->assertArrayHasKey('draft_id', $tools->draftEmail($admin->id, 'shop@example.ng', null, 'Two', 'Hi'));
    }
}
