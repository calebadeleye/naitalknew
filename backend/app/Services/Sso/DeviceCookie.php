<?php

namespace App\Services\Sso;

use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Cookie;

/** A random, long-lived id for each browser, so a sign-in from a new device can be pushed to the owner's phone. */
class DeviceCookie
{
    public const NAME = 'nt_sso_device';

    public static function id(Request $request): ?string
    {
        $value = $request->cookie(self::NAME);

        return is_string($value) && preg_match('/^[A-Za-z0-9]{40}$/', $value) ? $value : null;
    }

    public static function hash(Request $request): ?string
    {
        $id = self::id($request);

        return $id ? hash_hmac('sha256', $id, (string) config('app.key')) : null;
    }

    public static function fresh(): string
    {
        return Str::random(40);
    }

    public static function cookie(string $id): Cookie
    {
        return cookie(self::NAME, $id, 60 * 24 * 400, '/api/v1/sso', null, (bool) config('session.secure'), true, false, 'lax');
    }
}
