<?php

namespace Tests\Unit;

use App\Services\Sso\InvalidToken;
use App\Services\Sso\Jwt;
use App\Services\Sso\Totp;
use PHPUnit\Framework\TestCase;

class SsoPrimitivesTest extends TestCase
{
    public function test_totp_matches_rfc_6238_sha1_vectors(): void
    {
        $key = '12345678901234567890';
        // RFC 6238 appendix B (8 digits), last 6 digits.
        $this->assertSame('287082', Totp::codeAt($key, intdiv(59, 30)));
        $this->assertSame('081804', Totp::codeAt($key, intdiv(1111111109, 30)));
        $this->assertSame('005924', Totp::codeAt($key, intdiv(1234567890, 30)));
        $this->assertSame('279037', Totp::codeAt($key, intdiv(2000000000, 30)));
    }

    public function test_totp_verify_accepts_drift_and_refuses_replay_and_junk(): void
    {
        $secret = Totp::base32Encode('12345678901234567890');
        $now = 1234567890;
        $step = intdiv($now, 30);

        $this->assertSame($step, Totp::verify($secret, '005924', null, $now));
        $this->assertSame($step, Totp::verify($secret, '005 924', null, $now));
        $this->assertSame($step, Totp::verify($secret, '005924', null, $now + 30), 'one step of drift');
        $this->assertNull(Totp::verify($secret, '005924', null, $now + 90), 'too old');
        $this->assertNull(Totp::verify($secret, '005924', $step, $now), 'same step twice');
        $this->assertNull(Totp::verify($secret, 'abcdef', null, $now));
        $this->assertNull(Totp::verify($secret, '', null, $now));
    }

    public function test_base32_round_trip(): void
    {
        $bytes = random_bytes(20);
        $this->assertSame($bytes, Totp::base32Decode(Totp::base32Encode($bytes)));
        $this->assertSame(32, strlen(Totp::newSecret()));
    }

    public function test_jwt_round_trip_and_rejections(): void
    {
        [$key, $jwk] = $this->keyPair();
        $now = time();
        $claims = ['iss' => 'https://idp', 'aud' => 'naipay', 'sub' => '7', 'iat' => $now, 'exp' => $now + 300, 'nonce' => 'n-1'];
        $token = Jwt::sign($claims, $key, $jwk['kid']);

        $this->assertSame('7', Jwt::verify($token, [$jwk], 'https://idp', 'naipay', 'n-1')['sub']);

        $this->assertRejected(fn () => Jwt::verify($token, [$jwk], 'https://idp', 'voice', 'n-1'), 'wrong audience');
        $this->assertRejected(fn () => Jwt::verify($token, [$jwk], 'https://other', 'naipay', 'n-1'), 'wrong issuer');
        $this->assertRejected(fn () => Jwt::verify($token, [$jwk], 'https://idp', 'naipay', 'n-2'), 'wrong nonce');
        $this->assertRejected(fn () => Jwt::verify($token, [$jwk], 'https://idp', 'naipay', 'n-1', $now + 400), 'expired');

        [$h, $p, $s] = explode('.', $token);
        $forged = $h.'.'.Jwt::b64(json_encode([...$claims, 'sub' => '1'])).'.'.$s;
        $this->assertRejected(fn () => Jwt::verify($forged, [$jwk], 'https://idp', 'naipay', 'n-1'), 'changed payload');

        $none = Jwt::b64(json_encode(['alg' => 'none', 'kid' => $jwk['kid']])).'.'.$p.'.';
        $this->assertRejected(fn () => Jwt::verify($none, [$jwk], 'https://idp', 'naipay', 'n-1'), 'alg none');

        $hmac = Jwt::b64(json_encode(['alg' => 'HS256', 'kid' => $jwk['kid']])).'.'.$p;
        $hmac .= '.'.Jwt::b64(hash_hmac('sha256', $hmac, $jwk['n'], true));
        $this->assertRejected(fn () => Jwt::verify($hmac, [$jwk], 'https://idp', 'naipay', 'n-1'), 'alg HS256');

        [$otherKey] = $this->keyPair();
        $otherSigned = Jwt::sign($claims, $otherKey, $jwk['kid']);
        $this->assertRejected(fn () => Jwt::verify($otherSigned, [$jwk], 'https://idp', 'naipay', 'n-1'), 'signed by another key');
    }

    private function assertRejected(callable $check, string $why): void
    {
        try {
            $check();
            $this->fail("Accepted a token it should refuse: {$why}");
        } catch (InvalidToken) {
            $this->addToAssertionCount(1);
        }
    }

    private function keyPair(): array
    {
        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        $details = openssl_pkey_get_details($key);

        return [$key, ['kty' => 'RSA', 'kid' => 'k1', 'n' => Jwt::b64($details['rsa']['n']), 'e' => Jwt::b64($details['rsa']['e'])]];
    }
}
