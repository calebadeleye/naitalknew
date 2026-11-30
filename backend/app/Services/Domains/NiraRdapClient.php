<?php

namespace App\Services\Domains;

use App\Exceptions\SpaceshipApiException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Availability for Nigerian domains (.ng, .com.ng, .org.ng ...), which
 * Spaceship can't sell ("tldNotSupported"). Asks the registry itself, NiRA,
 * through its public RDAP service (listed by IANA for "ng"):
 *
 *  - 404 → nobody has registered the name → available
 *  - 200 → registered → taken
 *  - anything else, or no answer → we don't know, so we say search is
 *    unavailable rather than guess (same rule as for Spaceship)
 *
 * Registration of these names is manual: after payment an admin registers
 * the name with a NiRA-accredited registrar and marks the order registered.
 */
class NiraRdapClient
{
    private const BASE_URL = 'https://rdap.nic.net.ng/domain/';

    public static function handles(string $domain): bool
    {
        return Str::endsWith(Str::lower($domain), '.ng');
    }

    /**
     * @return array{domain: string, available: bool, premium: bool, tld_supported: bool}
     */
    public function checkAvailability(string $domain): array
    {
        // Tests never reach the real registry unless a test opts in (and
        // fakes the HTTP call): names containing "taken" are taken.
        if (app()->environment('testing') && ! config('services.nira.live_in_tests', false)) {
            return ['domain' => $domain, 'available' => ! Str::contains($domain, 'taken'), 'premium' => false, 'tld_supported' => true];
        }

        try {
            $response = Http::timeout(6)
                ->acceptJson()
                ->get(self::BASE_URL.rawurlencode($domain));
        } catch (\Throwable $exception) {
            throw new SpaceshipApiException("NiRA RDAP lookup failed for {$domain}: {$exception->getMessage()}", 0, $exception);
        }

        if ($response->status() === 404) {
            return ['domain' => $domain, 'available' => true, 'premium' => false, 'tld_supported' => true];
        }

        if ($response->successful()) {
            return ['domain' => $domain, 'available' => false, 'premium' => false, 'tld_supported' => true];
        }

        throw new SpaceshipApiException("NiRA RDAP lookup for {$domain} answered HTTP {$response->status()}");
    }
}
