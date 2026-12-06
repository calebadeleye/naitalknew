<?php

namespace App\Models\Sso;

use Illuminate\Database\Eloquent\Model;

/** Which services a person may sign in to. Signing in alone grants nothing. */
class SsoGrant extends Model
{
    protected $fillable = ['user_id', 'client_id', 'granted_by'];
}
