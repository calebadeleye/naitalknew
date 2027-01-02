<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Client;
use App\Models\DnsZone;
use App\Models\Domain;
use App\Services\Dns\DnsProviderResolver;
use App\Services\Dns\FakeDnsProvider;
use App\Services\Dns\NameserverLookup;
use App\Services\Domains\Nameservers\DomainNameserverService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\CreatesDomainFixtures;
use Tests\Concerns\FakesIspConfig;
use Tests\TestCase;

class ClientDomainDnsTest extends TestCase
{
    use CreatesDomainFixtures, FakesIspConfig, RefreshDatabase;

    private string $token;

    private Client $client;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fakeIspConfig();
        config([
            'dns.enabled' => true,
            'dns.nameservers' => ['ns1.dns.test', 'ns2.dns.test'],
            'dns.template.web_ip' => '203.0.113.5',
            'dns.template.mail_host' => 'mail.dns.test',
        ]);
        ['token' => $this->token, 'client' => $this->client] = $this->registerVerifiedDomainClient('dns@example.test');
    }

    private function domain(string $name = 'mysite.com', array $overrides = []): Domain
    {
        return Domain::query()->create(array_merge([
            'client_id' => $this->client->id, 'domain_name' => $name, 'tld' => '.com', 'source' => 'spaceship_registered',
            'provider' => 'spaceship', 'status' => 'active',
        ], $overrides));
    }

    private function url(Domain $domain, string $path = 'dns'): string
    {
        return "/api/v1/client/domains/{$domain->id}/{$path}";
    }

    private function enabled(string $name = 'mysite.com'): Domain
    {
        $domain = $this->domain($name);
        $this->withToken($this->token)->postJson($this->url($domain))->assertCreated();

        return $domain;
    }

    private function server(string $provider = 'powerdns'): FakeDnsProvider
    {
        return app(DnsProviderResolver::class)->for($provider);
    }

    private function add(Domain $domain, array $record)
    {
        return $this->withToken($this->token)->postJson($this->url($domain, 'dns/records'), $record);
    }

    public function test_everything_is_hidden_while_the_switch_is_off(): void
    {
        $domain = $this->domain();
        config(['dns.enabled' => false]);

        $this->withToken($this->token)->getJson('/api/v1/client/dns/status')->assertOk()->assertExactJson(['enabled' => false]);
        $this->getJson($this->url($domain))->assertNotFound();
        $this->postJson($this->url($domain))->assertNotFound();
        $this->postJson($this->url($domain, 'dns/records'), ['type' => 'A', 'content' => '203.0.113.1'])->assertNotFound();
        $this->putJson($this->url($domain, 'nameservers'), ['mode' => 'naitalk'])->assertNotFound();
        $this->assertDatabaseCount('dns_zones', 0);
    }

    public function test_the_switch_is_off_by_default(): void
    {
        // Read from the files, so a developer's own .env can't change the answer.
        $this->assertStringContainsString("env('DNS_ENABLED', false)", file_get_contents(config_path('dns.php')));
        $this->assertStringContainsString("\nDNS_ENABLED=false\n", file_get_contents(base_path('.env.example')));
    }

    public function test_turning_dns_on_creates_the_starting_records(): void
    {
        $domain = $this->domain();
        $this->withToken($this->token)->getJson($this->url($domain))->assertOk()->assertJsonPath('zone', null)->assertJsonPath('can_enable', true);

        $response = $this->postJson($this->url($domain))->assertCreated();

        $response->assertJsonPath('zone.expected_nameservers', ['ns1.dns.test', 'ns2.dns.test']);
        $records = collect($response->json('records'));
        $this->assertCount(2, $records->where('type', 'NS')->where('locked', true));
        $this->assertSame('203.0.113.5', $records->firstWhere('name', 'www')['content']);
        $this->assertSame('mail.dns.test', $records->firstWhere('type', 'MX')['content']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'dns.zone_enabled', 'client_id' => $this->client->id]);

        $this->postJson($this->url($domain))->assertUnprocessable();
    }

    public function test_records_can_be_added_changed_and_deleted(): void
    {
        $domain = $this->enabled();

        $id = $this->add($domain, ['type' => 'a', 'name' => 'Shop.mysite.com.', 'content' => '203.0.113.7', 'ttl' => 300])
            ->assertCreated()->assertJsonPath('record.name', 'shop')->json('record.id');
        $this->add($domain, ['type' => 'A', 'name' => 'shop', 'content' => '203.0.113.8'])->assertCreated();

        $id = $this->putJson($this->url($domain, "dns/records/{$id}"), ['type' => 'A', 'name' => 'shop', 'content' => '203.0.113.9', 'ttl' => 600])
            ->assertOk()->json('record.id');
        $shop = collect($this->server()->zones['mysite.com'])->where('name', 'shop');
        $this->assertEqualsCanonicalizing(['203.0.113.8', '203.0.113.9'], $shop->pluck('content')->all());

        $this->deleteJson($this->url($domain, "dns/records/{$id}"))->assertOk();
        $this->assertSame(['203.0.113.8'], collect($this->server()->zones['mysite.com'])->where('name', 'shop')->pluck('content')->values()->all());

        $log = AuditLog::query()->where('action', 'dns.record_updated')->sole();
        $this->assertSame('203.0.113.7', $log->before_state['content']);
        $this->assertSame('203.0.113.9', $log->after_state['content']);
    }

    public function test_a_record_can_change_type_and_name(): void
    {
        $domain = $this->enabled();
        $www = collect($this->withToken($this->token)->getJson($this->url($domain))->json('records'))->firstWhere('name', 'www');

        $id = $this->putJson($this->url($domain, "dns/records/{$www['id']}"), ['type' => 'CNAME', 'name' => 'www', 'content' => 'other.example.net'])->assertOk()->json('record.id');
        $this->putJson($this->url($domain, "dns/records/{$id}"), ['type' => 'CNAME', 'name' => 'blog', 'content' => 'other.example.net'])->assertOk();

        $records = collect($this->server()->zones['mysite.com']);
        $this->assertCount(0, $records->where('name', 'www'));
        $this->assertSame('CNAME', $records->firstWhere('name', 'blog')->type);
    }

    public static function badRecords(): array
    {
        return [
            'bad ip' => [['type' => 'A', 'name' => 'x', 'content' => '999.1.1.1'], 'content'],
            'ipv4 in AAAA' => [['type' => 'AAAA', 'name' => 'x', 'content' => '203.0.113.1'], 'content'],
            'bad name' => [['type' => 'A', 'name' => 'bad name', 'content' => '203.0.113.1'], 'name'],
            'cname on the domain itself' => [['type' => 'CNAME', 'name' => '@', 'content' => 'a.example.net'], 'name'],
            'cname beside a record' => [['type' => 'CNAME', 'name' => 'www', 'content' => 'a.example.net'], 'name'],
            'apex nameserver' => [['type' => 'NS', 'name' => '@', 'content' => 'ns.example.net'], 'name'],
            'mx without priority' => [['type' => 'MX', 'name' => '@', 'content' => 'mx.example.net'], 'priority'],
            'soa' => [['type' => 'SOA', 'name' => '@', 'content' => 'x'], 'type'],
            'ttl too low' => [['type' => 'A', 'name' => 'x', 'content' => '203.0.113.1', 'ttl' => 5], 'ttl'],
            'duplicate' => [['type' => 'A', 'name' => 'www', 'content' => '203.0.113.5'], 'content'],
            'line break in txt' => [['type' => 'TXT', 'name' => 'x', 'content' => "a\nb"], 'content'],
        ];
    }

    #[DataProvider('badRecords')]
    public function test_bad_records_are_refused_with_the_right_field(array $record, string $field): void
    {
        $domain = $this->enabled();
        $before = $this->server()->zones['mysite.com'];

        $this->add($domain, $record)->assertUnprocessable()->assertJsonValidationErrors($field);

        $this->assertEquals($before, $this->server()->zones['mysite.com']);
    }

    public function test_the_record_limit_is_enforced(): void
    {
        $domain = $this->enabled();
        config(['dns.max_records_per_zone' => 7]);

        $this->add($domain, ['type' => 'A', 'name' => 'one', 'content' => '203.0.113.1'])->assertUnprocessable();
    }

    public function test_the_domains_own_nameserver_records_are_locked(): void
    {
        $domain = $this->enabled();
        $ns = collect($this->withToken($this->token)->getJson($this->url($domain))->json('records'))->firstWhere('type', 'NS');

        $this->deleteJson($this->url($domain, "dns/records/{$ns['id']}"))->assertUnprocessable();
        $this->assertCount(2, collect($this->server()->zones['mysite.com'])->where('type', 'NS'));
    }

    public function test_another_clients_domain_is_never_reachable(): void
    {
        $domain = $this->enabled();
        $recordId = collect($this->withToken($this->token)->getJson($this->url($domain))->json('records'))->firstWhere('name', 'www')['id'];
        $before = $this->server()->zones['mysite.com'];

        $this->app['auth']->forgetGuards();
        ['token' => $other] = $this->registerVerifiedDomainClient('intruder@example.test');
        $this->app['auth']->forgetGuards();
        $this->withToken($other);

        $this->getJson($this->url($domain))->assertNotFound();
        $this->postJson($this->url($domain, 'dns/records'), ['type' => 'A', 'name' => 'x', 'content' => '203.0.113.1'])->assertNotFound();
        $this->putJson($this->url($domain, "dns/records/{$recordId}"), ['type' => 'A', 'name' => 'www', 'content' => '203.0.113.1'])->assertNotFound();
        $this->deleteJson($this->url($domain, "dns/records/{$recordId}"))->assertNotFound();
        $this->postJson($this->url($domain, 'dns/check-delegation'))->assertNotFound();
        $this->getJson($this->url($domain, 'nameservers'))->assertNotFound();
        $this->putJson($this->url($domain, 'nameservers'), ['mode' => 'custom', 'hosts' => ['a.x.com', 'b.x.com']])->assertNotFound();

        $this->assertEquals($before, $this->server()->zones['mysite.com']);
    }

    public function test_a_zone_inside_another_clients_zone_is_refused(): void
    {
        $this->enabled('victim.com');
        ['client' => $other] = $this->registerVerifiedDomainClient('sub@example.test');
        DnsZone::query()->update(['client_id' => $other->id]);

        $child = $this->domain('shop.victim.com', ['provider' => 'external', 'source' => 'external']);

        $this->withToken($this->token)->postJson($this->url($child))->assertUnprocessable()->assertJsonValidationErrors('domain');
    }

    public function test_an_outside_domain_already_pointing_at_us_needs_support(): void
    {
        $domain = $this->domain('claimed.com', ['provider' => 'external', 'source' => 'external']);
        app(NameserverLookup::class)->answers['claimed.com'] = ['ns1.dns.test', 'ns2.dns.test'];

        $this->withToken($this->token)->postJson($this->url($domain))->assertUnprocessable();
        $this->assertDatabaseCount('dns_zones', 0);
    }

    public function test_the_delegation_check_reports_where_the_domain_points(): void
    {
        $domain = $this->enabled();
        $lookup = app(NameserverLookup::class);

        foreach ([[['ns1.dns.test', 'ns2.dns.test'], 'delegated'], [['amit.ns.cloudflare.com'], 'elsewhere'], [[], 'pending']] as [$answer, $status]) {
            $lookup->answers['mysite.com'] = $answer;
            $this->withToken($this->token)->postJson($this->url($domain, 'dns/check-delegation'))->assertOk()->assertJsonPath('delegation_status', $status);
        }
    }

    public function test_a_dns_server_problem_is_shown_and_nothing_is_saved(): void
    {
        $domain = $this->domain();
        $this->server()->failWith = 'Could not reach the DNS server.';

        $this->withToken($this->token)->postJson($this->url($domain))->assertStatus(502)->assertJsonPath('message', 'Could not reach the DNS server.');
        $this->assertDatabaseCount('dns_zones', 0);
    }

    public function test_cloudflare_registrar_domains_use_cloudflare_dns_without_naming_it(): void
    {
        $domain = $this->domain('cfsite.com', ['provider' => 'cloudflare', 'source' => 'cloudflare_imported']);
        $this->withToken($this->token)->getJson($this->url($domain))->assertOk()->assertJsonPath('can_enable', false);

        config(['dns.cloudflare.enabled' => true]);
        $response = $this->postJson($this->url($domain))->assertCreated();

        $this->assertDatabaseHas('dns_zones', ['zone_name' => 'cfsite.com', 'provider' => 'cloudflare']);
        $this->assertStringNotContainsStringIgnoringCase('cloudflare', json_encode($response->json('zone')));
        $this->putJson($this->url($domain, 'nameservers'), ['mode' => 'custom', 'hosts' => ['a.x.com', 'b.x.com']])->assertUnprocessable();
    }

    public function test_nameservers_can_be_changed_for_domains_bought_from_us(): void
    {
        $domain = $this->domain();

        // Not before the records are ready.
        $this->withToken($this->token)->putJson($this->url($domain, 'nameservers'), ['mode' => 'naitalk'])->assertUnprocessable();
        $this->postJson($this->url($domain))->assertCreated();
        $this->putJson($this->url($domain, 'nameservers'), ['mode' => 'naitalk'])->assertOk()->assertJsonPath('current.mode', 'naitalk');

        $this->putJson($this->url($domain, 'nameservers'), ['mode' => 'cloudflare', 'hosts' => ['amit.ns.cloudflare.com', 'sara.ns.cloudflare.com']])
            ->assertOk()->assertJsonPath('current.mode', 'cloudflare');
        $this->getJson($this->url($domain, 'nameservers'))->assertOk()->assertJsonPath('can_change', true)->assertJsonPath('current.mode', 'cloudflare');
        $this->assertDatabaseHas('audit_logs', ['action' => 'domain.nameservers_changed', 'client_id' => $this->client->id]);
    }

    public function test_production_never_pretends_a_simulated_change_worked(): void
    {
        $domain = $this->domain();
        config(['services.spaceship.sandbox_mode' => true]);
        $this->app['env'] = 'production';

        $availability = app(DomainNameserverService::class)->availability($domain);
        $this->app['env'] = 'testing';

        $this->assertFalse($availability['can_change']);
    }

    public function test_bad_nameservers_are_refused(): void
    {
        $domain = $this->domain();
        $this->withToken($this->token);

        $this->putJson($this->url($domain, 'nameservers'), ['mode' => 'custom', 'hosts' => ['ns1.only.com']])->assertUnprocessable();
        $this->putJson($this->url($domain, 'nameservers'), ['mode' => 'custom', 'hosts' => ['ns1.ok.com', 'not a host']])->assertUnprocessable();
        $this->putJson($this->url($domain, 'nameservers'), ['mode' => 'cloudflare', 'hosts' => ['ns1.ok.com', 'ns2.ok.com']])->assertUnprocessable();
        $this->assertDatabaseMissing('domain_sync_logs', ['action' => 'nameservers_update']);
    }

    public function test_staff_can_see_zones_and_clients_cannot_use_the_staff_routes(): void
    {
        $this->enabled();
        $zone = DnsZone::query()->sole();
        $this->withToken($this->token)->getJson('/api/v1/admin/dns/zones')->assertForbidden();

        $this->seed();
        $this->withToken($this->domainAdminToken());
        $this->getJson('/api/v1/admin/dns/zones?search=mysite')->assertOk()->assertJsonPath('data.0.zone_name', 'mysite.com');
        $this->getJson("/api/v1/admin/dns/zones/{$zone->id}")->assertOk()->assertJsonCount(7, 'records');
    }
}
