<?php

namespace App\Console\Commands\Sso;

use App\Models\User;
use App\Services\Sso\IdentityProvider;
use App\Services\Sso\Ntfy;
use App\Services\Sso\SsoAudit;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/** Lost phone and no recovery codes: run on the server, which needs SSH, so it stays the last resort. */
class SsoResetTotp extends Command
{
    protected $signature = 'sso:reset-totp {email}';

    protected $description = 'Remove a person\'s authenticator app and recovery codes and sign them out everywhere';

    public function handle(IdentityProvider $idp, SsoAudit $audit, Ntfy $ntfy): int
    {
        $user = User::where('email', $this->argument('email'))->first();

        if (! $user) {
            $this->error('No user with that email.');

            return self::FAILURE;
        }

        if (! $this->confirm("Remove the authenticator for {$user->email} and sign them out everywhere?")) {
            return self::FAILURE;
        }

        $user->forceFill(['totp_secret' => null, 'totp_confirmed_at' => null, 'totp_last_step' => null])->save();
        DB::table('sso_recovery_codes')->where('user_id', $user->id)->delete();
        $idp->signOutEverywhere($user, null, 'authenticator reset from the server');
        $audit->record('totp_reset', null, $user, null, ['by' => 'cli']);
        $ntfy->send('NAI TALK authenticator removed', "The authenticator for {$user->email} was removed from the server command line.");
        $this->info('Done. They set up a new authenticator at their next sign-in (password + email code).');

        return self::SUCCESS;
    }
}
