<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Requests\Auth\RegisterRequest;
use App\Models\Client;
use App\Models\TermsAcceptance;
use App\Models\User;
use App\Notifications\NaiTalkPasswordReset;
use App\Services\Clients\ClientActivityLogger;
use App\Services\Sso\Ntfy;
use App\Services\Sso\SsoAudit;
use App\Services\Sso\Totp;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function register(RegisterRequest $request)
    {
        $payload = $request->validated();

        $user = User::query()->create([
            'name' => $payload['name'],
            'email' => $payload['email'],
            'password' => $payload['password'],
            'phone' => $payload['phone'] ?? null,
            'role' => 'client',
            'account_status' => 'pending_verification',
        ]);

        $client = Client::query()->create([
            'user_id' => $user->id,
            'client_code' => 'CLT-'.now()->format('Ymd').'-'.Str::upper(Str::random(6)),
            'company_name' => $payload['company_name'] ?? null,
            'account_type' => 'registered_user',
            'client_status' => 'active',
            'status' => 'active',
            'billing_email' => $user->email,
            'billing_phone' => $user->phone,
            'billing_address' => $payload['billing_address'] ?? null,
            'last_activity_at' => now(),
        ]);

        TermsAcceptance::record($request, $user, $client, 'register');

        $user->sendEmailVerificationNotification();

        return response()->json([
            'token' => $user->createToken('react-client')->plainTextToken,
            'user' => $user->load('client'),
            'client' => $client,
            'message' => 'Your account has been created successfully. Please check your email to verify your account.',
        ], 201);
    }

    public function login(LoginRequest $request, ClientActivityLogger $activityLogger)
    {
        $credentials = $request->validated();

        $user = User::query()->where('email', $credentials['email'])->first();

        if (! $user || ! Hash::check($credentials['password'], $user->password)) {
            if ($user?->isAdmin()) {
                app(SsoAudit::class)->record('breakglass_failed', $request, $user, config('sso.admin_client_id'));
            }

            throw ValidationException::withMessages([
                'email' => ['The provided credentials are incorrect.'],
            ]);
        }

        if ($user->isAdmin()) {
            $this->checkBreakGlass($request, $user, $credentials['totp_code'] ?? null);
        }

        $user->forceFill([
            'last_login_at' => now(),
            'last_login_ip' => $request->ip(),
            'last_login_user_agent' => $request->userAgent(),
        ])->save();
        $user->client?->forceFill(['last_activity_at' => now()])->save();

        if ($user->client) {
            $activityLogger->log($user->client, 'login', 'Successful login', $request);
        }

        // Admin tokens end after 12 hours; client tokens keep their current behaviour.
        $expiresAt = $user->isAdmin() ? now()->addHours((int) config('sso.admin_token_hours')) : null;

        return response()->json([
            'token' => $user->createToken($user->isAdmin() ? 'admin-breakglass' : ($credentials['device_name'] ?? 'react-client'), ['*'], $expiresAt)->plainTextToken,
            'user' => $user,
        ]);
    }

    /**
     * Admins normally sign in through NAI TALK sign-in. This password sign-in is the
     * break-glass fallback: ADMIN_LOCAL_LOGIN=on|allowlist|off, an authenticator code once
     * one is set up, and every use audited and pushed to the owner's phone.
     */
    private function checkBreakGlass(Request $request, User $user, ?string $totpCode): void
    {
        $audit = app(SsoAudit::class);
        $clientId = config('sso.admin_client_id');
        $mode = config('sso.local_admin_login');
        $allowed = $mode === 'on' || ($mode === 'allowlist' && in_array($request->ip(), config('sso.local_admin_ips'), true));

        if (! $allowed) {
            $audit->record('breakglass_refused', $request, $user, $clientId, ['mode' => $mode]);

            throw ValidationException::withMessages(['email' => ['Admins sign in with NAI TALK sign-in.']])->status(403);
        }

        if ($user->hasTotp()) {
            $step = is_string($totpCode) ? Totp::verify($user->totp_secret, $totpCode, $user->totp_last_step, now()->getTimestamp()) : null;

            if ($step === null) {
                $audit->record('breakglass_failed', $request, $user, $clientId, ['reason' => $totpCode ? 'wrong code' : 'code missing']);

                throw ValidationException::withMessages(['totp_code' => ['Enter the code from your authenticator app.']]);
            }

            $user->forceFill(['totp_last_step' => $step])->save();
        }

        $audit->record('breakglass_used', $request, $user, $clientId, ['mode' => $mode, 'totp' => $user->hasTotp()]);
        app(Ntfy::class)->send('NAI TALK admin password sign-in', "{$user->email} signed in to the admin with the break-glass password login from {$request->ip()}.", 'high', 'warning');
    }

    public function forgotPassword(Request $request)
    {
        $payload = $request->validate([
            'email' => ['required', 'email'],
        ]);

        $user = User::query()->where('email', $payload['email'])->first();
        $token = null;
        $resetUrl = null;

        if ($user) {
            $token = Str::random(64);
            DB::table('password_reset_tokens')->updateOrInsert(
                ['email' => $user->email],
                [
                    'token' => Hash::make($token),
                    'created_at' => now(),
                ]
            );

            $isAdmin = in_array($user->role, ['super_admin', 'admin_staff'], true);
            $resetPath = $isAdmin
                ? '/admin?reset_email='.urlencode($user->email).'&reset_token='.$token
                : '/client/reset-password?email='.urlencode($user->email).'&token='.$token;
            $resetUrl = rtrim(config('app.frontend_url'), '/').$resetPath;

            $user->notify(new NaiTalkPasswordReset($resetUrl));
        }

        return response()->json([
            'message' => 'If this email exists, a password reset link has been sent to it.',
            'reset_token' => config('app.debug') ? $token : null,
            'reset_url' => config('app.debug') ? $resetUrl : null,
        ]);
    }

    public function resetPassword(Request $request)
    {
        $payload = $request->validate([
            'email' => ['required', 'email'],
            'token' => ['required', 'string'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        $reset = DB::table('password_reset_tokens')->where('email', $payload['email'])->first();

        if (! $reset || ! Hash::check($payload['token'], $reset->token)) {
            throw ValidationException::withMessages([
                'email' => ['The reset token is invalid or has expired.'],
            ]);
        }

        if ($reset->created_at && now()->diffInMinutes($reset->created_at) > 60) {
            DB::table('password_reset_tokens')->where('email', $payload['email'])->delete();
            throw ValidationException::withMessages([
                'email' => ['The reset token is invalid or has expired.'],
            ]);
        }

        User::query()
            ->where('email', $payload['email'])
            ->firstOrFail()
            ->forceFill(['password' => $payload['password']])
            ->save();

        DB::table('password_reset_tokens')->where('email', $payload['email'])->delete();

        return response()->json(['message' => 'Password reset successfully. You can now sign in.']);
    }

    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()?->delete();

        return response()->json(['message' => 'Logged out.']);
    }

    public function me(Request $request)
    {
        return response()->json([
            'user' => $request->user()->load('client'),
        ]);
    }

    public function resendVerification(Request $request)
    {
        $user = $request->user();

        if ($user->hasVerifiedEmail()) {
            return response()->json(['message' => 'Your email is already verified.']);
        }

        $user->sendEmailVerificationNotification();

        return response()->json(['message' => 'Verification code sent. Please check your inbox.']);
    }

    public function verifyCode(Request $request)
    {
        $payload = $request->validate([
            'code' => ['required', 'string'],
        ]);

        $user = $request->user();

        if ($user->hasVerifiedEmail()) {
            return response()->json(['message' => 'Your email is already verified.']);
        }

        if (! $user->verification_code || ! $user->verification_code_expires_at || $user->verification_code_expires_at->isPast()) {
            throw ValidationException::withMessages([
                'code' => ['This verification code has expired. Please request a new one.'],
            ]);
        }

        if (! Hash::check($payload['code'], $user->verification_code)) {
            throw ValidationException::withMessages([
                'code' => ['That verification code is incorrect.'],
            ]);
        }

        $user->markEmailAsVerified();
        $user->forceFill([
            'account_status' => 'active',
            'verification_code' => null,
            'verification_code_expires_at' => null,
        ])->save();

        return response()->json(['message' => 'Your email has been verified successfully. Your NAI TALK account is now active.']);
    }
}
