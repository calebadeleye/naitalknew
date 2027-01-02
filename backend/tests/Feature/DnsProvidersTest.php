<?php

namespace Tests\Feature;

use App\Exceptions\DnsProviderException;
use App\Exceptions\SpaceshipApiException;
use App\Models\DnsZone;
use App\Services\Dns\CloudflareDnsProvider;
use App\Services\Dns\DnsRecord;
use App\Services\Dns\PowerDnsProvider;
use App\Services\Domains\SpaceshipClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** The exact requests sent to PowerDNS, Cloudflare and Spaceship. */
class DnsProvidersTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        config([
            'dns.powerdns.api_url' => 'https://pdns.test:8081',
            'dns.powerdns.api_key' => 'secret-key',
            'dns.cloudflare.enabled' => true,
            'dns.cloudflare.api_token' => 'cf-token',
            'dns.cloudflare.base_url' => 'https://cf.test/v4',
        ]);
    }

    private function zone(string $provider): DnsZone
    {
        return new DnsZone(['zone_name' => 'example.com', 'provider' => $provider, 'provider_zone_id' => $provider === 'powerdns' ? 'example.com.' : 'z1']);
    }

    public function test_powerdns_creates_a_zone_with_full_names_and_quoted_text(): void
    {
        Http::fake(['pdns.test*' => Http::response(['id' => 'example.com.'], 201)]);

        $id = (new PowerDnsProvider)->createZone('example.com', ['ns1.dns.test', 'ns2.dns.test'], [
            new DnsRecord('@', 'MX', 'mail.example.net', 3600, 10),
            new DnsRecord('www', 'A', '203.0.113.5', 3600),
            new DnsRecord('@', 'TXT', 'say "hi"', 3600),
        ]);

        $this->assertSame('example.com.', $id);
        Http::assertSent(function ($request) {
            $sets = collect($request['rrsets'])->keyBy('type');

            return $request->url() === 'https://pdns.test:8081/api/v1/servers/localhost/zones'
                && $request->hasHeader('X-API-Key', 'secret-key')
                && $request['name'] === 'example.com.'
                && $request['nameservers'] === ['ns1.dns.test.', 'ns2.dns.test.']
                && $sets['MX']['records'][0]['content'] === '10 mail.example.net.'
                && $sets['A']['name'] === 'www.example.com.'
                && $sets['TXT']['records'][0]['content'] === '"say \\"hi\\""';
        });
    }

    public function test_powerdns_records_survive_a_round_trip(): void
    {
        $provider = new PowerDnsProvider;

        foreach ([
            new DnsRecord('@', 'TXT', 'v=DKIM1; p='.str_repeat('Ab1/', 120), 300),
            new DnsRecord('@', 'TXT', 'back\\slash and "quotes"', 300),
            new DnsRecord('@', 'MX', 'mail.example.net', 300, 5),
            new DnsRecord('_sip._tcp', 'SRV', '5 5060 sip.example.net', 300, 10),
            new DnsRecord('www', 'CNAME', 'example.net', 300),
            new DnsRecord('@', 'CAA', '0 issue "letsencrypt.org"', 300),
        ] as $record) {
            $this->assertEquals($record, $provider->fromContent($record->name, $record->type, $provider->toContent($record), 300));
        }
    }

    public function test_powerdns_reads_records_without_the_soa_and_deletes_empty_sets(): void
    {
        Http::fake(['pdns.test*' => Http::response(['rrsets' => [
            ['name' => 'example.com.', 'type' => 'SOA', 'ttl' => 3600, 'records' => [['content' => 'x', 'disabled' => false]]],
            ['name' => 'example.com.', 'type' => 'A', 'ttl' => 60, 'records' => [['content' => '203.0.113.5', 'disabled' => false]]],
        ]])]);

        $records = (new PowerDnsProvider)->listRecords($this->zone('powerdns'));
        $this->assertCount(1, $records);
        $this->assertSame('@', $records[0]->name);

        (new PowerDnsProvider)->replaceRecordSet($this->zone('powerdns'), '@', 'A', 60, []);
        Http::assertSent(fn ($request) => $request->method() === 'PATCH' && $request['rrsets'][0] === ['name' => 'example.com.', 'type' => 'A', 'changetype' => 'DELETE']);
    }

    public function test_powerdns_failures_never_reveal_the_api_key(): void
    {
        Http::fake(['pdns.test*' => Http::response(['error' => 'Conflict'], 409)]);

        try {
            (new PowerDnsProvider)->createZone('example.com', [], []);
            $this->fail('Expected an exception.');
        } catch (DnsProviderException $exception) {
            $this->assertStringContainsString('Conflict', $exception->getMessage());
            $this->assertStringNotContainsString('secret-key', $exception->getMessage());
        }
    }

    public function test_unconfigured_providers_make_no_request(): void
    {
        config(['dns.powerdns.api_url' => null, 'dns.cloudflare.enabled' => false]);
        Http::fake();

        foreach ([new PowerDnsProvider, new CloudflareDnsProvider] as $provider) {
            try {
                $provider->listRecords($this->zone($provider->name()));
                $this->fail('Expected an exception.');
            } catch (DnsProviderException) {
            }
        }

        Http::assertNothingSent();
    }

    public function test_cloudflare_edits_in_place_and_keeps_the_proxy_on(): void
    {
        Http::fake(fn ($request) => $request->method() === 'GET'
            ? Http::response(['success' => true, 'result' => [['id' => 'r1', 'type' => 'A', 'name' => 'www.example.com', 'content' => '203.0.113.5', 'ttl' => 1, 'proxied' => true]], 'result_info' => ['total_pages' => 1]])
            : Http::response(['success' => true, 'result' => ['id' => 'r1']]));

        (new CloudflareDnsProvider)->replaceRecordSet($this->zone('cloudflare'), 'www', 'A', 300, [new DnsRecord('www', 'A', '203.0.113.9', 300, null, true)]);

        Http::assertSent(fn ($request) => $request->method() === 'PATCH'
            && $request->url() === 'https://cf.test/v4/zones/z1/dns_records/r1'
            && $request['content'] === '203.0.113.9' && $request['proxied'] === true && $request['ttl'] === 1);
        Http::assertNotSent(fn ($request) => in_array($request->method(), ['POST', 'DELETE'], true));
    }

    public function test_cloudflare_only_touches_the_record_being_deleted(): void
    {
        Http::fake(fn ($request) => $request->method() === 'GET'
            ? Http::response(['success' => true, 'result' => [
                ['id' => 'keep', 'type' => 'MX', 'name' => 'example.com', 'content' => 'a.example.net', 'priority' => 10, 'ttl' => 300],
                ['id' => 'drop', 'type' => 'MX', 'name' => 'example.com', 'content' => 'b.example.net', 'priority' => 20, 'ttl' => 300],
            ]])
            : Http::response(['success' => true, 'result' => ['id' => 'drop']]));

        (new CloudflareDnsProvider)->replaceRecordSet($this->zone('cloudflare'), '@', 'MX', 300, [new DnsRecord('@', 'MX', 'a.example.net', 300, 10)]);

        $writes = collect(Http::recorded())->map(fn ($pair) => $pair[0])->reject(fn ($request) => $request->method() === 'GET')->values();
        $this->assertCount(1, $writes);
        $this->assertSame('DELETE', $writes[0]->method());
        $this->assertStringEndsWith('/drop', $writes[0]->url());
    }

    public function test_cloudflare_never_creates_or_deletes_a_zone(): void
    {
        Http::fake(['cf.test*' => Http::response(['success' => true, 'result' => []])]);
        (new CloudflareDnsProvider)->deleteZone($this->zone('cloudflare'));
        Http::assertNothingSent();

        $this->expectException(DnsProviderException::class);
        (new CloudflareDnsProvider)->createZone('missing.com', [], []);
    }

    public function test_spaceship_nameserver_change_is_simulated_in_sandbox_mode(): void
    {
        config(['services.spaceship.sandbox_mode' => true]);
        Http::fake();

        app(SpaceshipClient::class)->updateNameservers('example.com', ['ns1.dns.test', 'ns2.dns.test']);

        Http::assertNothingSent();
        $this->assertDatabaseHas('domain_sync_logs', ['action' => 'nameservers_update', 'status' => 'dry_run']);
    }

    public function test_spaceship_nameserver_change_sends_the_documented_request(): void
    {
        config(['services.spaceship.sandbox_mode' => false, 'services.spaceship.api_key' => 'k', 'services.spaceship.api_secret' => 's', 'services.spaceship.base_url' => 'https://ship.test/api/v1']);
        Http::fake(['ship.test*' => Http::response(['provider' => 'custom', 'hosts' => ['ns1.dns.test', 'ns2.dns.test']])]);

        app(SpaceshipClient::class)->updateNameservers('example.com', ['NS1.dns.test.', 'ns2.dns.test']);

        Http::assertSent(fn ($request) => $request->method() === 'PUT'
            && $request->url() === 'https://ship.test/api/v1/domains/example.com/nameservers'
            && $request->data() === ['provider' => 'custom', 'hosts' => ['ns1.dns.test', 'ns2.dns.test']]);
    }

    public function test_spaceship_nameserver_failure_is_reported(): void
    {
        config(['services.spaceship.sandbox_mode' => false, 'services.spaceship.base_url' => 'https://ship.test/api/v1']);
        Http::fake(['ship.test*' => Http::response(['message' => 'nope'], 422)]);

        $this->expectException(SpaceshipApiException::class);
        app(SpaceshipClient::class)->updateNameservers('example.com', ['ns1.dns.test', 'ns2.dns.test']);
    }
}
