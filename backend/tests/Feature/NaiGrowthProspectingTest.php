<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\HostingPlan;
use App\Models\HostingService;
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

    /**
     * A checker that treats every test host as a public website and reads its
     * certificate from $certificateValidTo instead of the network.
     */
    private function checker(?int $certificateValidTo = null): WebsiteProspectChecker
    {
        return new class($certificateValidTo ?? now()->addDays(80)->timestamp) extends WebsiteProspectChecker
        {
            public function __construct(private readonly int $validTo) {}

            protected function isPublicHost(string $host): bool
            {
                return ! in_array($host, ['localhost', '127.0.0.1', '10.0.0.5'], true);
            }

            protected function certificate(string $host): ?array
            {
                return ['valid_to' => $this->validTo];
            }
        };
    }

    /** A healthy page: mobile-ready, current footer. */
    private function page(string $body): string
    {
        return '<html><head><meta name="viewport" content="width=device-width"></head><body>'.$body.'<footer>© '.now()->year.'</footer></body></html>';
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

    public function test_a_healthy_site_has_no_website_issues(): void
    {
        Http::fake([
            'http://goodsite.example.ng/' => Http::response('', 301, ['Location' => 'https://goodsite.example.ng/']),
            'https://goodsite.example.ng' => Http::response($this->page('<h1>Good Site</h1>')),
        ]);

        $result = $this->checker()->check('goodsite.example.ng');

        $this->assertSame([], $result['website_issues']);
        $this->assertStringContainsString('no website problems found', $result['summary']);
    }

    public function test_it_reports_the_problems_a_visitor_would_notice(): void
    {
        Http::fake([
            'http://oldsite.example.ng/' => Http::response('<html>same site, no redirect</html>', 200),
            'https://oldsite.example.ng' => Http::response(<<<'HTML'
                <html><head><meta name="generator" content="WordPress 5.4.2"><title>Okafor Motors</title></head>
                <body><img src="http://oldsite.example.ng/logo.jpg">
                <b>Warning</b>: Undefined variable $x in /home/site/index.php on line 3
                <footer>&copy; 2019 Okafor Motors</footer></body></html>
                HTML),
        ]);

        $issues = $this->checker(now()->addDays(5)->timestamp)->check('oldsite.example.ng')['website_issues'];

        $this->assertContains('SSL certificate expires in 5 day(s)', $issues);
        $this->assertContains('the http:// address does not redirect to the secure https:// one', $issues);
        $this->assertContains('some images or scripts load over insecure http://, so browsers may flag the page', $issues);
        $this->assertContains('no mobile layout (no viewport tag) — the site is hard to use on phones', $issues);
        $this->assertContains('the footer still says © 2019, so the site looks unmaintained', $issues);
        $this->assertContains('the page shows PHP warning messages to visitors', $issues);
        $this->assertContains('runs an outdated WordPress (5.4), which is a security risk', $issues);
    }

    public function test_an_expired_certificate_is_reported(): void
    {
        Http::fake([
            'http://expired.example.ng/' => Http::response('', 301, ['Location' => 'https://expired.example.ng/']),
            'https://expired.example.ng' => Http::response($this->page('<h1>Expired</h1>')),
        ]);

        $issues = $this->checker(now()->subDays(10)->timestamp)->check('expired.example.ng')['website_issues'];

        $this->assertSame(['SSL certificate expired 10 day(s) ago'], $issues);
    }

    public function test_a_shop_with_a_product_labelled_coming_soon_is_not_a_coming_soon_site(): void
    {
        Http::fake([
            'http://shop.example.ng/' => Http::response('', 301, ['Location' => 'https://shop.example.ng/']),
            'https://shop.example.ng' => Http::response($this->page('<title>Glow Shop</title><h1>Glow Shop</h1>'.str_repeat('<p>Vitamin C serum ₦12,000 — in stock. Retinol night cream ₦15,500.</p>', 12).'<span class="badge">Coming soon</span>')),
            'http://soon.example.ng/' => Http::response('', 301, ['Location' => 'https://soon.example.ng/']),
            'https://soon.example.ng' => Http::response($this->page('<title>Ade Foods | Coming Soon</title><h1>We are launching soon</h1>')),
        ]);

        $this->assertSame([], $this->checker()->check('shop.example.ng')['website_issues']);
        $this->assertSame(['the site is only a "coming soon" page'], $this->checker()->check('soon.example.ng')['website_issues']);
    }

    public function test_a_wix_or_shopify_certificate_near_renewal_is_not_a_problem(): void
    {
        Http::fake([
            'http://wixshop.example.ng/' => Http::response('', 301, ['Location' => 'https://wixshop.example.ng/']),
            'https://wixshop.example.ng' => Http::response($this->page('<title>Glow</title><img src="https://static.wixstatic.com/a.png">')),
            'http://ownshop.example.ng/' => Http::response('', 301, ['Location' => 'https://ownshop.example.ng/']),
            'https://ownshop.example.ng' => Http::response($this->page('<title>Own</title>')),
        ]);

        $soon = now()->addDays(10)->timestamp;

        $this->assertSame([], $this->checker($soon)->check('wixshop.example.ng')['website_issues']);
        $this->assertSame(['SSL certificate expires in 10 day(s)'], $this->checker($soon)->check('ownshop.example.ng')['website_issues']);
    }

    public function test_a_firewall_turning_the_check_away_is_not_called_a_broken_site(): void
    {
        Http::fake(['https://guarded.example.ng' => Http::response('Just a moment...', 403)]);

        $result = $this->checker()->check('guarded.example.ng');

        $this->assertSame([], $result['website_issues']);
        $this->assertStringContainsString('Not a website problem', $result['summary']);
    }

    public function test_a_site_whose_home_page_errors_is_reported_with_the_status(): void
    {
        Http::fake(['https://broken.example.ng' => Http::response('Service Unavailable', 503)]);

        $result = $this->checker()->check('broken.example.ng');

        $this->assertFalse($result['reachable']);
        $this->assertSame(['the home page answers with an error (HTTP 503)'], $result['website_issues']);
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
            $this->assertStringContainsString('already an email', $exception->getMessage());
        }

        NaiGrowthEmailDraft::query()->update(['status' => 'sent', 'sent_at' => now()]);

        $this->expectExceptionMessage('was already emailed');
        $tools->draftEmail($admin->id, 'hello@adunnifabrics.com.ng', null, 'Follow up', 'Hi');
    }

    public function test_a_mistyped_link_to_our_own_pages_is_refused(): void
    {
        $admin = User::factory()->create(['role' => 'super_admin']);
        $tools = app(NaiGrowthToolExecutor::class);

        try {
            $tools->draftEmail($admin->id, 'shop@example.ng', null, 'Hi', "See https://www.naipay.naitalk.com/for-sellers — two minutes.");
            $this->fail('A dead www.naipay link was accepted.');
        } catch (InvalidArgumentException $exception) {
            $this->assertStringContainsString('https://naipay.naitalk.com/for-sellers', $exception->getMessage());
        }

        $ok = $tools->draftEmail($admin->id, 'shop@example.ng', null, 'Hi', "See https://naipay.naitalk.com/for-sellers. Our SSL page is www.naitalk.com/ssl-certificate. Write to caleb@naitalk.com.");
        $this->assertArrayHasKey('draft_id', $ok);
    }

    public function test_a_draft_gets_a_greeting_and_its_link_before_the_closing_question(): void
    {
        $admin = User::factory()->create(['role' => 'super_admin']);
        $tools = app(NaiGrowthToolExecutor::class);

        $tools->draftEmail($admin->id, 'shop@example.ng', 'Glow Shop team', 'Hi', "I saw your serums.\n\nWould you try it this week?\n\nSee https://naipay.naitalk.com/for-sellers — two minutes.");
        $tools->draftEmail($admin->id, 'other@example.ng', null, 'Hi', "Hello Ada,\n\nSee https://naipay.naitalk.com/for-sellers.\n\nShall I send a walkthrough?");

        $this->assertSame("Hi Glow Shop team,\n\nI saw your serums.\n\nSee https://naipay.naitalk.com/for-sellers — two minutes.\n\nWould you try it this week?",
            NaiGrowthEmailDraft::where('recipient_email', 'shop@example.ng')->value('body'));
        $this->assertSame("Hello Ada,\n\nSee https://naipay.naitalk.com/for-sellers.\n\nShall I send a walkthrough?",
            NaiGrowthEmailDraft::where('recipient_email', 'other@example.ng')->value('body'));
    }

    public function test_our_own_clients_are_never_pitched(): void
    {
        $this->seed(\Database\Seeders\HostingPlanSeeder::class);
        $owner = User::factory()->create(['role' => 'client', 'email' => 'owner@gmail.com']);
        $client = Client::query()->create([
            'user_id' => $owner->id, 'client_code' => 'CLT-NG-1', 'company_name' => 'Gems Coaching',
            'account_type' => 'billing_client', 'client_status' => 'active', 'status' => 'active', 'country' => 'Nigeria',
        ]);
        HostingService::query()->create([
            'client_id' => $client->id, 'hosting_plan_id' => HostingPlan::query()->value('id'), 'service_number' => 'SRV-NG-1',
            'primary_domain' => 'gemscoaching.com', 'status' => 'active', 'billing_cycle' => 'annual', 'renews_at' => now()->addMonth(),
        ]);
        $admin = User::factory()->create(['role' => 'super_admin']);
        $tools = app(NaiGrowthToolExecutor::class);

        $this->assertSame('Gems Coaching', $tools->clientForWebsite('https://www.gemscoaching.com/about'));
        $this->assertNull($tools->clientForWebsite('someshop.ng'));

        $tools->rememberClientContacts(['GemsTeam@gmail.com']);

        foreach (['info@gemscoaching.com', 'owner@gmail.com', 'gemsteam@gmail.com'] as $address) {
            try {
                $tools->draftEmail($admin->id, $address, null, 'Hi', 'Hello there.');
                $this->fail("Pitched our own client at {$address}.");
            } catch (InvalidArgumentException $exception) {
                $this->assertStringContainsString("NAI TALK's own clients", $exception->getMessage());
            }
        }

        $this->assertArrayHasKey('draft_id', $tools->draftEmail($admin->id, 'shop@someshop.ng', null, 'Hi', 'Hello there.'));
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
