<?php

namespace App\Console\Commands\Sso;

use App\Models\Sso\SsoClient;
use App\Models\Sso\SsoGrant as Grant;
use App\Models\User;
use App\Services\Sso\SsoAudit;
use Illuminate\Console\Command;

class SsoGrant extends Command
{
    protected $signature = 'sso:grant {email} {client_id} {--revoke : take the grant away}';

    protected $description = 'Allow (or with --revoke, stop) a person signing in to one service with NAI TALK sign-in';

    public function handle(SsoAudit $audit): int
    {
        $user = User::where('email', $this->argument('email'))->first();
        $client = SsoClient::where('client_id', $this->argument('client_id'))->first();

        if (! $user || ! $client) {
            $this->error(! $user ? 'No user with that email.' : 'No such client. See sso:client.');

            return self::FAILURE;
        }

        if ($this->option('revoke')) {
            Grant::where('user_id', $user->id)->where('client_id', $client->client_id)->delete();
            $audit->record('grant_revoked', null, $user, $client->client_id, ['by' => 'cli']);
            $this->info("{$user->email} can no longer sign in to {$client->name}. Existing sessions there end within their own lifetime; use sso:sign-out-everywhere to end them now.");

            return self::SUCCESS;
        }

        Grant::firstOrCreate(['user_id' => $user->id, 'client_id' => $client->client_id], ['granted_by' => 'cli']);
        $audit->record('grant_added', null, $user, $client->client_id, ['by' => 'cli']);
        $this->info("{$user->email} may sign in to {$client->name}.".($user->hasTotp() ? '' : ' They will set up an authenticator app at their first sign-in.'));

        return self::SUCCESS;
    }
}
