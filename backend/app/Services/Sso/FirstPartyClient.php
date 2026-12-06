<?php

namespace App\Services\Sso;

use App\Models\User;
use Illuminate\Http\Request;

/**
 * For services inside this app (the admin, GreenMail): swap the one-time code
 * and check the ID token exactly as an outside service would (signature,
 * issuer, audience, expiry, nonce, and that a second factor was used).
 */
class FirstPartyClient
{
    public function __construct(private readonly IdentityProvider $idp)
    {
    }

    /**
     * @return array{user: User, claims: array}
     *
     * @throws SsoError|InvalidToken
     */
    public function signIn(string $clientId, string $redirectUri, string $code, string $verifier, string $nonce, Request $request): array
    {
        $client = $this->idp->client($clientId);

        if (! $client) {
            throw new SsoError('invalid_client', 'NAI TALK sign-in is not set up on this server yet.');
        }

        $result = $this->idp->redeemCode($client, $code, $redirectUri, $verifier, $request);
        $claims = Jwt::verify($result['id_token'], $this->idp->jwks()['keys'], (string) config('sso.issuer'), $client->client_id, $nonce);

        if ((string) $result['user']->id !== $claims['sub'] || ! in_array('otp', (array) ($claims['amr'] ?? []), true)) {
            throw new InvalidToken('Token does not match.');
        }

        return ['user' => $result['user'], 'claims' => $claims];
    }
}
