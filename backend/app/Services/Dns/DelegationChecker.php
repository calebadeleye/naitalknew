<?php

namespace App\Services\Dns;

use App\Models\DnsZone;

/**
 * Checks whether the public DNS actually sends a domain to the nameservers
 * that hold its zone. Until it does, edits here are saved but not live.
 */
class DelegationChecker
{
    public function __construct(private readonly NameserverLookup $lookup) {}

    public function check(DnsZone $zone): DnsZone
    {
        $observed = $this->lookup->nameserversFor($zone->zone_name);

        $zone->forceFill([
            'observed_nameservers' => $observed,
            'delegation_status' => $this->statusFor($zone, $observed),
            'delegation_checked_at' => now(),
        ])->save();

        return $zone;
    }

    /**
     * @param  array<int, string>  $observed
     */
    public function statusFor(DnsZone $zone, array $observed): string
    {
        if ($observed === []) {
            return DnsZone::DELEGATION_PENDING;
        }

        if ($zone->provider === DnsZone::PROVIDER_CLOUDFLARE) {
            $allCloudflare = collect($observed)->every(fn (string $ns) => str_ends_with($ns, '.ns.cloudflare.com'));

            return $allCloudflare ? DnsZone::DELEGATION_DELEGATED : DnsZone::DELEGATION_ELSEWHERE;
        }

        $expected = $this->expectedNameservers();
        if ($expected === []) {
            return DnsZone::DELEGATION_UNKNOWN;
        }

        $observedSorted = $observed;
        sort($observedSorted);

        return $observedSorted === $expected ? DnsZone::DELEGATION_DELEGATED : DnsZone::DELEGATION_ELSEWHERE;
    }

    /** @return array<int, string> */
    public function expectedNameservers(): array
    {
        $expected = array_map([DnsNames::class, 'stripDot'], (array) config('dns.nameservers', []));
        sort($expected);

        return $expected;
    }
}
