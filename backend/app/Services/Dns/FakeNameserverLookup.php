<?php

namespace App\Services\Dns;

class FakeNameserverLookup implements NameserverLookup
{
    /** @var array<string, array<int, string>> */
    public array $answers = [];

    public function nameserversFor(string $domain): array
    {
        return $this->answers[DnsNames::stripDot($domain)] ?? [];
    }
}
