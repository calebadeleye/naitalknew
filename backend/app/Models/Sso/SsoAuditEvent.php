<?php

namespace App\Models\Sso;

use Illuminate\Database\Eloquent\Model;

class SsoAuditEvent extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['user_id', 'email', 'client_id', 'event', 'ip', 'user_agent', 'device', 'details'];

    protected function casts(): array
    {
        return ['details' => 'array', 'created_at' => 'datetime'];
    }
}
