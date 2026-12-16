<?php

namespace App\Services\Domains;

use App\Exceptions\SpaceshipApiException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Availability for Nigerian domains (.ng, .com.ng, .org.ng ...), which
 * Spaceship can't sell ("tldNotSupported").
 *
 * NiRA's RDAP service (rdap.nic.net.ng) is the registry's own answer, but it
 * is unreliable: on 2026-11-30 it stopped answering for unregistered names,
 * and by 2026-12-16 it returned 502 or timed out for every name. So DNS
 * comes first, because it is fast and dependable:
 *
 *  1. The name has nameservers → it is registered → taken.
 *  2. No nameservers → ask RDAP (short timeout) to confirm:
 *     200 → registered (just not delegated) → taken; 404 → available.
 *  3. RDAP gives no usable answer → trust DNS → available. Registration is
 *     manual: an admin checks again at the registrar before registering, so
 *     a rare registered-but-undelegated name is caught there.
 *  4. DNS itself isn't working (the .ng zone doesn't resolve) → we don't
 *     know, so search reports itself unavailable rather than guess.
 *
 * Suggestions use DNS only (quick=true) so a slow registry never stalls a
 * search for a taken .com.
 */
class NiraRdapClient
{
    private const RDAP_URL = 'https://rdap.nic.net.ng/domain/';

    private const RDAP_TIMEOUT_SECONDS = 3;

    public static function handles(string $domain): bool
    {
        return Str::endsWith(Str::lower($domain), '.ng');
    }

    /**
     * @return array{domain: string, available: bool, premium: bool, tld_supported: bool}
     */
    public function checkAvailability(string $domain, bool $quick = false): array
    {
        $domain = Str::lower($domain);

        // Tests never reach the real registry unless a test opts in (and
        // fakes DNS/HTTP): names containing "taken" are taken.
        if (app()->environment('testing') && ! config('services.nira.live_in_tests', false)) {
            return $this->result($domain, ! Str::contains($domain, 'taken'));
        }

        $nameservers = $this->nameservers($domain);

        if ($nameservers === null) {
            throw new SpaceshipApiException("DNS lookup failed for {$domain}; .ng availability unknown");
        }

        if ($nameservers !== []) {
            return $this->result($domain, false);
        }

        if ($quick) {
            return $this->result($domain, true);
        }

        return $this->result($domain, $this->rdapSaysAvailable($domain) ?? true);
    }

    /**
     * Nameservers of the name; [] when it has none; null when DNS can't be
     * trusted right now (the zone it sits in doesn't resolve either).
     *
     * @return array<int, string>|null
     */
    protected function nameservers(string $domain): ?array
    {
        $records = @dns_get_record($domain, DNS_NS);

        if (is_array($records) && $records !== []) {
            return array_column($records, 'target');
        }

        // No answer for the name: only meaningful if the "ng" zone itself
        // answers, which proves DNS is working. (com.ng, org.ng ... are not
        // separate zones: they live inside "ng" and have no SOA of their own.)
        $zoneSoa = @dns_get_record(Str::afterLast($domain, '.'), DNS_SOA);

        return is_array($zoneSoa) && $zoneSoa !== [] ? [] : null;
    }

    /** true = free, false = registered, null = no usable answer. */
    protected function rdapSaysAvailable(string $domain): ?bool
    {
        try {
            $response = Http::timeout(self::RDAP_TIMEOUT_SECONDS)
                ->connectTimeout(self::RDAP_TIMEOUT_SECONDS)
                ->acceptJson()
                ->get(self::RDAP_URL.rawurlencode($domain));
        } catch (\Throwable) {
            return null;
        }

        return match (true) {
            $response->status() === 404 => true,
            $response->successful() => false,
            default => null,
        };
    }

    private function result(string $domain, bool $available): array
    {
        return ['domain' => $domain, 'available' => $available, 'premium' => false, 'tld_supported' => true];
    }
}
