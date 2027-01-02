<?php

namespace App\Services\Dns;

use InvalidArgumentException;

class DnsProviderResolver
{
    /** @var array<string, DnsProvider> */
    private array $overrides = [];

    public function for(string $provider): DnsProvider
    {
        if (isset($this->overrides[$provider])) {
            return $this->overrides[$provider];
        }

        return match ($provider) {
            'powerdns' => app(PowerDnsProvider::class),
            'cloudflare' => app(CloudflareDnsProvider::class),
            default => throw new InvalidArgumentException("Unknown DNS provider [{$provider}]."),
        };
    }

    /** Used in the testing environment to swap every provider for a fake. */
    public function override(string $provider, DnsProvider $implementation): void
    {
        $this->overrides[$provider] = $implementation;
    }
}
