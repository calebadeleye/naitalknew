<?php

namespace App\Services\Sso;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Phone push through the same ntfy topic the server watchdogs use.
 * The topic URL is a secret: it is never logged.
 */
class Ntfy
{
    public function send(string $title, string $message, string $priority = 'high', string $tags = 'lock'): void
    {
        $url = config('services.ntfy.url');

        if (! $url) {
            return;
        }

        try {
            $request = Http::timeout(4)->withHeaders(['Title' => $title, 'Priority' => $priority, 'Tags' => $tags]);

            if ($token = config('services.ntfy.token')) {
                $request = $request->withToken($token);
            }

            $request->withBody($message, 'text/plain')->post($url);
        } catch (\Throwable $e) {
            Log::warning('ntfy push failed: '.$e::class);
        }
    }
}
