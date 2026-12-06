<?php

namespace App\Services\Sso;

/**
 * Minimal RS256 JSON Web Tokens: sign with the IdP's key, verify against a
 * JWKS. Only RS256 is accepted (no "none", no HMAC), so a token cannot pick
 * a weaker algorithm. Clients (NaiPay, Voice) copy the same checks.
 */
class Jwt
{
    public static function sign(array $claims, \OpenSSLAsymmetricKey $privateKey, string $kid, string $type = 'JWT'): string
    {
        $header = ['alg' => 'RS256', 'typ' => $type, 'kid' => $kid];
        $input = self::b64(json_encode($header, JSON_UNESCAPED_SLASHES)).'.'.self::b64(json_encode($claims, JSON_UNESCAPED_SLASHES));

        if (! openssl_sign($input, $signature, $privateKey, OPENSSL_ALGO_SHA256)) {
            throw new \RuntimeException('Could not sign the token.');
        }

        return $input.'.'.self::b64($signature);
    }

    /**
     * Checks signature, iss, aud, exp/iat (60 s leeway) and, if given, nonce. Returns the claims.
     *
     * @param  array<int, array<string, string>>  $jwks  keys of a JWKS document
     */
    public static function verify(string $token, array $jwks, string $issuer, string $audience, ?string $nonce = null, ?int $now = null): array
    {
        $now ??= time();
        $parts = explode('.', $token);

        if (count($parts) !== 3) {
            throw new InvalidToken('Malformed token.');
        }

        [$h, $p, $s] = $parts;
        $header = json_decode(self::unb64($h), true);
        $claims = json_decode(self::unb64($p), true);

        if (! is_array($header) || ! is_array($claims) || ($header['alg'] ?? null) !== 'RS256') {
            throw new InvalidToken('Unsupported token.');
        }

        $key = collect($jwks)->first(fn ($k) => ($k['kid'] ?? null) === ($header['kid'] ?? null) && ($k['kty'] ?? null) === 'RSA');

        if (! $key) {
            throw new InvalidToken('Unknown signing key.');
        }

        if (openssl_verify($h.'.'.$p, self::unb64($s), self::publicKeyFromJwk($key), OPENSSL_ALGO_SHA256) !== 1) {
            throw new InvalidToken('Bad signature.');
        }

        $aud = (array) ($claims['aud'] ?? []);

        if (($claims['iss'] ?? null) !== $issuer || ! in_array($audience, $aud, true)) {
            throw new InvalidToken('Token is not for this service.');
        }

        if (! is_int($claims['exp'] ?? null) || $claims['exp'] + 60 < $now || ! is_int($claims['iat'] ?? null) || $claims['iat'] - 60 > $now) {
            throw new InvalidToken('Token has expired.');
        }

        if ($nonce !== null && ! hash_equals($nonce, (string) ($claims['nonce'] ?? ''))) {
            throw new InvalidToken('Nonce does not match.');
        }

        return $claims;
    }

    public static function publicKeyFromJwk(array $jwk): \OpenSSLAsymmetricKey
    {
        $der = self::rsaPublicKeyDer(self::unb64($jwk['n']), self::unb64($jwk['e']));
        $pem = "-----BEGIN PUBLIC KEY-----\n".chunk_split(base64_encode($der), 64, "\n")."-----END PUBLIC KEY-----\n";
        $key = openssl_pkey_get_public($pem);

        if (! $key) {
            throw new InvalidToken('Bad signing key.');
        }

        return $key;
    }

    public static function b64(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }

    public static function unb64(string $text): string
    {
        $decoded = base64_decode(strtr($text, '-_', '+/'), true);

        if ($decoded === false) {
            throw new InvalidToken('Malformed token.');
        }

        return $decoded;
    }

    private static function rsaPublicKeyDer(string $n, string $e): string
    {
        $integer = function (string $bytes): string {
            $bytes = ltrim($bytes, "\0");
            if ($bytes === '') {
                throw new InvalidToken('Bad signing key.');
            }
            if (ord($bytes[0]) > 0x7F) {
                $bytes = "\0".$bytes; // keep it positive
            }

            return "\x02".self::derLength(strlen($bytes)).$bytes;
        };
        $rsaKey = $integer($n).$integer($e);
        $rsaKey = "\x30".self::derLength(strlen($rsaKey)).$rsaKey;
        $bitString = "\x03".self::derLength(strlen($rsaKey) + 1)."\0".$rsaKey;
        $algorithm = "\x30\x0D\x06\x09\x2A\x86\x48\x86\xF7\x0D\x01\x01\x01\x05\x00";
        $body = $algorithm.$bitString;

        return "\x30".self::derLength(strlen($body)).$body;
    }

    private static function derLength(int $length): string
    {
        if ($length < 0x80) {
            return chr($length);
        }

        $bytes = ltrim(pack('N', $length), "\0");

        return chr(0x80 | strlen($bytes)).$bytes;
    }
}
