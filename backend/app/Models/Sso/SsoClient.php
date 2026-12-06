<?php

namespace App\Models\Sso;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Hash;

class SsoClient extends Model
{
    protected $fillable = ['client_id', 'name', 'secret_hash', 'redirect_uris', 'backchannel_logout_uri', 'first_party'];

    protected $hidden = ['secret_hash'];

    protected function casts(): array
    {
        return ['redirect_uris' => 'array', 'first_party' => 'boolean'];
    }

    public function isPublic(): bool
    {
        return $this->secret_hash === null;
    }

    /** Exact string match only: no prefixes, wildcards or added query strings. */
    public function allowsRedirect(string $uri): bool
    {
        return in_array($uri, $this->redirect_uris ?? [], true);
    }

    public function secretMatches(?string $secret): bool
    {
        return $this->secret_hash !== null && is_string($secret) && $secret !== '' && Hash::check($secret, $this->secret_hash);
    }
}
