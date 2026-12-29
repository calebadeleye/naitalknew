<?php

namespace App\Services\Domains\Nameservers;

use App\Models\AuditLog;
use App\Models\Domain;
use App\Models\User;
use App\Services\Dns\DnsNames;
use App\Services\Domains\SpaceshipClient;
use Illuminate\Validation\ValidationException;

/**
 * Which nameservers a domain points at, and changing them at the registrar.
 * Only domains registered at Spaceship can be changed from here: Cloudflare
 * Registrar only allows Cloudflare nameservers, and .ng and external domains
 * are changed elsewhere.
 */
class DomainNameserverService
{
    public const MODE_NAITALK = 'naitalk';

    public const MODE_CLOUDFLARE = 'cloudflare';

    public const MODE_CUSTOM = 'custom';

    private const HOST = '/^(?=.{4,253}$)[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?(?:\.[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?)+$/';

    public function __construct(private readonly SpaceshipClient $spaceship) {}

    /** @return array{can_change: bool, reason: ?string} */
    public function availability(Domain $domain): array
    {
        if ($domain->provider === 'cloudflare') {
            return ['can_change' => false, 'reason' => 'This domain must stay on its current nameservers. To use others, ask us to transfer it first.'];
        }

        if ($domain->provider !== 'spaceship') {
            return ['can_change' => false, 'reason' => 'Change the nameservers where this domain is registered, or raise a ticket and we\'ll help.'];
        }

        if ($domain->status !== 'active') {
            return ['can_change' => false, 'reason' => 'Nameservers can be changed once the domain is active.'];
        }

        // Sandbox mode only simulates the change; never tell a real customer it worked.
        if (config('services.spaceship.sandbox_mode') && app()->environment('production')) {
            return ['can_change' => false, 'reason' => 'Nameserver changes are not available here yet. Please raise a ticket and we\'ll change them for you.'];
        }

        return ['can_change' => true, 'reason' => null];
    }

    /**
     * @return array{mode: ?string, hosts: array<int, string>}
     */
    public function current(Domain $domain): array
    {
        $stored = $domain->provider_metadata['nameservers'] ?? null;

        if ($domain->provider !== 'spaceship') {
            return $this->describe(is_array($stored) ? $stored : []);
        }

        // In sandbox mode Spaceship's answer is simulated, so show the
        // nameservers the customer last chose here instead.
        if (config('services.spaceship.sandbox_mode') && is_array($stored) && $stored !== []) {
            return $this->describe($stored);
        }

        $live = $this->spaceship->getNameservers($domain->domain_name);

        return $live['provider'] === 'basic'
            ? ['mode' => 'basic', 'hosts' => $live['hosts']]
            : $this->describe($live['hosts']);
    }

    /**
     * @param  array<int, string>  $hosts
     * @return array{mode: ?string, hosts: array<int, string>}
     */
    public function change(Domain $domain, string $mode, array $hosts, ?User $actor): array
    {
        $availability = $this->availability($domain);
        if (! $availability['can_change']) {
            throw ValidationException::withMessages(['mode' => (string) $availability['reason']]);
        }

        $target = match ($mode) {
            self::MODE_NAITALK => $this->ourNameservers(),
            self::MODE_CLOUDFLARE => $this->validateHosts($hosts, cloudflare: true),
            self::MODE_CUSTOM => $this->validateHosts($hosts),
            default => throw ValidationException::withMessages(['mode' => 'Choose NAI TALK, Cloudflare or custom nameservers.']),
        };

        $before = $domain->provider_metadata['nameservers'] ?? null;
        $result = $this->spaceship->updateNameservers($domain->domain_name, $target);

        $domain->forceFill([
            'provider_metadata' => array_merge($domain->provider_metadata ?? [], [
                'nameservers' => $result['hosts'],
                'nameservers_changed_at' => now()->toIso8601String(),
            ]),
        ])->save();

        AuditLog::query()->create([
            'client_id' => $domain->client_id,
            'hosting_service_id' => $domain->linked_hosting_service_id,
            'action' => 'domain.nameservers_changed',
            'reason' => "{$domain->domain_name} ({$mode})",
            'before_state' => ['nameservers' => $before],
            'after_state' => ['nameservers' => $result['hosts'], 'mode' => $mode],
            'source' => 'client_area',
        ]);

        return $this->describe($result['hosts']);
    }

    /** @return array<int, string> */
    public function ourNameservers(): array
    {
        $ours = array_values((array) config('dns.nameservers', []));

        if (count($ours) < 2) {
            throw ValidationException::withMessages(['mode' => 'NAI TALK nameservers are not set up yet. Please choose another option for now.']);
        }

        return $ours;
    }

    /**
     * @param  array<int, mixed>  $hosts
     * @return array<int, string>
     */
    private function validateHosts(array $hosts, bool $cloudflare = false): array
    {
        $hosts = array_values(array_unique(array_filter(array_map(
            fn ($host) => DnsNames::stripDot((string) $host),
            $hosts,
        ))));

        if (count($hosts) < 2 || count($hosts) > 12) {
            throw ValidationException::withMessages(['hosts' => 'Enter between 2 and 12 nameservers.']);
        }

        foreach ($hosts as $host) {
            if (! preg_match(self::HOST, $host)) {
                throw ValidationException::withMessages(['hosts' => "\"{$host}\" is not a valid nameserver name."]);
            }
            if ($cloudflare && ! str_ends_with($host, '.ns.cloudflare.com')) {
                throw ValidationException::withMessages(['hosts' => 'Cloudflare nameservers end in .ns.cloudflare.com. Copy the two names from your Cloudflare dashboard.']);
            }
        }

        return $hosts;
    }

    /**
     * @param  array<int, mixed>  $hosts
     * @return array{mode: ?string, hosts: array<int, string>}
     */
    private function describe(array $hosts): array
    {
        $hosts = array_values(array_filter(array_map(fn ($host) => DnsNames::stripDot((string) $host), $hosts)));

        if ($hosts === []) {
            return ['mode' => null, 'hosts' => []];
        }

        $sorted = $hosts;
        sort($sorted);
        $ours = array_map([DnsNames::class, 'stripDot'], (array) config('dns.nameservers', []));
        sort($ours);

        $mode = match (true) {
            $ours !== [] && $sorted === $ours => self::MODE_NAITALK,
            collect($hosts)->every(fn (string $h) => str_ends_with($h, '.ns.cloudflare.com')) => self::MODE_CLOUDFLARE,
            default => self::MODE_CUSTOM,
        };

        return ['mode' => $mode, 'hosts' => $hosts];
    }
}
