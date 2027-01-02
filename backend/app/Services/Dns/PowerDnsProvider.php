<?php

namespace App\Services\Dns;

use App\Exceptions\DnsProviderException;
use App\Models\DnsZone;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * PowerDNS Authoritative Server through its HTTP API
 * (https://doc.powerdns.com/authoritative/http-api/). Only the app talks to
 * this API; it is never exposed to customers or the internet.
 */
class PowerDnsProvider implements DnsProvider
{
    public function name(): string
    {
        return DnsZone::PROVIDER_POWERDNS;
    }

    public function createZone(string $zoneName, array $nameservers, array $records): string
    {
        $zoneId = DnsNames::fqdn('@', $zoneName);

        $rrsets = [];
        foreach ($this->group($records) as [$name, $type, $ttl, $set]) {
            $rrsets[] = $this->rrset($zoneName, $name, $type, $ttl, $set, null);
        }

        $this->send('post', $this->serverPath('/zones'), [
            'name' => $zoneId,
            'kind' => (string) config('dns.powerdns.zone_kind', 'Master'),
            'nameservers' => array_map(fn (string $ns) => DnsNames::stripDot($ns).'.', $nameservers),
            'soa_edit_api' => 'DEFAULT',
            'rrsets' => $rrsets,
        ], 'create the zone');

        return $zoneId;
    }

    public function deleteZone(DnsZone $zone): void
    {
        $this->send('delete', $this->zonePath($zone), [], 'delete the zone', allowMissing: true);
    }

    public function listRecords(DnsZone $zone): array
    {
        $body = $this->send('get', $this->zonePath($zone), [], 'read the zone')->json();

        $records = [];
        foreach ($body['rrsets'] ?? [] as $rrset) {
            $type = strtoupper((string) ($rrset['type'] ?? ''));
            if ($type === 'SOA' || $type === '') {
                continue;
            }

            $name = DnsNames::relative((string) $rrset['name'], $zone->zone_name);
            $ttl = (int) ($rrset['ttl'] ?? config('dns.default_ttl'));

            foreach ($rrset['records'] ?? [] as $record) {
                if (! empty($record['disabled'])) {
                    continue;
                }
                $records[] = $this->fromContent($name, $type, (string) $record['content'], $ttl);
            }
        }

        return $records;
    }

    public function replaceRecordSet(DnsZone $zone, string $name, string $type, int $ttl, array $records): void
    {
        $this->send('patch', $this->zonePath($zone), [
            'rrsets' => [$this->rrset($zone->zone_name, $name, $type, $ttl, $records, $records === [] ? 'DELETE' : 'REPLACE')],
        ], 'save the record');
    }

    /**
     * @param  array<int, DnsRecord>  $records
     * @return array<string, mixed>
     */
    private function rrset(string $zoneName, string $name, string $type, int $ttl, array $records, ?string $changetype): array
    {
        $rrset = [
            'name' => DnsNames::fqdn($name, $zoneName),
            'type' => $type,
            'ttl' => $ttl,
            'records' => array_map(fn (DnsRecord $record) => ['content' => $this->toContent($record), 'disabled' => false], $records),
        ];

        if ($changetype !== null) {
            $rrset['changetype'] = $changetype;
        }

        if ($changetype === 'DELETE') {
            unset($rrset['records'], $rrset['ttl']);
        }

        return $rrset;
    }

    /**
     * @param  array<int, DnsRecord>  $records
     * @return array<int, array{0: string, 1: string, 2: int, 3: array<int, DnsRecord>}>
     */
    private function group(array $records): array
    {
        $sets = [];
        foreach ($records as $record) {
            $key = strtolower($record->name).'|'.$record->type;
            $sets[$key] ??= [$record->name, $record->type, $record->ttl, []];
            $sets[$key][3][] = $record;
        }

        return array_values($sets);
    }

    public function toContent(DnsRecord $record): string
    {
        return match ($record->type) {
            'CNAME', 'NS' => DnsNames::stripDot($record->content).'.',
            'MX' => $record->priority.' '.DnsNames::stripDot($record->content).'.',
            'SRV' => $this->srvContent($record),
            'TXT' => $this->quoteTxt($record->content),
            default => $record->content,
        };
    }

    public function fromContent(string $name, string $type, string $content, int $ttl): DnsRecord
    {
        $content = trim($content);

        return match ($type) {
            'CNAME', 'NS' => new DnsRecord($name, $type, DnsNames::stripDot($content), $ttl),
            'MX' => (function () use ($name, $content, $ttl) {
                [$priority, $host] = array_pad(preg_split('/\s+/', $content, 2), 2, '');

                return new DnsRecord($name, 'MX', DnsNames::stripDot($host), $ttl, (int) $priority);
            })(),
            'SRV' => (function () use ($name, $content, $ttl) {
                [$priority, $weight, $port, $target] = array_pad(preg_split('/\s+/', $content, 4), 4, '');

                return new DnsRecord($name, 'SRV', trim($weight.' '.$port.' '.DnsNames::stripDot($target)), $ttl, (int) $priority);
            })(),
            'TXT' => new DnsRecord($name, 'TXT', DnsNames::unquoteTxt($content), $ttl),
            default => new DnsRecord($name, $type, $content, $ttl),
        };
    }

    private function srvContent(DnsRecord $record): string
    {
        [$weight, $port, $target] = array_pad(preg_split('/\s+/', trim($record->content), 3), 3, '');

        return $record->priority.' '.$weight.' '.$port.' '.DnsNames::stripDot($target).'.';
    }

    /** TXT strings are quoted and split into 255-byte chunks, escaping " and \. */
    private function quoteTxt(string $text): string
    {
        $chunks = str_split($text, 255) ?: [''];

        return implode(' ', array_map(fn (string $chunk) => '"'.addcslashes($chunk, '"\\').'"', $chunks));
    }

    private function serverPath(string $suffix): string
    {
        return '/api/v1/servers/'.rawurlencode((string) config('dns.powerdns.server_id', 'localhost')).$suffix;
    }

    private function zonePath(DnsZone $zone): string
    {
        return $this->serverPath('/zones/'.rawurlencode($zone->provider_zone_id ?: DnsNames::fqdn('@', $zone->zone_name)));
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function send(string $method, string $path, array $payload, string $what, bool $allowMissing = false): Response
    {
        try {
            $response = match ($method) {
                'get' => $this->http()->get($path),
                'post' => $this->http()->post($path, $payload),
                'patch' => $this->http()->patch($path, $payload),
                'delete' => $this->http()->delete($path),
            };
        } catch (DnsProviderException $exception) {
            throw $exception;
        } catch (\Throwable $exception) {
            Log::warning('PowerDNS request failed to connect.', ['what' => $what]);

            throw new DnsProviderException("Could not reach the DNS server to {$what}. Please try again shortly.", previous: $exception);
        }

        if ($allowMissing && $response->status() === 404) {
            return $response;
        }

        if ($response->failed()) {
            $error = (string) ($response->json('error') ?? 'unknown error');
            Log::warning('PowerDNS refused a request.', ['what' => $what, 'status' => $response->status(), 'error' => $error]);

            throw new DnsProviderException("The DNS server could not {$what}: {$error}");
        }

        return $response;
    }

    private function http(): PendingRequest
    {
        $url = (string) config('dns.powerdns.api_url');
        $key = (string) config('dns.powerdns.api_key');

        if ($url === '' || $key === '') {
            throw new DnsProviderException('NAI TALK DNS is not set up yet. Please contact support.');
        }

        return Http::baseUrl(rtrim($url, '/'))
            ->withHeaders(['X-API-Key' => $key])
            ->acceptJson()
            ->asJson()
            ->timeout((int) config('dns.powerdns.timeout', 10))
            ->withOptions(['verify' => (bool) config('dns.powerdns.verify_ssl', true)]);
    }
}
