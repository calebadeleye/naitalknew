<?php

namespace App\Console\Commands;

use App\Models\Client;
use App\Notifications\ChristmasGreeting;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Notification;

/**
 * Sends the Christmas card to every active client. Nothing goes out without
 * --test (one copy to an address of your choice) or --send. Pass --except to
 * leave out client ids (for example your own accounts).
 */
class ChristmasGreetingCommand extends Command
{
    protected $signature = 'clients:christmas-greeting
        {--test= : Send one test copy to this address instead}
        {--send : Really send to the clients}
        {--except=* : Client ids to leave out}';

    protected $description = 'Send the Christmas greeting (with the design attached) to all active clients.';

    public function handle(): int
    {
        if ($test = $this->option('test')) {
            Notification::route('mail', $test)->notifyNow(new ChristmasGreeting('Caleb'));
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

        foreach ($clients as $client) {
            $client->user->notifyNow(new ChristmasGreeting((string) $client->user->name));
            $this->info("Sent to client {$client->id} ({$client->user->email}).");
            sleep(2);
        }

        return self::SUCCESS;
    }
}
