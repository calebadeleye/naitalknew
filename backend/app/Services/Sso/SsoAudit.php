<?php

namespace App\Services\Sso;

use App\Models\Sso\SsoAuditEvent;
use App\Models\User;
use Illuminate\Http\Request;

class SsoAudit
{
    public function record(string $event, ?Request $request = null, ?User $user = null, ?string $clientId = null, array $details = [], ?string $email = null): SsoAuditEvent
    {
        return SsoAuditEvent::create([
            'user_id' => $user?->id,
            'email' => $email ?? $user?->email,
            'client_id' => $clientId,
            'event' => $event,
            'ip' => $request?->ip(),
            'user_agent' => $request ? mb_substr((string) $request->userAgent(), 0, 512) : null,
            'device' => $request ? substr((string) DeviceCookie::hash($request), 0, 16) ?: null : null,
            'details' => $details ?: null,
        ]);
    }
}
