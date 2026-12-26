<?php

use App\Services\Domains\Registrars\CloudflareRegistrarService;
use App\Services\Domains\Registrars\SpaceshipRegistrarAdapter;

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'pexels' => [
        'api_key' => env('PEXELS_API_KEY'),
        'cache_ttl' => (int) env('PEXELS_CACHE_TTL', 86400),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'paystack' => [
        'public_key' => env('PAYSTACK_PUBLIC_KEY'),
        'secret_key' => env('PAYSTACK_SECRET_KEY'),
    ],

    'flutterwave' => [
        'public_key' => env('FLUTTERWAVE_PUBLIC_KEY'),
        'secret_key' => env('FLUTTERWAVE_SECRET_KEY'),
        'webhook_hash' => env('FLUTTERWAVE_WEBHOOK_SECRET_HASH'),
    ],

    // NaiPay shop API (direct pay). The key is set in the admin under Payment methods.
    'naipay' => [
        'api_key' => env('NAIPAY_API_KEY'),
        // Must be on naitalk.com (NaiPay only calls back the shop's own site) and must not redirect.
        'callback_url' => env('NAIPAY_CALLBACK_URL', env('GREENMAIL_API_URL', env('APP_URL', 'http://localhost'))),
    ],

    'bank_transfer' => [
        'bank_name' => env('BANK_TRANSFER_BANK_NAME', 'Zenith Bank'),
        'account_name' => env('BANK_TRANSFER_ACCOUNT_NAME', 'NAI TALK'),
        'account_number' => env('BANK_TRANSFER_ACCOUNT_NUMBER', '1310414891'),
    ],

    'spaceship' => [
        'api_key' => env('SPACESHIP_API_KEY'),
        'api_secret' => env('SPACESHIP_API_SECRET'),
        'base_url' => env('SPACESHIP_API_BASE_URL', 'https://spaceship.dev/api/v1'),
        // Spaceship has no public sandbox environment — when true, SpaceshipClient
        // simulates responses locally instead of calling the live (real-money,
        // irreversible) API. Defaults to true so a fresh checkout of this app
        // never accidentally registers a real domain.
        'sandbox_mode' => (bool) env('SPACESHIP_SANDBOX_MODE', true),
        'webhook_secret' => env('SPACESHIP_WEBHOOK_SECRET'),
    ],

    // Phone alerts (same ntfy topic as the server watchdogs). Unset = no pushes.
    'ntfy' => [
        'url' => env('NTFY_URL'),
        'token' => env('NTFY_TOKEN'),
    ],

    // Cloudflare Turnstile on sign-up. With no secret key set the check is off,
    // so it can be deployed before the widget exists in the Cloudflare dashboard.
    'turnstile' => [
        'site_key' => env('TURNSTILE_SITE_KEY'),
        'secret_key' => env('TURNSTILE_SECRET_KEY'),
    ],

    'cloudflare' => [
        'account_id' => env('CLOUDFLARE_ACCOUNT_ID'),
        // A scoped Registrar-only API token — never the Global API Key.
        'registrar_api_token' => env('CLOUDFLARE_REGISTRAR_API_TOKEN'),
        'base_url' => env('CLOUDFLARE_API_BASE_URL', 'https://api.cloudflare.com/client/v4'),
        // Same rationale as Spaceship's sandbox_mode above — defaults true so
        // this integration never makes a real registrar-changing call until
        // explicitly turned off with real credentials in place.
        'sandbox_mode' => (bool) env('CLOUDFLARE_SANDBOX_MODE', true),
        // The registrar-scoped token above likely lacks Zones:Read — the
        // "Cloudflare DNS only" distinction stays disabled until a
        // Zones-capable token is available. See CloudflareZonesClient.
        'zones_lookup_enabled' => (bool) env('CLOUDFLARE_ZONES_LOOKUP_ENABLED', false),
    ],

    'registrars' => [
        'default' => 'spaceship',
        'map' => [
            'spaceship' => SpaceshipRegistrarAdapter::class,
            'cloudflare' => CloudflareRegistrarService::class,
        ],
        // Nigerian domains stay manual/unavailable-for-instant-registration
        // regardless of provider — no currently configured registrar
        // supports automated purchase of these.
        'manual_only_tlds' => ['.ng', '.com.ng', '.org.ng', '.net.ng'],
    ],

    'gemini' => [
        'key' => env('GEMINI_API_KEY'),
        'model' => env('GEMINI_MODEL', 'gemini-3.5-flash-lite'),
    ],

    'naigrowth' => [
        // ₦10,000,000 in kobo — NaiGrowth's monthly revenue target.
        'monthly_target_kobo' => (int) env('NAIGROWTH_MONTHLY_TARGET_KOBO', 100_000_00 * 100),
        // Who approved NaiGrowth emails come from until an admin changes it in NaiGrowth → Sending mailbox.
        'sender_email' => env('NAIGROWTH_SENDER_EMAIL', 'caleb@naitalk.com'),
        'sender_name' => env('NAIGROWTH_SENDER_NAME', 'Caleb Adeleye'),
        'sender_phone' => env('NAIGROWTH_SENDER_PHONE', '07087057654'),
        // Cold outreach pace — far below the server's own limits, because new
        // senders get filtered as spam long before any server cap is reached.
        // Over the pace, approved emails wait in a queue (naigrowth:send-queued).
        'send_per_hour' => (int) env('NAIGROWTH_SEND_PER_HOUR', 20),
        'send_per_day' => (int) env('NAIGROWTH_SEND_PER_DAY', 60),
        'send_min_gap_seconds' => (int) env('NAIGROWTH_SEND_MIN_GAP_SECONDS', 90),
        'send_hours' => [(int) env('NAIGROWTH_SEND_FROM_HOUR', 8), (int) env('NAIGROWTH_SEND_UNTIL_HOUR', 18)],
        'send_timezone' => 'Africa/Lagos',
        // Who hears about drafts waiting for approval and queued sends that failed.
        'notify_email' => env('NAIGROWTH_NOTIFY_EMAIL', 'info@naitalk.com'),
    ],

];
