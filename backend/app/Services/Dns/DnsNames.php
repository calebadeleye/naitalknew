<?php

namespace App\Services\Dns;

/** Conversions between relative names ("www", "@") and fully-qualified ones. */
final class DnsNames
{
    public static function fqdn(string $name, string $zone): string
    {
        $zone = rtrim(strtolower($zone), '.');

        return ($name === '@' || $name === '' ? $zone : strtolower($name).'.'.$zone).'.';
    }

    public static function relative(string $fqdn, string $zone): string
    {
        $fqdn = rtrim(strtolower($fqdn), '.');
        $zone = rtrim(strtolower($zone), '.');

        if ($fqdn === $zone) {
            return '@';
        }

        return str_ends_with($fqdn, '.'.$zone) ? substr($fqdn, 0, -strlen('.'.$zone)) : $fqdn;
    }

    public static function stripDot(string $host): string
    {
        return rtrim(strtolower(trim($host)), '.');
    }

    /** Joins the quoted chunks DNS servers store TXT values in. */
    public static function unquoteTxt(string $content): string
    {
        if (! str_starts_with($content, '"')) {
            return $content;
        }

        preg_match_all('/"((?:[^"\\\\]|\\\\.)*)"/', $content, $matches);

        return implode('', array_map('stripcslashes', $matches[1]));
    }
}
