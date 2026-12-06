<?php

namespace App\Services\Sso;

/** An OAuth error with its standard code (invalid_grant, invalid_client, ...). */
class SsoError extends \RuntimeException
{
    public function __construct(public readonly string $error, string $message)
    {
        parent::__construct($message);
    }
}
