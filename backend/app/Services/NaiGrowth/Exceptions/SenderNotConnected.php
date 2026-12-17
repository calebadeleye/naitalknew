<?php

namespace App\Services\NaiGrowth\Exceptions;

use RuntimeException;

/** The sending mailbox has no (working) password: nothing can go out until an admin reconnects it. */
class SenderNotConnected extends RuntimeException
{
}
