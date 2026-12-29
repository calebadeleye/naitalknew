<?php

namespace App\Services\Dns;

use App\Exceptions\DnsProviderException;
use App\Models\AuditLog;
use App\Models\DnsZone;
use App\Models\Domain;
use App\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * Everything the client area and admin do with DNS zones: turn DNS on for
 * a domain, read records, and add, change or delete one record at a time.
 * Every change is written to the audit log with before and after values.
 */
class DnsZoneService
{
    public const TEMPLATE_HOSTING = 'hosting';

    public const TEMPLATE_EMPTY = 'empty';

    public function __construct(
        private readonly DnsProviderResolver $providers,
        private readonly DnsRecordValidator $validator,
        private readonly NameserverLookup $lookup,
    ) {}

    /**
     * Which provider a domain's zone must live on, or why DNS can't be
     * managed here.
     *
     * @return array{provider: ?string, reason: ?string}
     */
    public function providerFor(Domain $domain): array
    {
        if ($domain->status !== 'active') {
            return ['provider' => null, 'reason' => 'DNS can be managed once the domain is active.'];
        }

        // Cloudflare Registrar only allows Cloudflare nameservers.
        if ($domain->provider === 'cloudflare') {
            return config('dns.cloudflare.enabled')
                ? ['provider' => DnsZone::PROVIDER_CLOUDFLARE, 'reason' => null]
                : ['provider' => null, 'reason' => 'DNS for this domain is managed by NAI TALK support for now. Please raise a ticket for changes.'];
        }

        $default = (string) config('dns.default_provider', DnsZone::PROVIDER_POWERDNS);

        if ($default === DnsZone::PROVIDER_POWERDNS && count((array) config('dns.nameservers', [])) < 2) {
            return ['provider' => null, 'reason' => 'NAI TALK DNS is not set up yet. Please check back soon.'];
        }

        return ['provider' => $default, 'reason' => null];
    }

    public function enableForDomain(Domain $domain, string $template, ?User $actor, string $source = 'client_area'): DnsZone
    {
        $existing = DnsZone::query()->where('domain_id', $domain->id)->orWhere('zone_name', $domain->domain_name)->first();
        if ($existing) {
            throw ValidationException::withMessages(['domain' => 'DNS is already turned on for this domain.']);
        }

        ['provider' => $providerName, 'reason' => $reason] = $this->providerFor($domain);
        if ($providerName === null) {
            throw ValidationException::withMessages(['domain' => (string) $reason]);
        }

        $this->ensureSafeToClaim($domain, $providerName);

        $provider = $this->providers->for($providerName);
        $records = $providerName === DnsZone::PROVIDER_POWERDNS ? $this->templateRecords($template) : [];
        $providerZoneId = $provider->createZone($domain->domain_name, (array) config('dns.nameservers', []), $records);

        $zone = new DnsZone([
            'client_id' => $domain->client_id,
            'domain_id' => $domain->id,
            'hosting_service_id' => $domain->linked_hosting_service_id,
            'zone_name' => $domain->domain_name,
            'provider' => $providerName,
            'provider_zone_id' => $providerZoneId,
            'status' => 'active',
            'delegation_status' => DnsZone::DELEGATION_UNKNOWN,
            'created_by' => $actor?->id,
        ]);

        try {
            $zone->save();
        } catch (\Throwable $exception) {
            // Don't leave a zone on the DNS server that the app has no record of.
            rescue(fn () => $provider->deleteZone($zone));

            throw $exception;
        }

        $this->audit($zone, $actor, 'dns.zone_enabled', null, ['provider' => $providerName, 'template' => $template, 'records' => count($records)], $source);

        return $zone;
    }

    /**
     * Stops one customer taking over another's DNS: by adding a zone above or
     * below someone else's, or by claiming an outside domain that already
     * points at our nameservers but has no zone.
     */
    private function ensureSafeToClaim(Domain $domain, string $providerName): void
    {
        $labels = explode('.', $domain->domain_name);
        $parents = [];
        for ($i = 1; $i < count($labels) - 1; $i++) {
            $parents[] = implode('.', array_slice($labels, $i));
        }

        $conflict = DnsZone::query()
            ->where(fn ($query) => $query->whereIn('zone_name', $parents)->orWhere('zone_name', 'like', '%.'.addcslashes($domain->domain_name, '%_\\')))
            ->where(fn ($query) => $query->whereNull('client_id')->orWhere('client_id', '!=', $domain->client_id))
            ->exists();

        if ($conflict) {
            throw ValidationException::withMessages(['domain' => 'We need to confirm you own this domain first. Please raise a support ticket.']);
        }

        if ($providerName === DnsZone::PROVIDER_POWERDNS && $domain->provider !== 'spaceship') {
            $observed = $this->lookup->nameserversFor($domain->domain_name);

            if (array_intersect($observed, (array) config('dns.nameservers', [])) !== []) {
                throw ValidationException::withMessages(['domain' => 'This domain already points at our nameservers, so we need to confirm you own it. Please raise a support ticket.']);
            }
        }
    }

    /** @return array<int, DnsRecord> */
    public function records(DnsZone $zone): array
    {
        $records = $this->providers->for($zone->provider)->listRecords($zone);

        usort($records, function (DnsRecord $a, DnsRecord $b) {
            $order = array_flip(['NS', 'A', 'AAAA', 'CNAME', 'MX', 'TXT', 'SRV', 'CAA']);

            return [($a->name === '@' ? '' : $a->name), $order[$a->type] ?? 99, $a->priority ?? 0, $a->content]
                <=> [($b->name === '@' ? '' : $b->name), $order[$b->type] ?? 99, $b->priority ?? 0, $b->content];
        });

        return $records;
    }

    /** Apex NS records are managed through the Nameservers tab, never edited here. */
    public function isLocked(DnsRecord $record): bool
    {
        return $record->type === 'NS' && $record->name === '@';
    }

    /** @param array<string, mixed> $input */
    public function addRecord(DnsZone $zone, array $input, ?User $actor, string $source = 'client_area'): DnsRecord
    {
        return $this->withZoneLock($zone, function () use ($zone, $input, $actor, $source) {
            $existing = $this->records($zone);
            $record = $this->validator->validate($input, $zone->zone_name, $existing);

            $set = $this->setOf($existing, $record->name, $record->type);
            $set[] = $record;
            $this->providers->for($zone->provider)->replaceRecordSet($zone, $record->name, $record->type, $record->ttl, $set);

            $this->audit($zone, $actor, 'dns.record_added', null, $record->toArray(), $source);

            return $record;
        });
    }

    /** @param array<string, mixed> $input */
    public function updateRecord(DnsZone $zone, string $recordId, array $input, ?User $actor, string $source = 'client_area'): DnsRecord
    {
        return $this->withZoneLock($zone, function () use ($zone, $recordId, $input, $actor, $source) {
            $existing = $this->records($zone);
            $old = $this->findEditable($existing, $recordId);
            $record = $this->validator->validate($input, $zone->zone_name, $existing, $old);
            $provider = $this->providers->for($zone->provider);

            if (strtolower($old->name) === strtolower($record->name) && $old->type === $record->type) {
                $set = array_values(array_filter($this->setOf($existing, $old->name, $old->type), fn (DnsRecord $r) => ! $r->sameValueAs($old)));
                $set[] = $record;
                $provider->replaceRecordSet($zone, $record->name, $record->type, $record->ttl, $set);
            } else {
                $remaining = array_values(array_filter($this->setOf($existing, $old->name, $old->type), fn (DnsRecord $r) => ! $r->sameValueAs($old)));
                $target = $this->setOf($existing, $record->name, $record->type);
                $target[] = $record;

                if (strtolower($old->name) === strtolower($record->name) && in_array('CNAME', [$old->type, $record->type], true)) {
                    // A CNAME can't sit beside another record, so the old one
                    // goes first and is put back if the new one is refused.
                    $provider->replaceRecordSet($zone, $old->name, $old->type, $old->ttl, $remaining);
                    try {
                        $provider->replaceRecordSet($zone, $record->name, $record->type, $record->ttl, $target);
                    } catch (DnsProviderException $exception) {
                        $provider->replaceRecordSet($zone, $old->name, $old->type, $old->ttl, [...$remaining, $old]);

                        throw $exception;
                    }
                } else {
                    $provider->replaceRecordSet($zone, $record->name, $record->type, $record->ttl, $target);
                    $provider->replaceRecordSet($zone, $old->name, $old->type, $old->ttl, $remaining);
                }
            }

            $this->audit($zone, $actor, 'dns.record_updated', $old->toArray(), $record->toArray(), $source);

            return $record;
        });
    }

    public function deleteRecord(DnsZone $zone, string $recordId, ?User $actor, string $source = 'client_area'): void
    {
        $this->withZoneLock($zone, function () use ($zone, $recordId, $actor, $source) {
            $existing = $this->records($zone);
            $old = $this->findEditable($existing, $recordId);

            $remaining = array_values(array_filter($this->setOf($existing, $old->name, $old->type), fn (DnsRecord $r) => ! $r->sameValueAs($old)));
            $this->providers->for($zone->provider)->replaceRecordSet($zone, $old->name, $old->type, $old->ttl, $remaining);

            $this->audit($zone, $actor, 'dns.record_deleted', $old->toArray(), null, $source);
        });
    }

    /** @return array<int, DnsRecord> */
    public function templateRecords(string $template): array
    {
        if ($template !== self::TEMPLATE_HOSTING) {
            return [];
        }

        $ttl = (int) config('dns.default_ttl', 3600);
        $records = [];
        $ip = (string) config('dns.template.web_ip');
        $mailHost = DnsNames::stripDot((string) config('dns.template.mail_host'));

        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            $records[] = new DnsRecord('@', 'A', $ip, $ttl);
            $records[] = new DnsRecord('www', 'A', $ip, $ttl);
        }

        if ($mailHost !== '') {
            $records[] = new DnsRecord('@', 'MX', $mailHost, $ttl, 10);
            $records[] = new DnsRecord('@', 'TXT', "v=spf1 mx a:{$mailHost} ~all", $ttl);
        }

        $records[] = new DnsRecord('_dmarc', 'TXT', 'v=DMARC1; p=none', $ttl);

        return $records;
    }

    /**
     * @param  array<int, DnsRecord>  $records
     * @return array<int, DnsRecord>
     */
    private function setOf(array $records, string $name, string $type): array
    {
        return array_values(array_filter($records, fn (DnsRecord $r) => strtolower($r->name) === strtolower($name) && $r->type === $type));
    }

    /** @param array<int, DnsRecord> $records */
    private function findEditable(array $records, string $recordId): DnsRecord
    {
        foreach ($records as $record) {
            if ($record->id() === $recordId) {
                if ($this->isLocked($record)) {
                    throw ValidationException::withMessages(['record' => 'The domain\'s own nameservers are changed from the Nameservers tab.']);
                }

                return $record;
            }
        }

        throw ValidationException::withMessages(['record' => 'That record no longer exists. Refresh the page and try again.']);
    }

    /**
     * One change at a time per zone, so two quick edits can't overwrite
     * each other's record set.
     *
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    private function withZoneLock(DnsZone $zone, callable $callback): mixed
    {
        $lock = cache()->lock('dns-zone:'.$zone->id, 20);

        if (! $lock->get()) {
            throw new DnsProviderException('Another change to this domain is still being saved. Please try again in a moment.');
        }

        try {
            return $callback();
        } finally {
            $lock->release();
        }
    }

    /**
     * @param  array<string, mixed>|null  $before
     * @param  array<string, mixed>|null  $after
     */
    private function audit(DnsZone $zone, ?User $actor, string $action, ?array $before, ?array $after, string $source): void
    {
        AuditLog::query()->create([
            'staff_user_id' => $source === 'admin' ? $actor?->id : null,
            'client_id' => $zone->client_id,
            'hosting_service_id' => $zone->hosting_service_id,
            'action' => $action,
            'reason' => "{$zone->zone_name} ({$source})",
            'before_state' => $before,
            'after_state' => $after,
            'source' => $source,
        ]);
    }
}
