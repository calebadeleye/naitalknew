<?php

namespace App\Console\Commands\Sso;

use App\Models\User;
use App\Services\Sso\IdentityProvider;
use Illuminate\Console\Command;

class SsoSignOutEverywhere extends Command
{
    protected $signature = 'sso:sign-out-everywhere {email}';

    protected $description = 'End every NAI TALK sign-in session and service session for one person';

    public function handle(IdentityProvider $idp): int
    {
        $user = User::where('email', $this->argument('email'))->first();

        if (! $user) {
            $this->error('No user with that email.');

            return self::FAILURE;
        }

        $count = $idp->signOutEverywhere($user, null, 'from the server command line');
        $this->info("Signed out: {$count} sign-in session(s), plus every service.");

        return self::SUCCESS;
    }
}
