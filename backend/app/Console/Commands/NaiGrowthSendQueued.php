<?php

namespace App\Console\Commands;

use App\Services\NaiGrowth\NaiGrowthOutbox;
use Illuminate\Console\Command;

/** Every minute: send approved NaiGrowth emails that were queued, at the safe pace. */
class NaiGrowthSendQueued extends Command
{
    protected $signature = 'naigrowth:send-queued';

    protected $description = 'Send queued NaiGrowth outreach emails within the safe sending pace';

    public function handle(NaiGrowthOutbox $outbox): int
    {
        $this->info('NaiGrowth emails sent: '.$outbox->sendQueued());

        return self::SUCCESS;
    }
}
