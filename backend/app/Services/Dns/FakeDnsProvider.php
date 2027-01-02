<?php

namespace App\Services\Dns;

use App\Exceptions\DnsProviderException;
use App\Models\DnsZone;

/**
 * In-memory DNS server for automated tests. Bound in the testing
 * environment so no test can ever reach a real DNS server.
 */
class FakeDnsProvider implements DnsProvider
{
    /** @var array<string, array<int, DnsRecord>> zone name => records */
    public array $zones = [];

    public ?string $failWith = null;

    public function __construct(private readonly string $providerName = DnsZone::PROVIDER_POWERDNS) {}

    public function name(): string
    {
        return $this->providerName;
    }

    public function createZone(string $zoneName, array $nameservers, array $records): string
    {
        $this->maybeFail();

        $apexNs = array_map(fn (string $ns) => new DnsRecord('@', 'NS', DnsNames::stripDot($ns), 3600), $nameservers);
        $this->zones[$zoneName] = array_merge($apexNs, $records);

        return $zoneName.'.';
    }

    public function deleteZone(DnsZone $zone): void
    {
        $this->maybeFail();
        unset($this->zones[$zone->zone_name]);
    }

    public function listRecords(DnsZone $zone): array
    {
        $this->maybeFail();

        if (! array_key_exists($zone->zone_name, $this->zones)) {
            throw new DnsProviderException('The DNS server could not read the zone: Not Found');
        }

        return array_values($this->zones[$zone->zone_name]);
    }

    public function replaceRecordSet(DnsZone $zone, string $name, string $type, int $ttl, array $records): void
    {
        $this->maybeFail();

        $kept = array_filter(
            $this->zones[$zone->zone_name] ?? [],
            fn (DnsRecord $record) => ! (strtolower($record->name) === strtolower($name) && $record->type === $type),
        );

        $this->zones[$zone->zone_name] = array_values(array_merge($kept, array_map(fn (DnsRecord $r) => $r->withTtl($ttl), $records)));
    }

    private function maybeFail(): void
    {
        if ($this->failWith !== null) {
            throw new DnsProviderException($this->failWith);
        }
    }
}
