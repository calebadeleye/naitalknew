<?php

namespace App\Http\Controllers\Sso;

use App\Http\Controllers\Controller;
use App\Services\Sso\IdentityProvider;
use App\Services\Sso\SsoAudit;
use App\Services\Sso\SsoError;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Machine endpoints: discovery, signing keys and the code → ID token swap. */
class OidcController extends Controller
{
    public function __construct(private readonly IdentityProvider $idp, private readonly SsoAudit $audit)
    {
    }

    public function discovery(): JsonResponse
    {
        $issuer = config('sso.issuer');

        return response()->json([
            'issuer' => $issuer,
            'authorization_endpoint' => $issuer.'/authorize',
            'token_endpoint' => $issuer.'/token',
            'jwks_uri' => $issuer.'/jwks',
            'end_session_endpoint' => $issuer.'/logout',
            'response_types_supported' => ['code'],
            'grant_types_supported' => ['authorization_code'],
            'subject_types_supported' => ['public'],
            'id_token_signing_alg_values_supported' => ['RS256'],
            'scopes_supported' => ['openid', 'email', 'profile'],
            'token_endpoint_auth_methods_supported' => ['client_secret_basic', 'client_secret_post', 'none'],
            'code_challenge_methods_supported' => ['S256'],
            'claims_supported' => ['iss', 'sub', 'aud', 'exp', 'iat', 'auth_time', 'nonce', 'sid', 'amr', 'email', 'name'],
            'backchannel_logout_supported' => true,
            'backchannel_logout_session_supported' => true,
        ])->header('Cache-Control', 'public, max-age=300');
    }

    public function jwks(): JsonResponse
    {
        return response()->json($this->idp->jwks())->header('Cache-Control', 'public, max-age=300');
    }

    public function token(Request $request): JsonResponse
    {
        [$clientId, $secret] = $this->clientCredentials($request);
        $client = $this->idp->client($clientId);

        if (! $client || ($client->isPublic() ? $secret !== null : ! $client->secretMatches($secret))) {
            $this->audit->record('token_refused', $request, null, $clientId, ['reason' => 'client authentication failed']);

            return $this->error('invalid_client', 'Client authentication failed.', 401);
        }

        if ($request->input('grant_type') !== 'authorization_code') {
            return $this->error('unsupported_grant_type', 'Only authorization_code is supported.');
        }

        try {
            $result = $this->idp->redeemCode(
                $client,
                (string) $request->input('code', ''),
                (string) $request->input('redirect_uri', ''),
                (string) $request->input('code_verifier', ''),
                $request,
            );
        } catch (SsoError $e) {
            return $this->error($e->error, $e->getMessage());
        }

        return response()->json([
            'token_type' => 'Bearer',
            'id_token' => $result['id_token'],
            'expires_in' => $result['expires_in'],
        ])->header('Cache-Control', 'no-store')->header('Pragma', 'no-cache');
    }

    /** @return array{0: ?string, 1: ?string} */
    private function clientCredentials(Request $request): array
    {
        $header = (string) $request->header('Authorization', '');

        if (str_starts_with($header, 'Basic ')) {
            $decoded = base64_decode(substr($header, 6), true) ?: '';
            [$id, $secret] = array_pad(explode(':', $decoded, 2), 2, null);

            return [urldecode((string) $id), $secret === null ? null : urldecode($secret)];
        }

        $secret = $request->input('client_secret');

        return [$request->input('client_id'), is_string($secret) && $secret !== '' ? $secret : null];
    }

    private function error(string $code, string $description, int $status = 400): JsonResponse
    {
        return response()->json(['error' => $code, 'error_description' => $description], $status)->header('Cache-Control', 'no-store');
    }
}
