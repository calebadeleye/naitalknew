<?php

namespace App\Services\NaiGrowth;

use App\Models\Greenmail\GreenmailCampaignRecipient;
use App\Models\NaiGrowthEmailDraft;
use Illuminate\Support\Carbon;

/**
 * Decides when an approved NaiGrowth email may go out, so outreach never
 * looks like a spam burst and never pushes the mailbox past the mail server's
 * limit:
 *
 * - at most send_per_hour in any 60 minutes and send_per_day in any 24 hours;
 * - at least send_min_gap_seconds between two emails;
 * - only during send_hours (Lagos time), when a person would be writing;
 * - together with the mailbox's own GreenMail campaign sends, never past
 *   GreenMail's hourly campaign limit (itself set below the server's cap);
 * - emails already queued go first, in the order they were approved.
 */
class NaiGrowthSendPacer
{
    /** null when an email may go out now, otherwise why it has to wait. */
    public function reasonToWait(string $senderEmail, bool $isQueuedItem = false): ?string
    {
        $config = config('services.naigrowth');
        [$from, $until] = $config['send_hours'];
        $local = now()->setTimezone($config['send_timezone']);

        if ($local->hour < $from || $local->hour >= $until) {
            return sprintf('outside sending hours (%02d:00–%02d:00 Lagos time)', $from, $until);
        }

        if (! $isQueuedItem && NaiGrowthEmailDraft::query()->where('status', 'queued')->exists()) {
            return 'earlier approved emails are still waiting';
        }

        $sent = NaiGrowthEmailDraft::query()->where('status', 'sent');

        if ((clone $sent)->where('sent_at', '>', now()->subDay())->count() >= $config['send_per_day']) {
            return "the daily limit of {$config['send_per_day']} is reached";
        }

        $lastHour = (clone $sent)->where('sent_at', '>', now()->subHour())->count();

        if ($lastHour >= $config['send_per_hour']) {
            return "the hourly limit of {$config['send_per_hour']} is reached";
        }

        $last = (clone $sent)->max('sent_at');

        if ($last && Carbon::parse($last)->gt(now()->subSeconds($config['send_min_gap_seconds']))) {
            return 'emails go out at least '.$config['send_min_gap_seconds'].' seconds apart';
        }

        $campaignLastHour = GreenmailCampaignRecipient::query()
            ->where('status', 'sent')
            ->where('sent_at', '>', now()->subHour())
            ->whereHas('campaign', fn ($query) => $query->where('owner_email', $senderEmail))
            ->count();

        if ($campaignLastHour + $lastHour >= (int) config('greenmail.campaign_hourly_limit')) {
            return 'the mailbox is near its hourly sending limit';
        }

        return null;
    }

    /** One line for the admin about the pace. */
    public function describe(): string
    {
        $config = config('services.naigrowth');
        [$from, $until] = $config['send_hours'];

        return sprintf(
            'At most %d an hour and %d a day, %d+ seconds apart, %02d:00–%02d:00 Lagos time. Extra approved emails wait in a queue and go out automatically.',
            $config['send_per_hour'], $config['send_per_day'], $config['send_min_gap_seconds'], $from, $until,
        );
    }
}
