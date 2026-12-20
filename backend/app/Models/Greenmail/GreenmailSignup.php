<?php

namespace App\Models\Greenmail;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Someone who signed up through a sign-up form: waiting to confirm, confirmed, or unsubscribed. */
class GreenmailSignup extends Model
{
    protected $fillable = ['form_id', 'email', 'name', 'token_hash', 'ip', 'requested_at', 'confirmed_at', 'unsubscribed_at'];

    protected $hidden = ['token_hash', 'ip'];

    protected function casts(): array
    {
        return ['requested_at' => 'datetime', 'confirmed_at' => 'datetime', 'unsubscribed_at' => 'datetime'];
    }

    public function form(): BelongsTo
    {
        return $this->belongsTo(GreenmailSignupForm::class, 'form_id');
    }

    /** For the "leave this list" link: unguessable without the app key, and it doesn't expire. */
    public function unsubscribeToken(): string
    {
        return $this->id.'.'.substr(hash_hmac('sha256', 'gm-signup-unsub|'.$this->id.'|'.$this->email, (string) config('app.key')), 0, 32);
    }
}
