<?php

namespace App\Services\Dns;

use App\Models\DnsZone;

/**
 * The only way the app talks to a DNS server. Implementations: PowerDNS
 * (our own nameservers), Cloudflare (zones that must stay on Cloudflare),
 * and a fake used by every automated test.
 *
 * Record sets are addressed by name + type, the way DNS itself groups
 * them. Names are relative to the zone ("@" = apex).
 */
interface DnsProvider
{
    public function name(): string;

    /**
     * Creates (PowerDNS) or locates (Cloudflare) the zone and returns the
     * provider's id for it.
     *
     * @param  array<int, string>  $nameservers
     * @param  array<int, DnsRecord>  $records
     */
    public function createZone(string $zoneName, array $nameservers, array $records): string;

    public function deleteZone(DnsZone $zone): void;

    /**
     * Every record except SOA.
     *
     * @return array<int, DnsRecord>
     */
    public function listRecords(DnsZone $zone): array;

    /**
     * Makes the set (name, type) hold exactly $records; an empty list
     * deletes the set.
     *
     * @param  array<int, DnsRecord>  $records
     */
    public function replaceRecordSet(DnsZone $zone, string $name, string $type, int $ttl, array $records): void;
}
