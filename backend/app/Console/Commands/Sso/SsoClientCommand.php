<?php

namespace App\Console\Commands\Sso;

use App\Models\Sso\SsoClient;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class SsoClientCommand extends Command
{
    protected $signature = 'sso:client {client_id : short id, e.g. naipay}
        {--name= : name shown on the sign-in page}
        {--redirect=* : exact redirect URI (repeat for more)}
        {--backchannel= : back-channel logout URI}
        {--public : browser app with no secret (PKCE only)}
        {--rotate-secret : make a new secret for an existing client}';

    protected $description = 'Register or update a service that signs in with NAI TALK sign-in (prints its secret once)';

    public function handle(): int
    {
        $id = (string) $this->argument('client_id');

        if (! preg_match('/^[a-z0-9][a-z0-9\-]{1,62}$/', $id)) {
            $this->error('client_id: lowercase letters, digits and dashes only.');

            return self::FAILURE;
        }

        $redirects = $this->option('redirect');
        foreach ($redirects as $uri) {
            $host = parse_url($uri, PHP_URL_HOST);
            $local = in_array($host, ['localhost', '127.0.0.1'], true);
            if (! filter_var($uri, FILTER_VALIDATE_URL) || parse_url($uri, PHP_URL_FRAGMENT) !== null || (! $local && parse_url($uri, PHP_URL_SCHEME) !== 'https')) {
                $this->error("Not an allowed redirect URI: {$uri} (https only, no #fragment; http only for localhost).");

                return self::FAILURE;
            }
            if ($local && app()->environment('production')) {
                $this->error('localhost redirect URIs are refused in production.');

                return self::FAILURE;
            }
        }

        $client = SsoClient::firstOrNew(['client_id' => $id]);
        $isNew = ! $client->exists;

        if ($isNew && ! $redirects) {
            $this->error('A new client needs at least one --redirect.');

            return self::FAILURE;
        }

        $client->name = $this->option('name') ?: ($client->name ?? $id);
        if ($redirects) {
            $client->redirect_uris = array_values(array_unique($redirects));
        }
        if ($this->option('backchannel') !== null) {
            $client->backchannel_logout_uri = $this->option('backchannel') ?: null;
        }

        $secret = null;
        if ($this->option('public')) {
            $client->secret_hash = null;
        } elseif ($isNew || $this->option('rotate-secret')) {
            $secret = Str::random(48);
            $client->secret_hash = Hash::make($secret);
        }

        $client->save();
        $this->info(($isNew ? 'Registered ' : 'Updated ').$client->client_id.' → '.implode(', ', $client->redirect_uris));

        if ($secret) {
            $this->warn('Client secret (shown once; put it only in that service\'s .env):');
            $this->line($secret);
        }

        return self::SUCCESS;
    }
}
