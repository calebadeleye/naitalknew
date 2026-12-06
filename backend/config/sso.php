<?php

/*
 * NAI TALK sign-in (SSO identity provider). See docs/admin-sso-design.md.
 * Every route lives under /api/v1/sso so it reaches Laravel without any
 * web-server change.
 */
return [
    // The `iss` claim. Clients compare it exactly, so it must not change once they are set up.
    'issuer' => rtrim((string) env('SSO_ISSUER', rtrim((string) env('APP_URL', 'http://localhost:8000'), '/').'/api/v1/sso'), '/'),

    // RSA private key used to sign ID tokens (created by `php artisan sso:install`, mode 0600).
    'key_path' => env('SSO_KEY_PATH', storage_path('app/sso/private.pem')),

    'code_ttl_seconds' => 60,
    'id_token_ttl_seconds' => 300,
    'session_absolute_minutes' => (int) env('SSO_SESSION_MINUTES', 720),
    'session_idle_minutes' => (int) env('SSO_SESSION_IDLE_MINUTES', 120),

    // Lockout: this many failed passwords or codes for one account within the window locks it for the window.
    'lockout_attempts' => 10,
    'lockout_minutes' => 15,

    // The main admin (this app's own /admin) as the first SSO client.
    'admin_client_id' => 'naitalk-admin',
    'admin_redirect_uri' => env('SSO_ADMIN_REDIRECT_URI', rtrim((string) env('FRONTEND_URL', 'http://localhost:3000'), '/').'/admin/sso/callback'),
    'admin_token_hours' => 12,

    // GreenMail as a client: opens only the mailboxes a person has linked.
    'greenmail_client_id' => 'greenmail',
    'greenmail_redirect_uri' => env('SSO_GREENMAIL_REDIRECT_URI', rtrim((string) env('FRONTEND_URL', 'http://localhost:3000'), '/').'/greenmail/sso/callback'),

    // Break-glass: the old email + password admin sign-in. on | allowlist | off.
    // With "allowlist" only ADMIN_LOCAL_LOGIN_IPS may use it. Every use is audited and pushed to ntfy,
    // and an admin who has set up an authenticator must also give a code.
    'local_admin_login' => env('ADMIN_LOCAL_LOGIN', 'on'),
    'local_admin_ips' => array_values(array_filter(array_map('trim', explode(',', (string) env('ADMIN_LOCAL_LOGIN_IPS', ''))))),
];
