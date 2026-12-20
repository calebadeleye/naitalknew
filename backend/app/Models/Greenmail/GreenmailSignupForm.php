<?php

namespace App\Models\Greenmail;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;

/**
 * A sign-up form for one contact group, to put on the mailbox's own website.
 * The key is public (it is in the form's address); the secret is for a
 * website's own server, which may then pass on the visitor's IP address.
 */
class GreenmailSignupForm extends Model
{
    protected $fillable = ['owner_email', 'group_id', 'key', 'secret_encrypted', 'title', 'redirect_url', 'allowed_origins', 'server_only'];

    protected $hidden = ['owner_email', 'secret_encrypted'];

    protected function casts(): array
    {
        return ['server_only' => 'boolean'];
    }

    public static function newKey(): string
    {
        return 'gmf_'.Str::lower(Str::random(24));
    }

    public static function newSecret(): string
    {
        return 'gms_'.Str::random(40);
    }

    public function secret(): string
    {
        return Crypt::decryptString($this->secret_encrypted);
    }

    public function secretMatches(?string $given): bool
    {
        return is_string($given) && $given !== '' && hash_equals($this->secret(), $given);
    }

    /** @return array<int, string> origins like https://www.example.com; empty means any */
    public function origins(): array
    {
        return array_values(array_filter(array_map(
            fn (string $origin) => rtrim(strtolower(trim($origin)), '/'),
            preg_split('/[\s,]+/', (string) $this->allowed_origins) ?: []
        )));
    }

    public function group(): BelongsTo
    {
        return $this->belongsTo(GreenmailContactGroup::class, 'group_id');
    }

    public function signups(): HasMany
    {
        return $this->hasMany(GreenmailSignup::class, 'form_id');
    }
}
