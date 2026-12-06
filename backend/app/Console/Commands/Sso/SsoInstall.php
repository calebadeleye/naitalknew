<?php

namespace App\Console\Commands\Sso;

use App\Models\Sso\SsoClient;
use App\Services\Sso\SigningKey;
use Illuminate\Console\Command;

class SsoInstall extends Command
{
    protected $signature = 'sso:install';

    protected $description = 'Create the NAI TALK sign-in signing key and register the main admin as a client';

    public function handle(SigningKey $key): int
    {
        if ($key->exists()) {
            $this->info('Signing key already exists.');
        } else {
            $key->create();
            $this->info('Signing key created at '.config('sso.key_path').' (mode 0600). Back it up with the server backups.');
        }

        $client = SsoClient::updateOrCreate(
            ['client_id' => config('sso.admin_client_id')],
            ['name' => 'NAI TALK admin', 'secret_hash' => null, 'redirect_uris' => [config('sso.admin_redirect_uri')], 'first_party' => true],
        );

        $this->info("Client {$client->client_id} → ".implode(', ', $client->redirect_uris));

        $greenmail = SsoClient::updateOrCreate(
            ['client_id' => config('sso.greenmail_client_id')],
            ['name' => 'GreenMail', 'secret_hash' => null, 'redirect_uris' => [config('sso.greenmail_redirect_uri')], 'first_party' => true],
        );
        $this->info("Client {$greenmail->client_id} → ".implode(', ', $greenmail->redirect_uris));
        $this->line('Issuer: '.config('sso.issuer'));
        $this->line('Next: php artisan sso:grant you@example.com '.$client->client_id);

        return self::SUCCESS;
    }
}
