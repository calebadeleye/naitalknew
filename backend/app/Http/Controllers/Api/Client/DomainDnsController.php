<?php

namespace App\Http\Controllers\Api\Client;

use App\Exceptions\DnsProviderException;
use App\Exceptions\SpaceshipApiException;
use App\Http\Controllers\Controller;
use App\Models\DnsZone;
use App\Models\Domain;
use App\Services\Dns\DelegationChecker;
use App\Services\Dns\DnsRecord;
use App\Services\Dns\DnsZoneService;
use App\Services\Domains\Nameservers\DomainNameserverService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Self-service DNS for the client's own domains: turn DNS on, edit records,
 * check the delegation, and change registrar nameservers. Another client's
 * domain always answers 404.
 */
class DomainDnsController extends Controller
{
    public function __construct(
        private readonly DnsZoneService $zones,
        private readonly DelegationChecker $delegation,
        private readonly DomainNameserverService $nameservers,
    ) {}

    /** Always reachable, so the client area knows whether to show DNS at all. */
    public function status(): array
    {
        return ['enabled' => (bool) config('dns.enabled')];
    }

    public function show(Request $request, int $domain): JsonResponse
    {
        $domainModel = $this->ownedDomain($request, $domain);
        $zone = $this->zoneOf($domainModel);

        return $this->guarded(fn () => $this->payload($domainModel, $zone));
    }

    public function enable(Request $request, int $domain): JsonResponse
    {
        $validated = $request->validate([
            'template' => ['nullable', Rule::in([DnsZoneService::TEMPLATE_HOSTING, DnsZoneService::TEMPLATE_EMPTY])],
        ]);
        $domainModel = $this->ownedDomain($request, $domain);

        return $this->guarded(function () use ($domainModel, $validated, $request) {
            $zone = $this->zones->enableForDomain($domainModel, $validated['template'] ?? DnsZoneService::TEMPLATE_HOSTING, $request->user());

            return $this->payload($domainModel, $this->delegation->check($zone));
        }, 201);
    }

    public function storeRecord(Request $request, int $domain): JsonResponse
    {
        $zone = $this->requireZone($this->ownedDomain($request, $domain));
        $input = $this->recordInput($request);

        return $this->guarded(fn () => ['record' => $this->recordPayload($this->zones->addRecord($zone, $input, $request->user()))], 201);
    }

    public function updateRecord(Request $request, int $domain, string $record): JsonResponse
    {
        $zone = $this->requireZone($this->ownedDomain($request, $domain));
        $input = $this->recordInput($request);

        return $this->guarded(fn () => ['record' => $this->recordPayload($this->zones->updateRecord($zone, $record, $input, $request->user()))]);
    }

    public function destroyRecord(Request $request, int $domain, string $record): JsonResponse
    {
        $zone = $this->requireZone($this->ownedDomain($request, $domain));

        return $this->guarded(function () use ($zone, $record, $request) {
            $this->zones->deleteRecord($zone, $record, $request->user());

            return ['deleted' => true];
        });
    }

    public function checkDelegation(Request $request, int $domain): array
    {
        return $this->zonePayload($this->delegation->check($this->requireZone($this->ownedDomain($request, $domain))));
    }

    public function showNameservers(Request $request, int $domain): JsonResponse
    {
        $domainModel = $this->ownedDomain($request, $domain);

        return $this->guarded(fn () => $this->nameservers->availability($domainModel) + [
            'current' => $this->nameservers->current($domainModel),
            'naitalk_nameservers' => array_values((array) config('dns.nameservers', [])),
        ]);
    }

    public function updateNameservers(Request $request, int $domain): JsonResponse
    {
        $validated = $request->validate([
            'mode' => ['required', Rule::in([DomainNameserverService::MODE_NAITALK, DomainNameserverService::MODE_CLOUDFLARE, DomainNameserverService::MODE_CUSTOM])],
            'hosts' => ['nullable', 'array', 'max:12'],
            'hosts.*' => ['nullable', 'string', 'max:253'],
        ]);
        $domainModel = $this->ownedDomain($request, $domain);

        // Pointing a domain at our nameservers before its zone exists would
        // take the website and email offline.
        if ($validated['mode'] === DomainNameserverService::MODE_NAITALK && $this->zoneOf($domainModel)?->provider !== DnsZone::PROVIDER_POWERDNS) {
            return response()->json([
                'message' => 'Turn on NAI TALK DNS for this domain first, so its records are ready before it switches.',
                'errors' => ['mode' => ['Turn on NAI TALK DNS for this domain first, so its records are ready before it switches.']],
            ], 422);
        }

        return $this->guarded(fn () => [
            'current' => $this->nameservers->change($domainModel, $validated['mode'], $validated['hosts'] ?? [], $request->user()),
        ]);
    }

    private function ownedDomain(Request $request, int $domainId): Domain
    {
        $client = $request->user()->client;
        abort_if(! $client, 404, 'Client profile not found.');

        return Domain::query()->where('client_id', $client->id)->findOrFail($domainId);
    }

    private function zoneOf(Domain $domain): ?DnsZone
    {
        $zone = DnsZone::query()->where('domain_id', $domain->id)->first();

        // The zone follows the domain when staff reassign it to another client.
        if ($zone && $zone->client_id !== $domain->client_id) {
            $zone->update(['client_id' => $domain->client_id]);
        }

        return $zone;
    }

    private function requireZone(Domain $domain): DnsZone
    {
        $zone = $this->zoneOf($domain);
        abort_if(! $zone, 404, 'DNS is not turned on for this domain.');

        return $zone;
    }

    /** @return array<string, mixed> */
    private function recordInput(Request $request): array
    {
        return $request->validate([
            'type' => ['required', 'string', 'max:10'],
            'name' => ['nullable', 'string', 'max:253'],
            'content' => ['required', 'string', 'max:4100'],
            'ttl' => ['nullable', 'integer'],
            'priority' => ['nullable', 'integer'],
        ]);
    }

    /** @return array<string, mixed> */
    private function payload(Domain $domain, ?DnsZone $zone): array
    {
        $availability = $zone ? ['provider' => $zone->provider, 'reason' => null] : $this->zones->providerFor($domain);

        return [
            'domain' => ['id' => $domain->id, 'domain_name' => $domain->domain_name],
            'zone' => $zone ? $this->zonePayload($zone) : null,
            'can_enable' => $zone === null && $availability['provider'] !== null,
            'enable_blocked_reason' => $zone ? null : $availability['reason'],
            'records' => $zone ? array_map(fn (DnsRecord $record) => $this->recordPayload($record), $this->zones->records($zone)) : [],
        ];
    }

    /** @return array<string, mixed> */
    private function zonePayload(DnsZone $zone): array
    {
        return [
            // Never names Cloudflare to the client, like the rest of the domains area.
            'managed_by' => $zone->provider === DnsZone::PROVIDER_POWERDNS ? 'naitalk_nameservers' : 'managed',
            'delegation_status' => $zone->delegation_status,
            'delegation_checked_at' => $zone->delegation_checked_at?->toIso8601String(),
            'observed_nameservers' => $zone->observed_nameservers ?? [],
            'expected_nameservers' => $zone->provider === DnsZone::PROVIDER_POWERDNS ? $this->delegation->expectedNameservers() : [],
        ];
    }

    /** @return array<string, mixed> */
    private function recordPayload(DnsRecord $record): array
    {
        return $record->toArray() + ['locked' => $this->zones->isLocked($record)];
    }

    /** @param callable(): array<string, mixed> $callback */
    private function guarded(callable $callback, int $status = 200): JsonResponse
    {
        try {
            return response()->json($callback(), $status);
        } catch (DnsProviderException $exception) {
            return response()->json(['message' => $exception->getMessage()], 502);
        } catch (SpaceshipApiException) {
            return response()->json(['message' => 'The registrar could not complete this right now. Please try again in a few minutes.'], 502);
        }
    }
}
