<?php

namespace App\Services\Dns;

use Illuminate\Validation\ValidationException;

/**
 * Turns what a customer typed into a clean DnsRecord, or explains what is
 * wrong in plain words. Checks the record against the rest of the zone too
 * (CNAME conflicts, duplicates, the record limit).
 */
class DnsRecordValidator
{
    public const TYPES = ['A', 'AAAA', 'CNAME', 'MX', 'TXT', 'SRV', 'CAA', 'NS'];

    private const LABEL = '(?:\*|[a-z0-9_](?:[a-z0-9_-]{0,61}[a-z0-9_])?)';

    private const HOST = '/^(?=.{1,253}$)[a-z0-9_](?:[a-z0-9_-]{0,61}[a-z0-9_])?(?:\.[a-z0-9_](?:[a-z0-9_-]{0,61}[a-z0-9_])?)+$/';

    /**
     * @param  array<string, mixed>  $input  type, name, content, ttl, priority
     * @param  array<int, DnsRecord>  $existing  the zone's current records
     * @param  ?DnsRecord  $replacing  the record being edited, if any
     */
    public function validate(array $input, string $zoneName, array $existing, ?DnsRecord $replacing = null): DnsRecord
    {
        $errors = [];
        $type = strtoupper(trim((string) ($input['type'] ?? '')));
        $name = $this->normalizeName((string) ($input['name'] ?? '@'), $zoneName);
        $content = trim((string) ($input['content'] ?? ''));
        $ttl = (int) ($input['ttl'] ?? config('dns.default_ttl', 3600));
        $priority = isset($input['priority']) && $input['priority'] !== '' ? (int) $input['priority'] : null;

        if (! in_array($type, self::TYPES, true)) {
            $errors['type'] = 'Choose one of: '.implode(', ', self::TYPES).'.';
        }

        if ($name === null) {
            $errors['name'] = 'Use letters, numbers and hyphens, like "www" or "mail", or "@" for the domain itself.';
        }

        $min = (int) config('dns.min_ttl', 60);
        $max = (int) config('dns.max_ttl', 86400);
        if ($ttl < $min || $ttl > $max) {
            $errors['ttl'] = "TTL must be between {$min} and {$max} seconds.";
        }

        if ($errors === []) {
            [$content, $priority, $contentError] = $this->checkContent($type, $content, $priority);
            if ($contentError !== null) {
                $errors[$contentError[0]] = $contentError[1];
            }
        }

        if ($errors === []) {
            $errors = $this->checkAgainstZone($type, (string) $name, $content, $priority, $existing, $replacing);
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return new DnsRecord((string) $name, $type, $content, $ttl, in_array($type, ['MX', 'SRV'], true) ? $priority : null, $replacing?->proxied);
    }

    public function normalizeName(string $name, string $zoneName): ?string
    {
        $name = rtrim(strtolower(trim($name)), '.');
        $zone = rtrim(strtolower($zoneName), '.');

        if ($name === '' || $name === '@' || $name === $zone) {
            return '@';
        }

        if (str_ends_with($name, '.'.$zone)) {
            $name = substr($name, 0, -strlen('.'.$zone));
        }

        if (strlen($name.'.'.$zone) > 253) {
            return null;
        }

        return preg_match('/^'.self::LABEL.'(?:\.[a-z0-9_](?:[a-z0-9_-]{0,61}[a-z0-9_])?)*$/', $name) ? $name : null;
    }

    /**
     * @return array{0: string, 1: ?int, 2: ?array{0: string, 1: string}}
     */
    private function checkContent(string $type, string $content, ?int $priority): array
    {
        if ($content === '') {
            return [$content, $priority, ['content', 'Enter a value for this record.']];
        }

        switch ($type) {
            case 'A':
                return filter_var($content, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)
                    ? [$content, null, null]
                    : [$content, null, ['content', 'Enter an IPv4 address, like 203.0.113.10.']];

            case 'AAAA':
                return filter_var($content, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)
                    ? [strtolower($content), null, null]
                    : [$content, null, ['content', 'Enter an IPv6 address, like 2001:db8::1.']];

            case 'CNAME':
            case 'NS':
                $host = DnsNames::stripDot($content);

                return preg_match(self::HOST, $host)
                    ? [$host, null, null]
                    : [$content, null, ['content', 'Enter a full hostname, like target.example.com.']];

            case 'MX':
                $host = DnsNames::stripDot($content);
                if (! preg_match(self::HOST, $host)) {
                    return [$content, $priority, ['content', 'Enter the mail server\'s hostname, like mail.example.com.']];
                }
                if ($priority === null || $priority < 0 || $priority > 65535) {
                    return [$host, $priority, ['priority', 'Enter a priority between 0 and 65535 (lower is tried first).']];
                }

                return [$host, $priority, null];

            case 'SRV':
                $parts = preg_split('/\s+/', $content);
                if (count($parts) !== 3 || ! ctype_digit($parts[0]) || ! ctype_digit($parts[1]) || (int) $parts[1] > 65535 || (int) $parts[0] > 65535
                    || ! ($parts[2] === '.' || preg_match(self::HOST, DnsNames::stripDot($parts[2])))) {
                    return [$content, $priority, ['content', 'Enter "weight port target", like 5 5060 sip.example.com.']];
                }
                if ($priority === null || $priority < 0 || $priority > 65535) {
                    return [$content, $priority, ['priority', 'Enter a priority between 0 and 65535.']];
                }

                return [$parts[0].' '.$parts[1].' '.DnsNames::stripDot($parts[2]), $priority, null];

            case 'TXT':
                if (strlen($content) > 4000) {
                    return [$content, null, ['content', 'TXT records can be at most 4000 characters.']];
                }
                if (preg_match('/[^\x20-\x7E]/', $content)) {
                    return [$content, null, ['content', 'TXT records can only contain plain letters, numbers and symbols.']];
                }
                if (strlen($content) >= 2 && str_starts_with($content, '"') && str_ends_with($content, '"')) {
                    $content = substr($content, 1, -1);
                }

                return [$content, null, null];

            case 'CAA':
                return preg_match('/^(\d{1,3})\s+(issue|issuewild|iodef)\s+"[^"]*"$/i', $content, $m) && (int) $m[1] <= 255
                    ? [$content, null, null]
                    : [$content, null, ['content', 'Enter it like: 0 issue "letsencrypt.org"']];
        }

        return [$content, $priority, null];
    }

    /**
     * @param  array<int, DnsRecord>  $existing
     * @return array<string, string>
     */
    private function checkAgainstZone(string $type, string $name, string $content, ?int $priority, array $existing, ?DnsRecord $replacing): array
    {
        $others = array_values(array_filter($existing, fn (DnsRecord $record) => ! ($replacing && $record->sameValueAs($replacing))));
        $sameName = array_values(array_filter($others, fn (DnsRecord $record) => strtolower($record->name) === $name));

        if ($type === 'CNAME' && $name === '@') {
            return ['name' => 'A CNAME can\'t be used on the domain itself. Use an A record instead.'];
        }

        if ($type === 'NS' && $name === '@') {
            return ['name' => 'The domain\'s own nameservers are managed for you. Use the Nameservers tab to change them.'];
        }

        if ($type === 'CNAME' && $sameName !== []) {
            return ['name' => "\"{$name}\" already has other records. A CNAME must be the only record for its name."];
        }

        if ($type !== 'CNAME' && collect($sameName)->contains(fn (DnsRecord $record) => $record->type === 'CNAME')) {
            return ['name' => "\"{$name}\" is a CNAME, so it can't have other records. Delete the CNAME first."];
        }

        $candidate = new DnsRecord($name, $type, $content, 0, in_array($type, ['MX', 'SRV'], true) ? $priority : null);
        if (collect($others)->contains(fn (DnsRecord $record) => $record->sameValueAs($candidate))) {
            return ['content' => 'This exact record already exists.'];
        }

        $max = (int) config('dns.max_records_per_zone', 300);
        if ($replacing === null && count($existing) >= $max) {
            return ['type' => "This domain already has the maximum of {$max} records."];
        }

        return [];
    }
}
