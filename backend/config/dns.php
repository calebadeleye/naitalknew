<?php

/*
 * Self-service DNS on NAI TALK's own nameservers.
 *
 * Everything here is off by default: with DNS_ENABLED=false the client and
 * admin DNS routes answer 404 and nothing in the existing domain, hosting or
 * billing flows changes. Secrets (PDNS_API_KEY, CLOUDFLARE_DNS_API_TOKEN)
 * only ever live in the server's .env.
 */

$list = static fn (?string $value): array => array_values(array_filter(array_map(
    static fn (string $item) => rtrim(strtolower(trim($item)), '.'),
    explode(',', (string) $value),
)));

return [
    'enabled' => (bool) env('DNS_ENABLED', false),

    // Provider used for new zones: powerdns (our own nameservers).
    'default_provider' => env('DNS_DEFAULT_PROVIDER', 'powerdns'),

    // Our nameserver hostnames, comma separated, e.g. "ns1.example-dns.com,ns2.example-dns.com".
    'nameservers' => $list(env('DNS_NAMESERVERS')),

    'default_ttl' => (int) env('DNS_DEFAULT_TTL', 3600),
    'min_ttl' => 60,
    'max_ttl' => 86400,
    'max_records_per_zone' => (int) env('DNS_MAX_RECORDS_PER_ZONE', 300),

    // Records a new "hosting" zone starts with.
    'template' => [
        'web_ip' => env('DNS_DEFAULT_WEB_IP'),
        'mail_host' => env('DNS_DEFAULT_MAIL_HOST', 'mail.naitalk.com'),
    ],

    'powerdns' => [
        'api_url' => env('PDNS_API_URL'),
        'api_key' => env('PDNS_API_KEY'),
        'server_id' => env('PDNS_SERVER_ID', 'localhost'),
        // Master = ns1 sends NOTIFY so ns2 picks the change up straight away.
        'zone_kind' => env('PDNS_ZONE_KIND', 'Master'),
        'verify_ssl' => (bool) env('PDNS_VERIFY_SSL', true),
        'timeout' => 10,
    ],

    // Lets customers edit zones that stay on Cloudflare DNS (domains registered
    // at Cloudflare Registrar must keep Cloudflare nameservers). Needs a token
    // with Zone:DNS:Edit, separate from the Registrar token.
    'cloudflare' => [
        'enabled' => (bool) env('DNS_CLOUDFLARE_ENABLED', false),
        'api_token' => env('CLOUDFLARE_DNS_API_TOKEN'),
        'account_id' => env('CLOUDFLARE_ACCOUNT_ID'),
        'base_url' => env('CLOUDFLARE_API_BASE_URL', 'https://api.cloudflare.com/client/v4'),
        'timeout' => 15,
    ],
];
