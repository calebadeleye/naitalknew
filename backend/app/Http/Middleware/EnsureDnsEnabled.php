<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Hides every self-service DNS route until DNS_ENABLED is turned on. */
class EnsureDnsEnabled
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless((bool) config('dns.enabled'), 404);

        return $next($request);
    }
}
