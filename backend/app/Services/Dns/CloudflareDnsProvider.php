<?php

namespace App\Services\Dns;

use App\Exceptions\CloudflareApiException;
use App\Exceptions\DnsProviderException;
use App\Models\DnsZone;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Edits zones that stay on Cloudflare DNS (Cloudflare Registrar domains can
 * only use Cloudflare nameservers). It never creates or deletes Cloudflare
 * zones: createZone() only links an existing zone, deleteZone() only unlinks.
 */
class CloudflareDnsProvider implements DnsProvider
{
    public function name(): string
    {
        return DnsZone::PROVIDER_CLOUDFLARE;
    }

    public function createZone(string $zoneName, array $nameservers, array $records): string
    {
        $query = ['name' => DnsNames::stripDot($zoneName)];
        if (filled(config('dns.cloudflare.account_id'))) {
            $query['account.id'] = (string) config('dns.cloudflare.account_id');
        }

        $zones = $this->call('get', '/zones', $query, 'find the zone');
        $id = $zones[0]['id'] ?? null;

        if (! $id) {
            throw new DnsProviderException('This domain is not set up on our DNS yet. Please contact support.');
        }

        return (string) $id;
    }

    public function deleteZone(DnsZone $zone): void
    {
        // Deliberately nothing: unlinking a zone here must never delete it on Cloudflare.
    }

    public function listRecords(DnsZone $zone): array
    {
        return array_map(fn (array $raw) => $this->toRecord($raw, $zone), $this->rawRecords($zone));
    }

    public function replaceRecordSet(DnsZone $zone, string $name, string $type, int $ttl, array $records): void
    {
        $fqdn = rtrim(DnsNames::fqdn($name, $zone->zone_name), '.');
        $existing = array_values(array_filter(
            $this->rawRecords($zone, ['name' => $fqdn, 'type' => $type]),
            fn (array $raw) => strtolower((string) $raw['name']) === $fqdn && strtoupper((string) $raw['type']) === $type,
        ));

        $wanted = array_values($records);
        $stale = [];

        foreach ($existing as $raw) {
            $current = $this->toRecord($raw, $zone);
            $match = collect($wanted)->search(fn (DnsRecord $record) => $record->sameValueAs($current));

            if ($match === false) {
                $stale[] = $raw;

                continue;
            }

            // Proxied records always use Cloudflare's automatic TTL.
            if ($current->ttl !== $ttl && ! $current->proxied) {
                $this->call('patch', $this->recordPath($zone, $raw), ['ttl' => $ttl], 'update the record');
            }
            unset($wanted[$match]);
        }

        // Overwrite in place where possible, so a failed call never leaves
        // the name with no record at all.
        foreach ($wanted as $record) {
            $payload = $this->payload($record, $fqdn, $ttl);
            $raw = array_shift($stale);

            $raw
                ? $this->call('patch', $this->recordPath($zone, $raw), $payload, 'update the record')
                : $this->call('post', "/zones/{$zone->provider_zone_id}/dns_records", $payload, 'add the record');
        }

        foreach ($stale as $raw) {
            $this->call('delete', $this->recordPath($zone, $raw), [], 'delete the record');
        }
    }

    /** @param array<string, mixed> $raw */
    private function recordPath(DnsZone $zone, array $raw): string
    {
        return "/zones/{$zone->provider_zone_id}/dns_records/{$raw['id']}";
    }

    /**
     * @param  array<string, string>  $filter
     * @return array<int, array<string, mixed>>
     */
    private function rawRecords(DnsZone $zone, array $filter = []): array
    {
        $all = [];
        $page = 1;

        do {
            $response = $this->send('get', "/zones/{$zone->provider_zone_id}/dns_records", $filter + ['per_page' => 500, 'page' => $page], 'read the zone');
            $all = array_merge($all, $response->json('result') ?? []);
            $totalPages = (int) ($response->json('result_info.total_pages') ?? 1);
            $page++;
        } while ($page <= $totalPages && $page <= 20);

        return array_values(array_filter($all, fn (array $raw) => strtoupper((string) ($raw['type'] ?? '')) !== 'SOA'));
    }

    /** @param array<string, mixed> $raw */
    private function toRecord(array $raw, DnsZone $zone): DnsRecord
    {
        $type = strtoupper((string) $raw['type']);
        $content = (string) ($raw['content'] ?? '');
        $ttl = (int) ($raw['ttl'] ?? 1);
        // Cloudflare's "auto" TTL is 1; show it as 300, its real value.
        $ttl = $ttl === 1 ? 300 : $ttl;
        $name = DnsNames::relative((string) $raw['name'], $zone->zone_name);
        $proxied = isset($raw['proxied']) ? (bool) $raw['proxied'] : null;

        if ($type === 'TXT') {
            $content = DnsNames::unquoteTxt($content);
        }

        if (in_array($type, ['CNAME', 'NS', 'MX'], true)) {
            $content = DnsNames::stripDot($content);
        }

        $priority = in_array($type, ['MX', 'SRV'], true) ? (int) ($raw['priority'] ?? 0) : null;

        if ($type === 'SRV' && isset($raw['data']) && is_array($raw['data'])) {
            $priority = (int) ($raw['data']['priority'] ?? $priority);
            $content = trim(($raw['data']['weight'] ?? '').' '.($raw['data']['port'] ?? '').' '.DnsNames::stripDot((string) ($raw['data']['target'] ?? '')));
        }

        return new DnsRecord($name, $type, $content, $ttl, $priority, $proxied);
    }

    /** @return array<string, mixed> */
    private function payload(DnsRecord $record, string $fqdn, int $ttl): array
    {
        $payload = ['type' => $record->type, 'name' => $fqdn, 'ttl' => $ttl];

        if ($record->type === 'SRV') {
            [$weight, $port, $target] = array_pad(preg_split('/\s+/', $record->content, 3), 3, '');
            $payload['data'] = ['priority' => $record->priority, 'weight' => (int) $weight, 'port' => (int) $port, 'target' => $target];

            return $payload;
        }

        $payload['content'] = $record->content;

        if ($record->type === 'MX') {
            $payload['priority'] = $record->priority;
        }

        if (in_array($record->type, ['A', 'AAAA', 'CNAME'], true)) {
            $payload['proxied'] = (bool) $record->proxied;
            $payload['ttl'] = $record->proxied ? 1 : $ttl;
        }

        return $payload;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<int, array<string, mixed>>
     */
    private function call(string $method, string $path, array $payload, string $what): array
    {
        $result = $this->send($method, $path, $payload, $what)->json('result');

        return is_array($result) ? (array_is_list($result) ? $result : [$result]) : [];
    }

    /** @param array<string, mixed> $payload */
    private function send(string $method, string $path, array $payload, string $what): Response
    {
        try {
            $response = match ($method) {
                'get' => $this->http()->get($path, $payload),
                'post' => $this->http()->post($path, $payload),
                'patch' => $this->http()->patch($path, $payload),
                'delete' => $this->http()->delete($path),
            };
        } catch (DnsProviderException $exception) {
            throw $exception;
        } catch (\Throwable $exception) {
            Log::warning('Cloudflare DNS request failed to connect.', ['what' => $what]);

            throw new DnsProviderException("Could not reach the DNS server to {$what}. Please try again shortly.", previous: new CloudflareApiException($exception->getMessage()));
        }

        $this->ensureSuccess($response, $what);

        return $response;
    }

    private function ensureSuccess(Response $response, string $what): void
    {
        if ($response->failed() || $response->json('success') === false) {
            $error = (string) ($response->json('errors.0.message') ?? 'unknown error');
            Log::warning('Cloudflare refused a DNS request.', ['what' => $what, 'status' => $response->status(), 'error' => $error]);

            throw new DnsProviderException("The DNS server could not {$what}: {$error}", previous: new CloudflareApiException($error));
        }
    }

    private function http(): PendingRequest
    {
        $token = (string) config('dns.cloudflare.api_token');

        if (! config('dns.cloudflare.enabled') || $token === '') {
            throw new DnsProviderException('Editing this domain\'s DNS is not available yet. Please contact support.');
        }

        return Http::baseUrl(rtrim((string) config('dns.cloudflare.base_url'), '/'))
            ->withToken($token)
            ->acceptJson()
            ->asJson()
            ->timeout((int) config('dns.cloudflare.timeout', 15));
    }
}
