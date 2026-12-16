<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\CreatesDomainFixtures;
use Tests\TestCase;

class DomainSearchTest extends TestCase
{
    use CreatesDomainFixtures, RefreshDatabase;

    public function test_domain_search_calls_spaceship_service_and_returns_availability_and_pricing(): void
    {
        $this->activateDomainPricing('.com');

        $response = $this->getJson('/api/v1/public/domains/search?domain=mybusiness.com')->assertOk();

        $response->assertJson([
            'domain' => 'mybusiness.com',
            'tld' => '.com',
            'available' => true,
        ]);
        $this->assertSame(2_300_000, $response->json('registration_price_kobo'));

        $this->assertDatabaseHas('domain_sync_logs', [
            'provider' => 'spaceship',
            'action' => 'availability_check',
        ]);
    }

    public function test_unavailable_domain_is_reported_as_unavailable_and_cannot_be_purchased(): void
    {
        $this->activateDomainPricing('.com');
        ['token' => $token] = $this->registerVerifiedDomainClient('search-unavailable@example.test');

        $this->getJson('/api/v1/public/domains/search?domain=alreadytaken.com')
            ->assertOk()
            ->assertJson(['available' => false]);

        // Never verified as available, so ordering it must be refused.
        $this->withToken($token)->postJson('/api/v1/client/domains/orders', [
            'terms_accepted' => true,
            'domain_name' => 'alreadytaken.com',
        ])->assertStatus(422);
    }

    public function test_domain_search_rejects_malformed_domain_names(): void
    {
        $this->getJson('/api/v1/public/domains/search?domain=bad_name!.com')->assertStatus(422);
        $this->getJson('/api/v1/public/domains/search?domain=-leadinghyphen.com')->assertStatus(422);
    }

    /** People type a bare name, a pasted link or "www." — search what they meant. */
    public function test_domain_search_cleans_up_what_people_actually_type(): void
    {
        $this->activateDomainPricing('.com');

        $cases = [
            'mybusiness' => 'mybusiness.com',
            '  MyBusiness  ' => 'mybusiness.com',
            'my business' => 'mybusiness.com',
            'www.mybusiness.com' => 'mybusiness.com',
            'https://www.mybusiness.com.ng/about' => 'mybusiness.com.ng',
            'mybusiness.com.' => 'mybusiness.com',
        ];

        foreach ($cases as $typed => $expected) {
            $this->getJson('/api/v1/public/domains/search?domain='.urlencode($typed))
                ->assertOk()
                ->assertJsonPath('domain', $expected);
        }
    }

    public function test_available_domain_returns_no_suggestions(): void
    {
        $this->activateDomainPricing('.com');

        $response = $this->getJson('/api/v1/public/domains/search?domain=freebrandname.com')->assertOk();

        $this->assertSame([], $response->json('suggestions'));
    }

    public function test_unavailable_domain_returns_priced_available_alternatives(): void
    {
        $this->activateDomainPricing('.com');
        $this->activateDomainPricing('.ng', ['registration_price_kobo' => 800_000, 'renewal_price_kobo' => 800_000, 'markup_value_kobo' => 200_000]);
        $this->activateDomainPricing('.org', ['registration_price_kobo' => 1_200_000, 'renewal_price_kobo' => 1_200_000, 'markup_value_kobo' => 300_000]);
        // .net and .com.ng/.org.ng are deliberately left un-activated (status
        // stays 'needs_review' from the seeder) so their suggestions are
        // filtered out even though Spaceship reports them as available.

        config(['services.spaceship.sandbox_mode' => false]);
        config(['services.spaceship.api_key' => 'TEST-KEY']);
        config(['services.spaceship.api_secret' => 'TEST-SECRET']);
        config(['services.spaceship.base_url' => 'https://spaceship.test/api/v1']);

        Http::fake([
            'spaceship.test/api/v1/domains/mybrandx.com/available' => Http::response(['domain' => 'mybrandx.com', 'result' => 'unavailable'], 200),
            'spaceship.test/api/v1/domains/available' => Http::response(['domains' => [
                ['domain' => 'mybrandx.ng', 'result' => 'available'],
                ['domain' => 'mybrandx.com.ng', 'result' => 'available'],
                ['domain' => 'mybrandx.org', 'result' => 'available'],
                ['domain' => 'mybrandx.net', 'result' => 'available'],
                ['domain' => 'mybrandx.org.ng', 'result' => 'unavailable'],
                ['domain' => 'getmybrandx.com', 'result' => 'available'],
                ['domain' => 'mymybrandx.com', 'result' => 'unavailable'],
                ['domain' => 'trymybrandx.com', 'result' => 'unavailable'],
                ['domain' => 'themybrandx.com', 'result' => 'unavailable'],
                ['domain' => 'mybrandxhq.com', 'result' => 'unavailable'],
                ['domain' => 'mybrandxapp.com', 'result' => 'unavailable'],
                ['domain' => 'mybrandxonline.com', 'result' => 'unavailable'],
                ['domain' => 'mybrandxhub.com', 'result' => 'unavailable'],
                ['domain' => 'mybrandx247.com', 'result' => 'unavailable'],
            ]], 200),
        ]);

        $response = $this->getJson('/api/v1/public/domains/search?domain=mybrandx.com')->assertOk();

        $this->assertFalse($response->json('available'));
        $suggestions = collect($response->json('suggestions'));
        $domains = $suggestions->pluck('domain');

        // Available AND priced (.ng, .org, getmybrandx.com on .com).
        $this->assertTrue($domains->contains('mybrandx.ng'));
        $this->assertTrue($domains->contains('mybrandx.org'));
        $this->assertTrue($domains->contains('getmybrandx.com'));
        // Available but NOT priced (.com.ng, .net) must be filtered out.
        $this->assertFalse($domains->contains('mybrandx.com.ng'));
        $this->assertFalse($domains->contains('mybrandx.net'));
        // Unavailable candidates must never appear regardless of pricing.
        $this->assertFalse($domains->contains('mybrandx.org.ng'));
        $this->assertFalse($domains->contains('mymybrandx.com'));

        $this->assertSame(2_300_000, $suggestions->firstWhere('domain', 'getmybrandx.com')['registration_price_kobo']);
    }

    public function test_search_reports_tld_not_supported_distinctly_from_unavailable(): void
    {
        config(['services.spaceship.sandbox_mode' => false]);
        config(['services.spaceship.api_key' => 'TEST-KEY']);
        config(['services.spaceship.api_secret' => 'TEST-SECRET']);
        config(['services.spaceship.base_url' => 'https://spaceship.test/api/v1']);

        Http::fake([
            'spaceship.test/api/v1/domains/somebrand.gov/available' => Http::response([
                'domain' => 'somebrand.gov', 'result' => 'tldNotSupported', 'premiumPricing' => null,
            ], 200),
            'spaceship.test/*' => Http::response(['domains' => []], 200),
        ]);

        $response = $this->getJson('/api/v1/public/domains/search?domain=somebrand.gov')->assertOk();

        $this->assertFalse($response->json('available'));
        $this->assertFalse($response->json('tld_supported'));
    }

    /**
     * .ng availability looks at DNS first; this stands in for it. A name in
     * $nameservers has those nameservers, any other has none, and
     * $dnsWorks=false means DNS itself isn't answering.
     */
    private function fakeNgDns(array $nameservers, bool $dnsWorks = true): void
    {
        config(['services.nira.live_in_tests' => true]);

        $this->app->instance(\App\Services\Domains\NiraRdapClient::class, new class($nameservers, $dnsWorks) extends \App\Services\Domains\NiraRdapClient
        {
            public function __construct(private array $map, private bool $dnsWorks)
            {
            }

            protected function nameservers(string $domain): ?array
            {
                return $this->dnsWorks ? ($this->map[$domain] ?? []) : null;
            }
        });
    }

    private function activateComNg(): void
    {
        $this->activateDomainPricing('.com.ng', ['registration_price_kobo' => 700_000, 'renewal_price_kobo' => 700_000, 'markup_value_kobo' => 0]);
    }

    /** Spaceship can't sell .ng names; DNS and the .ng registry (NiRA) answer instead. */
    public function test_a_ng_name_with_nameservers_is_taken_without_asking_the_registry(): void
    {
        $this->activateComNg();
        $this->fakeNgDns(['jumia.com.ng' => ['ns1.example.com']]);
        Http::fake();

        $this->getJson('/api/v1/public/domains/search?domain=jumia.com.ng')
            ->assertOk()
            ->assertJsonPath('available', false)
            ->assertJsonPath('tld_supported', true);

        Http::assertNothingSent();
    }

    public function test_a_ng_name_without_nameservers_is_confirmed_with_the_registry(): void
    {
        $this->activateComNg();
        $this->fakeNgDns([]);
        Http::fake([
            'rdap.nic.net.ng/domain/freename.com.ng' => Http::response(['errorCode' => 404], 404),
            'rdap.nic.net.ng/domain/parkedname.com.ng' => Http::response(['objectClassName' => 'domain'], 200),
        ]);

        $this->getJson('/api/v1/public/domains/search?domain=freename.com.ng')
            ->assertOk()
            ->assertJsonPath('available', true)
            ->assertJsonPath('tld_supported', true)
            ->assertJsonPath('registration_price_kobo', 700_000);

        // Registered but not pointed anywhere: only the registry knows.
        $this->getJson('/api/v1/public/domains/search?domain=parkedname.com.ng')
            ->assertOk()
            ->assertJsonPath('available', false);

        Http::assertNotSent(fn ($request) => str_contains($request->url(), 'spaceship'));
    }

    /** NiRA's lookup service often fails (502s, timeouts); DNS still decides. */
    public function test_a_registry_outage_falls_back_to_dns(): void
    {
        $this->activateComNg();
        $this->fakeNgDns([]);
        Http::fake(['rdap.nic.net.ng/*' => Http::response('Bad Gateway', 502)]);

        $this->getJson('/api/v1/public/domains/search?domain=freename.com.ng')
            ->assertOk()
            ->assertJsonPath('available', true);
    }

    public function test_when_dns_is_down_search_says_unavailable_instead_of_guessing(): void
    {
        $this->activateComNg();
        $this->fakeNgDns([], dnsWorks: false);
        Http::fake();

        $this->getJson('/api/v1/public/domains/search?domain=freename.com.ng')->assertStatus(503);
    }

    public function test_a_taken_com_suggests_available_nigerian_names(): void
    {
        $this->activateDomainPricing('.com');
        $this->activateComNg();
        config(['services.spaceship.sandbox_mode' => false]);
        config(['services.spaceship.api_key' => 'TEST-KEY']);
        config(['services.spaceship.api_secret' => 'TEST-SECRET']);
        config(['services.spaceship.base_url' => 'https://spaceship.test/api/v1']);
        // brandq.ng and brandq.org.ng are registered; brandq.com.ng is free.
        $this->fakeNgDns(['brandq.ng' => ['ns1.example.com'], 'brandq.org.ng' => ['ns1.example.com']]);

        Http::fake([
            'spaceship.test/api/v1/domains/brandq.com/available' => Http::response(['domain' => 'brandq.com', 'result' => 'unavailable'], 200),
            'spaceship.test/api/v1/domains/available' => Http::response(['domains' => []], 200),
        ]);

        $suggestions = collect($this->getJson('/api/v1/public/domains/search?domain=brandq.com')->assertOk()->json('suggestions'));

        $this->assertSame(['brandq.com.ng'], $suggestions->pluck('domain')->all());
        // Its Buy button goes straight to checkout, which needs a fresh check.
        $this->assertTrue(app(\App\Services\Domains\SpaceshipDomainAvailabilityService::class)->wasRecentlyVerifiedAvailable('brandq.com.ng'));
        // Suggestions never wait on the slow registry, and .ng never goes to Spaceship.
        Http::assertNotSent(fn ($request) => str_contains($request->url(), 'rdap.nic.net.ng'));
        Http::assertNotSent(fn ($request) => str_contains($request->url(), 'spaceship') && str_contains((string) $request->body(), '.ng"'));
    }

    public function test_a_suggestion_lookup_failure_never_breaks_the_primary_search_result(): void
    {
        $this->activateDomainPricing('.com');

        config(['services.spaceship.sandbox_mode' => false]);
        config(['services.spaceship.api_key' => 'TEST-KEY']);
        config(['services.spaceship.api_secret' => 'TEST-SECRET']);
        config(['services.spaceship.base_url' => 'https://spaceship.test/api/v1']);

        Http::fake([
            'spaceship.test/api/v1/domains/stillworks.com/available' => Http::response(['domain' => 'stillworks.com', 'result' => 'unavailable'], 200),
            // The bulk suggestions call fails outright — must not surface as a 503.
            'spaceship.test/api/v1/domains/available' => Http::response(['message' => 'Internal error'], 500),
        ]);

        $response = $this->getJson('/api/v1/public/domains/search?domain=stillworks.com')->assertOk();

        $this->assertFalse($response->json('available'));
        $this->assertSame([], $response->json('suggestions'));
    }

    public function test_public_pricing_endpoint_lists_only_active_tlds_with_real_prices(): void
    {
        $this->activateDomainPricing('.com', ['registration_price_kobo' => 750_000, 'markup_value_kobo' => 0]);
        // .ng left at the seeder's default 'needs_review' status — must not appear.

        $response = $this->getJson('/api/v1/public/domains/pricing')->assertOk();
        $rows = collect($response->json('data'));

        $this->assertSame(750_000, $rows->firstWhere('tld', '.com')['registration_price_kobo']);
        $this->assertFalse($rows->contains('tld', '.ng'));
    }
}
