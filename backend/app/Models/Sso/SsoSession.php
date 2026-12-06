<?php

namespace App\Models\Sso;

use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One signed-in browser at the NAI TALK sign-in page. Revoking it signs that browser out everywhere. */
class SsoSession extends Model
{
    use HasUuids;

    protected $fillable = ['user_id', 'device_hash', 'ip', 'user_agent', 'last_seen_at', 'expires_at', 'revoked_at'];

    protected function casts(): array
    {
        return ['last_seen_at' => 'datetime', 'expires_at' => 'datetime', 'revoked_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isActive(): bool
    {
        $idle = (int) config('sso.session_idle_minutes');

        return $this->revoked_at === null
            && $this->expires_at->isFuture()
            && ($this->last_seen_at === null || $this->last_seen_at->gt(now()->subMinutes($idle)));
    }
}
