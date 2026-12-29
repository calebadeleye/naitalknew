<?php

namespace App\Services\Dns;

interface NameserverLookup
{
    /**
     * The nameservers the public DNS currently gives for a domain,
     * lowercase without trailing dots; empty if none or the lookup failed.
     *
     * @return array<int, string>
     */
    public function nameserversFor(string $domain): array;
}
