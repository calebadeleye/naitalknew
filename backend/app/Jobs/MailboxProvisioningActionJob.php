<?php

namespace App\Jobs;

use App\Models\IspConfigServiceMapping;
use App\Models\MailboxRecord;
use App\Models\ProvisioningLog;
use App\Services\Ispconfig\Exceptions\IspConfigApiException;
use App\Services\Ispconfig\IspConfigClient;
use App\Services\Ispconfig\MailboxQuota;
use App\Services\Email\BusinessEmail;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Performs the actual ISPConfig call for a single mailbox mutation
 * (create/update/delete) that was already validated + persisted locally
 * (in a 'provisioning' state) by the controller before dispatch.
 */
class MailboxProvisioningActionJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var array<int, int> */
    public array $backoff = [15, 60, 180];

    public function __construct(
        public readonly int $mailboxRecordId,
        public readonly string $action,
        public readonly array $payload = [],
    ) {
    }

    public function handle(IspConfigClient $client): void
    {
        $mailbox = MailboxRecord::query()->find($this->mailboxRecordId);

        if (! $mailbox) {
            return;
        }

        $service = $mailbox->hostingService;
        $serviceMapping = $service->ispConfigServiceMappings()->first();

        if (! $serviceMapping || ! $serviceMapping->clientMapping?->ispconfig_client_id) {
            $this->fail($mailbox, 'Hosting service has no ISPConfig client mapping yet.');

            return;
        }

        $ispConfigClientId = (int) $serviceMapping->clientMapping->ispconfig_client_id;
        $sessionId = $client->login();

        try {
            match ($this->action) {
                'create' => $this->create($client, $sessionId, $mailbox, $ispConfigClientId, $serviceMapping),
                'update' => $this->update($client, $sessionId, $mailbox, $ispConfigClientId),
                'suspend' => $this->setReceivingEnabled($client, $sessionId, $mailbox, $ispConfigClientId, false),
                'resume' => $this->setReceivingEnabled($client, $sessionId, $mailbox, $ispConfigClientId, true),
                'delete' => $this->delete($client, $sessionId, $mailbox),
                default => throw new IspConfigApiException("Unknown mailbox action: {$this->action}"),
            };
        } catch (IspConfigApiException $exception) {
            $this->fail($mailbox, $exception->safeMessage(), $exception->context());
        } finally {
            $client->logout($sessionId);
        }
    }

    private function create(IspConfigClient $client, string $sessionId, MailboxRecord $mailbox, int $ispConfigClientId, IspConfigServiceMapping $serviceMapping): void
    {
        $this->ensureMailDomain($client, $sessionId, $mailbox, $ispConfigClientId, $serviceMapping);

        $remoteId = $client->mailUserAdd($sessionId, $ispConfigClientId, [
            'email' => $mailbox->email_address,
            'login' => $mailbox->email_address,
            'password' => $this->payload['password'] ?? null,
            'quota' => MailboxQuota::toBytes($mailbox->quota_mb),
            'name' => $mailbox->display_name,
            // ISPConfig defaults new mailboxes to disabled — these must be
            // explicit or the account exists but never actually receives mail.
            'postfix' => 'y',
            'access' => 'y',
            // ISPConfig's own mail_user_edit.php fills these in before saving,
            // but the remote API's mail_user_add() saves straight through and
            // never does — so they must be sent, matching every working mailbox
            // on this server (checked 2026-10-16 across all 50):
            //  - server_id: Postfix and Dovecot only look up mailboxes on this
            //    server; without it mail is refused ("User unknown") and
            //    ISPConfig never sets the mailbox up;
            //  - maildir /var/vmail/<domain>/<localpart> (Dovecot appends
            //    "/Maildir" itself — sending it doubled the path) and homedir.
            'server_id' => (int) ($mailbox->hostingService?->ispconfig_server_id ?: config('ispconfig.server_id')),
            'homedir' => config('ispconfig.vmail_base_path', '/var/vmail'),
            'maildir' => $this->buildMaildirPath($mailbox->email_address),
        ]);

        $mailbox->forceFill([
            'ispconfig_mailbox_id' => (string) $remoteId,
            'status' => 'active',
            'last_synced_at' => now(),
        ])->save();

        $this->log($mailbox, 'create_mailbox', 'completed', 'Mailbox created in ISPConfig.');

        SyncHostingUsageSnapshotJob::dispatch($mailbox->hosting_service_id, 'resource_change');
    }

    private function update(IspConfigClient $client, string $sessionId, MailboxRecord $mailbox, int $ispConfigClientId): void
    {
        $client->mailUserUpdate($sessionId, $ispConfigClientId, (int) $mailbox->ispconfig_mailbox_id, array_filter([
            'name' => $this->payload['display_name'] ?? null,
            'quota' => isset($this->payload['quota_mb']) ? MailboxQuota::toBytes((int) $this->payload['quota_mb']) : null,
            'password' => $this->payload['password'] ?? null,
        ], fn ($value) => $value !== null));

        $mailbox->forceFill(array_filter([
            'display_name' => $this->payload['display_name'] ?? null,
            'quota_mb' => $this->payload['quota_mb'] ?? null,
            'status' => $this->payload['status'] ?? null,
            'last_synced_at' => now(),
        ], fn ($value) => $value !== null))->save();

        $this->log($mailbox, 'update_mailbox', 'completed', 'Mailbox updated in ISPConfig.');
    }

    private function setReceivingEnabled(IspConfigClient $client, string $sessionId, MailboxRecord $mailbox, int $ispConfigClientId, bool $enabled): void
    {
        $client->mailUserUpdate($sessionId, $ispConfigClientId, (int) $mailbox->ispconfig_mailbox_id, [
            'postfix' => $enabled ? 'y' : 'n',
        ]);

        $mailbox->forceFill(['status' => $enabled ? 'active' : 'suspended', 'last_synced_at' => now()])->save();

        $this->log($mailbox, $enabled ? 'resume_mailbox' : 'suspend_mailbox', 'completed', $enabled ? 'Mailbox resumed in ISPConfig.' : 'Mailbox suspended in ISPConfig.');
    }

    private function delete(IspConfigClient $client, string $sessionId, MailboxRecord $mailbox): void
    {
        // A failed create never made a mailbox in ISPConfig: there is nothing
        // to remove there, and asking it to delete mailbox 0 is refused.
        if ($mailbox->ispconfig_mailbox_id) {
            $client->mailUserDelete($sessionId, (int) $mailbox->ispconfig_mailbox_id);
        }

        $mailbox->forceFill(['status' => 'deleted', 'last_synced_at' => now()])->save();
        $mailbox->delete();

        $this->log($mailbox, 'delete_mailbox', 'completed', 'Mailbox deleted from ISPConfig.');

        SyncHostingUsageSnapshotJob::dispatch($mailbox->hosting_service_id, 'resource_change');
    }

    /**
     * ISPConfig refuses a mailbox on a domain it doesn't handle mail for.
     * Sites imported from ISPConfig (or set up there by hand) often never
     * had a mail domain — rhm.com.ng's first mailbox failed for exactly this
     * — so add it, DKIM-signed like every new email domain, before the
     * mailbox.
     */
    private function ensureMailDomain(IspConfigClient $client, string $sessionId, MailboxRecord $mailbox, int $ispConfigClientId, IspConfigServiceMapping $serviceMapping): void
    {
        $domain = strtolower((string) substr(strrchr($mailbox->email_address, '@') ?: '', 1));

        if ($domain === '' || $client->mailDomainList($sessionId, ['domain' => $domain]) !== []) {
            return;
        }

        $keys = app(BusinessEmail::class)->newDkimKeys();
        $mailDomainId = $client->mailDomainAdd($sessionId, $ispConfigClientId, [
            'domain' => $domain,
            'server_id' => (int) ($mailbox->hostingService?->ispconfig_server_id ?: config('ispconfig.server_id')),
            'active' => 'y',
            'dkim' => 'y',
            'dkim_selector' => config('ispconfig.dkim_selector', 'default'),
            'dkim_private' => $keys['private'],
            'dkim_public' => $keys['public'],
        ]);

        $siteDomain = strtolower((string) preg_replace('/^www\./i', '', (string) $mailbox->hostingService?->primary_domain));

        if ($siteDomain === $domain && ! $serviceMapping->ispconfig_mail_domain_id) {
            $serviceMapping->forceFill([
                'ispconfig_mail_domain_id' => (string) $mailDomainId,
                'metadata_json' => array_merge($serviceMapping->metadata_json ?? [], ['dkim_public' => $keys['public']]),
            ])->save();
        }

        $this->log($mailbox, 'create_mail_domain', 'completed', "Set up {$domain} as a mail domain in ISPConfig (it had none) before creating the mailbox.");
    }

    private function buildMaildirPath(string $emailAddress): string
    {
        [$localPart, $domain] = array_map('strtolower', explode('@', $emailAddress, 2));

        return config('ispconfig.vmail_base_path', '/var/vmail')."/{$domain}/{$localPart}";
    }

    private function fail(MailboxRecord $mailbox, string $message, array $context = []): void
    {
        $mailbox->forceFill(['status' => 'failed'])->save();

        ProvisioningLog::query()->create([
            'client_id' => $mailbox->hostingService?->client_id,
            'hosting_service_id' => $mailbox->hosting_service_id,
            'provider' => 'ispconfig',
            'action' => $this->action.'_mailbox',
            'status' => 'failed',
            'message' => $message,
            'response_payload' => $context ?: null,
            'finished_at' => now(),
        ]);
    }

    private function log(MailboxRecord $mailbox, string $action, string $status, string $message): void
    {
        ProvisioningLog::query()->create([
            'client_id' => $mailbox->hostingService?->client_id,
            'hosting_service_id' => $mailbox->hosting_service_id,
            'provider' => 'ispconfig',
            'action' => $action,
            'status' => $status,
            'message' => $message,
            'finished_at' => now(),
        ]);
    }
}
