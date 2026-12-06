<?php

namespace App\Http\Controllers\Api\Greenmail;

use App\Http\Controllers\Controller;
use App\Models\Greenmail\GreenmailSession;
use App\Services\Greenmail\Exceptions\MailAuthenticationFailed;
use App\Services\Greenmail\Exceptions\MailServerUnavailable;
use App\Services\Greenmail\GreenmailSessions;
use App\Services\Sso\FirstPartyClient;
use App\Services\Sso\InvalidToken;
use App\Services\Sso\SsoAudit;
use App\Services\Sso\SsoError;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

/**
 * GreenMail with NAI TALK sign-in.
 *
 * Link: someone signed in to a mailbox with its own password confirms with
 * NAI TALK sign-in; the mailbox is then linked to that person.
 * Sign in: NAI TALK sign-in opens every mailbox linked to that person, and
 * nothing else. A mailbox whose password changed elsewhere drops its link
 * and must be linked again.
 */
class SsoController extends Controller
{
    public function __construct(
        private readonly FirstPartyClient $firstParty,
        private readonly GreenmailSessions $sessions,
        private readonly SsoAudit $audit,
    ) {
    }

    public function config(): JsonResponse
    {
        return response()->json([
            'authorize_url' => config('sso.issuer').'/authorize',
            'client_id' => config('sso.greenmail_client_id'),
            'redirect_uri' => config('sso.greenmail_redirect_uri'),
        ]);
    }

    /** Open every linked mailbox. */
    public function signIn(Request $request): JsonResponse
    {
        $sso = $this->ssoUser($request);

        if ($sso instanceof JsonResponse) {
            return $sso;
        }

        ['user' => $user, 'claims' => $claims] = $sso;
        $accounts = [];
        $relink = [];

        foreach (DB::table('greenmail_sso_links')->where('user_id', $user->id)->orderBy('mailbox')->get() as $link) {
            try {
                ['token' => $token, 'session' => $session] = $this->sessions->signIn($link->mailbox, Crypt::decryptString($link->password_encrypted), $request);
            } catch (MailAuthenticationFailed) {
                DB::table('greenmail_sso_links')->where('id', $link->id)->delete();
                $this->audit->record('greenmail_link_broken', $request, $user, 'greenmail', ['mailbox' => $link->mailbox]);
                $relink[] = $link->mailbox;

                continue;
            } catch (MailServerUnavailable) {
                return response()->json(['message' => 'The mail server is not responding. Please try again in a moment.'], 503);
            }

            $session->forceFill(['sso_user_id' => $user->id, 'sso_session_id' => $claims['sid']])->save();
            DB::table('greenmail_sso_links')->where('id', $link->id)->update(['last_used_at' => now()]);
            $accounts[] = ['email' => $session->email, 'token' => $token, 'expires_at' => $session->expires_at->toIso8601String()];
        }

        $this->audit->record('service_signin', $request, $user, 'greenmail', ['sid' => $claims['sid'], 'mailboxes' => count($accounts)]);

        return response()->json(['accounts' => $accounts, 'relink' => $relink]);
    }

    /** Link the mailbox this request is signed in to (with its own password) to the person's NAI TALK sign-in. */
    public function link(Request $request): JsonResponse
    {
        /** @var GreenmailSession $session */
        $session = $request->attributes->get('greenmail_session');

        if ($session->sso_user_id !== null) {
            return response()->json(['message' => 'Sign in to this mailbox with its password to link it.'], 422);
        }

        $sso = $this->ssoUser($request);

        if ($sso instanceof JsonResponse) {
            return $sso;
        }

        $user = $sso['user'];
        DB::table('greenmail_sso_links')->updateOrInsert(
            ['user_id' => $user->id, 'mailbox' => $session->email],
            ['password_encrypted' => $session->password_encrypted, 'updated_at' => now(), 'created_at' => now()],
        );
        $this->audit->record('greenmail_linked', $request, $user, 'greenmail', ['mailbox' => $session->email]);

        return response()->json(['message' => "{$session->email} now opens with NAI TALK sign-in.", 'linked_to' => $user->email]);
    }

    /** Remove every NAI TALK link to this mailbox. */
    public function unlink(Request $request): JsonResponse
    {
        $session = $request->attributes->get('greenmail_session');
        $removed = DB::table('greenmail_sso_links')->where('mailbox', $session->email)->delete();
        $this->audit->record('greenmail_unlinked', $request, null, 'greenmail', ['mailbox' => $session->email, 'links' => $removed]);

        return response()->json(['message' => $removed ? 'This mailbox no longer opens with NAI TALK sign-in.' : 'This mailbox was not linked.']);
    }

    /** @return array{user: \App\Models\User, claims: array}|JsonResponse */
    private function ssoUser(Request $request): array|JsonResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:200'],
            'code_verifier' => ['required', 'string', 'max:200'],
            'nonce' => ['required', 'string', 'max:255'],
        ]);

        try {
            return $this->firstParty->signIn(
                (string) config('sso.greenmail_client_id'), (string) config('sso.greenmail_redirect_uri'),
                $data['code'], $data['code_verifier'], $data['nonce'], $request,
            );
        } catch (SsoError|InvalidToken) {
            return response()->json(['message' => 'NAI TALK sign-in did not complete. Please try again.'], 422);
        }
    }
}
