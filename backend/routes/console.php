<?php

use App\Console\Commands\SyncCloudflareDomainsCommand;
use App\Jobs\CheckExpiredHostingServicesJob;
use App\Jobs\DeleteExpiredIspconfigWebsiteJob;
use App\Jobs\DetectMissingIspConfigResourcesJob;
use App\Jobs\DetectOrphanedIspConfigClientsJob;
use App\Jobs\GenerateRenewalInvoiceJob;
use App\Jobs\ProcessAutoRenewalPaymentJob;
use App\Jobs\RenewDomainJob;
use App\Jobs\RepairWebsiteProxiesJob;
use App\Jobs\SyncSiteStatisticsJob;
use App\Jobs\SendDomainExpiryReminderJob;
use App\Jobs\SendHostingExpiryReminderJob;
use App\Jobs\SuspendExpiredHostingJob;
use App\Jobs\SyncDatabasesJob;
use App\Jobs\SyncDomainStatusJob;
use App\Jobs\SyncFtpAccountsJob;
use App\Jobs\SyncHostingUsageSnapshotJob;
use App\Jobs\SyncIspConfigClientMappingsJob;
use App\Jobs\SyncIspConfigHostingServicesJob;
use App\Jobs\SyncMailboxesJob;
use App\Jobs\SyncSpaceshipTldPricesJob;
use App\Models\DomainPricingSettings;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::job(new SyncIspConfigHostingServicesJob)->everySixHours();
Schedule::job(new SyncIspConfigClientMappingsJob)->twiceDaily(1, 13);
Schedule::job(new DetectOrphanedIspConfigClientsJob)->dailyAt('02:00');
Schedule::job(new DetectMissingIspConfigResourcesJob)->dailyAt('02:30');

Schedule::job(new SyncHostingUsageSnapshotJob)->hourly();

// Client-run apps (reverse proxy): put a vanished proxy rule back and alert the
// client when their app stops answering. Cheap — one ISPConfig read per proxied site.
Schedule::job(new RepairWebsiteProxiesJob)->everyTenMinutes();

// Visitor statistics for the client Statistics tab, copied from each site's
// AWStats report after ISPConfig rebuilds it overnight.
Schedule::job(new SyncSiteStatisticsJob)->dailyAt('06:20');

// Naitalk Call Naira prices: the CBN publishes its official rate once per business day.
Schedule::command('naitalk-call:fetch-cbn-rate')->twiceDaily(10, 16)->withoutOverlapping(30);
// Emails Growth and Business customers at 80% and 100% of their monthly minutes.
Schedule::command('naitalk-call:usage-alerts')->hourly()->withoutOverlapping(30);

// Greenmail: forget expired/idle webmail sessions (and the passwords they hold).
Schedule::call(fn () => app(\App\Services\Greenmail\GreenmailSessions::class)->pruneExpired())->hourly()->name('greenmail-prune-sessions');
// Greenmail: "Send later" emails that are due, and the next few campaign emails.
Schedule::command('greenmail:dispatch')->everyMinute()->withoutOverlapping(10);
// NaiPay payments whose "paid" ping was missed (bank transfers can take a while).
Schedule::command('payments:naipay-sync')->everyFiveMinutes()->withoutOverlapping(10);
Schedule::command('naigrowth:send-queued')->everyMinute()->withoutOverlapping(10);
// Greenmail: phone/desktop notifications for new mail.
Schedule::command('greenmail:push-check')->everyMinute()->withoutOverlapping(5);
Schedule::command('greenmail:expo-push-check')->everyMinute()->withoutOverlapping(5);
Schedule::job(new SyncMailboxesJob)->everySixHours();
// Mailboxes made in ISPConfig's own panel appear in the client area, on their domain's service.
Schedule::command('mailboxes:reconcile')->everySixHours()->withoutOverlapping(30);
Schedule::job(new SyncDatabasesJob)->everySixHours();
Schedule::job(new SyncFtpAccountsJob)->everySixHours();

// Auto-renewal billing pipeline — runs before the expiry pipeline so a
// successful renewal payment lands before CheckExpiredHostingServicesJob
// would otherwise flag the service as expired.
Schedule::job(new GenerateRenewalInvoiceJob)->dailyAt('02:40');
Schedule::job(new ProcessAutoRenewalPaymentJob)->dailyAt('02:45');

// Hosting expiry / grace-period / deletion pipeline (in run order).
Schedule::job(new CheckExpiredHostingServicesJob)->dailyAt('03:00');
Schedule::job(new SendHostingExpiryReminderJob)->dailyAt('03:15');
Schedule::job(new SuspendExpiredHostingJob)->dailyAt('03:30');
Schedule::job(new DeleteExpiredIspconfigWebsiteJob)->dailyAt('03:45');

// Domain lifecycle: transfer/expiry status sync, auto-renewal billing, expiry reminders.
Schedule::job(new SyncDomainStatusJob)->everySixHours();
Schedule::job(new RenewDomainJob)->dailyAt('02:35');
Schedule::job(new SendDomainExpiryReminderJob)->dailyAt('03:50');

// Cloudflare Registrar import/sync — off by default (auto_sync_enabled
// defaults false, same safety posture as the Spaceship TLD price sync
// below) until an admin explicitly turns it on for the cloudflare provider.
Schedule::command(SyncCloudflareDomainsCommand::class)
    ->dailyAt('05:15')
    ->when(fn (): bool => (bool) DomainPricingSettings::forProvider('cloudflare')->auto_sync_enabled);

// TLD price sync — checked daily but only actually dispatches on the day
// matching the admin's configured cadence, so switching between weekly and
// monthly needs no code change and never syncs more often than requested.
Schedule::job(new SyncSpaceshipTldPricesJob('scheduled'))
    ->dailyAt('04:10')
    ->when(function (): bool {
        $settings = DomainPricingSettings::forProvider('spaceship');

        if (! $settings->auto_sync_enabled) {
            return false;
        }

        return match ($settings->sync_frequency) {
            'weekly' => now()->isSunday(),
            'monthly' => now()->day === 1,
            default => false,
        };
    });

// New Year card to clients at 00:00 on 1 January 2027, Lagos time (sent once; see the command's marker).
Schedule::command('clients:new-year-greeting --send --except=5 --except=14')
    ->dailyAt('00:00')
    ->timezone('Africa/Lagos')
    ->when(fn () => now('Africa/Lagos')->format('Y-m-d') === '2027-01-01')
    ->withoutOverlapping(30);
