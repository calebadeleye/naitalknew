<?php

namespace App\Services\Greenmail;

use App\Services\Sso\Ntfy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Throwable;

/**
 * A phone push when one mailbox keeps getting "Server error" in Green Mail
 * (3 in 15 minutes), at most once every 6 hours per mailbox, so the team
 * hears about it before the client does.
 */
class ErrorAlert
{
    public const THRESHOLD = 3;

    public function __construct(private readonly Ntfy $ntfy)
    {
    }

    public function record(Throwable $e, ?Request $request): void
    {
        if (! $request || ! Str::startsWith($request->path(), 'api/v1/greenmail/')) {
            return;
        }
        $mailbox = $request->attributes->get('greenmail_session')?->email;
        if (! $mailbox) {
            return;
        }

        $key = 'greenmail-errors:'.sha1(strtolower($mailbox));
        Cache::add($key, 0, now()->addMinutes(15));
        $count = (int) Cache::increment($key);

        if ($count >= self::THRESHOLD && Cache::add($key.':alerted', true, now()->addHours(6))) {
            $this->ntfy->send(
                "Green Mail errors for {$mailbox}",
                "{$count} Server errors in 15 minutes on {$request->method()} /{$request->path()}. Last: ".class_basename($e).': '.Str::limit($e->getMessage(), 160),
                'high',
                'warning',
            );
        }
    }
}
