<?php

namespace App\Services\Dns;

class SystemNameserverLookup implements NameserverLookup
{
    public function nameserversFor(string $domain): array
    {
        $records = @dns_get_record(DnsNames::stripDot($domain), DNS_NS);

        if (! is_array($records)) {
            return [];
        }

        $hosts = array_map(fn (array $record) => DnsNames::stripDot((string) ($record['target'] ?? '')), $records);
        $hosts = array_values(array_unique(array_filter($hosts)));
        sort($hosts);

        return $hosts;
    }
}
