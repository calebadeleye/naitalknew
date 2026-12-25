<?php

namespace App\Console\Commands;

use App\Models\Client;
use App\Notifications\NewYearGreeting;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;

/**
 * Sends the New Year card to every active client. Nothing goes out without
 * --test (one copy to an address of your choice) or --send. A sent marker
 * stops a second run from mailing everyone again (--force overrides it).
 * Scheduled in routes/console.php for 00:00 on 1 January 2027, Lagos time.
 */
class NewYearGreetingCommand extends Command
{
    private const MARKER = 'new-year-greeting-2027-sent';

    protected $signature = 'clients:new-year-greeting
        {--test= : Send one test copy to this address instead}
        {--send : Really send to the clients}
        {--force : Send even if this was already sent}
        {--except=* : Client ids to leave out}';

    protected $description = 'Send the New Year greeting (with the design attached) to all active clients.';

    public function handle(): int
    {
        if ($test = $this->option('test')) {
            Notification::route('mail', $test)->notifyNow(new NewYearGreeting('Caleb'));
            $this->info("Test copy sent to {$test}.");

            return self::SUCCESS;
        }

        $clients = Client::query()
            ->with('user')
            ->where('status', 'active')
            ->whereNotIn('id', (array) $this->option('except'))
            ->orderBy('id')
            ->get()
            ->filter(fn (Client $c) => $c->user?->email)
            ->unique(fn (Client $c) => strtolower($c->user->email));

        if (! $this->option('send')) {
            $this->warn("Nothing sent. {$clients->count()} clients would receive it:");
            foreach ($clients as $c) {
                $this->line("  {$c->id}  {$c->user->email}");
            }

            return self::SUCCESS;
        }

        if (! $this->option('force') && ! Cache::add(self::MARKER, now()->toIso8601String(), now()->addDays(60))) {
            $this->warn('Already sent. Use --force to send again.');

            return self::SUCCESS;
        }

        foreach ($clients as $client) {
            try {
                $client->user->notifyNow(new NewYearGreeting((string) $client->user->name));
                $this->info("Sent to client {$client->id} ({$client->user->email}).");
            } catch (\Throwable $e) {
                $this->error("Client {$client->id} failed: {$e->getMessage()}");
            }
            sleep(2);
        }

        return self::SUCCESS;
    }
}
