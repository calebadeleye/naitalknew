<?php

namespace App\Services\Domains;

/**
 * Strict domain-name format validation shared by every domain-related
 * controller (search, registration, transfer, existing-domain hosting).
 */
class DomainNameValidator
{
    public const REGEX = '/^(?!-)[a-z0-9-]{1,63}(?<!-)(\.[a-z0-9-]{1,63})+$/i';

    public static function rule(): string
    {
        return 'regex:'.self::REGEX;
    }

    /**
     * Turns what people type into a search box into the domain they meant:
     * "https://www.My Business.com/about" → "mybusiness.com", and a bare
     * name ("mybusiness") → "mybusiness.com". Anything still malformed is
     * left for the regex to reject.
     */
    public static function cleanSearchInput(string $typed): string
    {
        $domain = \App\Services\Domains\Registrars\DomainNameNormalizer::normalize($typed);
        $domain = preg_replace('/\s+/', '', $domain);
        $domain = preg_replace('/^www\./', '', $domain);

        if ($domain !== '' && ! str_contains($domain, '.')) {
            $domain .= '.com';
        }

        return $domain;
    }

    public static function isValid(string $domain): bool
    {
        return (bool) preg_match(self::REGEX, $domain);
    }
}
