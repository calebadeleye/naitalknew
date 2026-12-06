<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Sso\SsoAuditEvent;
use App\Services\Sso\FirstPartyClient;
use App\Services\Sso\IdentityProvider;
use App\Services\Sso\InvalidToken;
use App\Services\Sso\SsoAudit;
use App\Services\Sso\SsoError;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The main admin (/admin) as the first NAI TALK sign-in client. The browser
 * brings back the one-time code plus its PKCE verifier and nonce; this
 * swaps the code, checks the ID token exactly like an outside service
 * would, and only then issues a 12-hour admin token.
 */
class AdminSsoController extends Controller
{
    public function __construct(private readonly IdentityProvider $idp, private readonly SsoAudit $audit, private readonly FirstPartyClient $firstParty)
    {
    }

    public function config(): JsonResponse
    {
        return response()->json([
            'authorize_url' => config('sso.issuer').'/authorize',
            'client_id' => config('sso.admin_client_id'),
            'redirect_uri' => config('sso.admin_redirect_uri'),
            'local_login' => config('sso.local_admin_login'),
        ]);
    }

    public function signIn(Request $request): JsonResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:200'],
            'code_verifier' => ['required', 'string', 'max:200'],
            'nonce' => ['required', 'string', 'max:255'],
        ]);

        try {
            ['user' => $user, 'claims' => $claims] = $this->firstParty->signIn(
                (string) config('sso.admin_client_id'), (string) config('sso.admin_redirect_uri'),
                $data['code'], $data['code_verifier'], $data['nonce'], $request,
            );
        } catch (SsoError|InvalidToken) {
            return response()->json(['message' => 'Sign-in did not complete. Please try again.'], 422);
        }

        $client = $this->idp->client(config('sso.admin_client_id'));

        if (! $user->isAdmin()) {
            $this->audit->record('service_refused', $request, $user, $client->client_id, ['reason' => 'not an admin here']);

            return response()->json(['message' => 'This account is not an admin here.'], 403);
        }

        $token = $user->createToken('admin-sso:'.$claims['sid'], ['*'], now()->addHours((int) config('sso.admin_token_hours')));
        $this->audit->record('service_signin', $request, $user, $client->client_id, ['sid' => $claims['sid']]);

        return response()->json(['token' => $token->plainTextToken, 'user' => $user]);
    }

    /** Recent sign-in activity, for the admin's own security page. */
    public function audit(Request $request): JsonResponse
    {
        return response()->json(['data' => SsoAuditEvent::latest('id')->limit(200)->get()]);
    }
}
