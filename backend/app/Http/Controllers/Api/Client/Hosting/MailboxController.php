<?php

namespace App\Http\Controllers\Api\Client\Hosting;

use App\Http\Controllers\Controller;
use App\Jobs\MailboxProvisioningActionJob;
use App\Models\HostingService;
use App\Models\MailboxRecord;
use Illuminate\Http\Request;

class MailboxController extends Controller
{
    public function index(Request $request, HostingService $service)
    {
        $this->authorize('viewAny', [MailboxRecord::class, $service]);

        return response()->json([
            'mailboxes' => $service->mailboxRecords()->get(),
            'limit' => (int) ($service->hostingPlan?->configuration()['max_email_accounts'] ?? 0),
        ]);
    }

    public function store(Request $request, HostingService $service)
    {
        $this->authorize('create', [MailboxRecord::class, $service]);

        $payload = $request->validate([
            'username' => ['required', 'string', 'max:64', 'regex:/^[A-Za-z0-9._-]+$/'],
            'display_name' => ['nullable', 'string', 'max:255'],
            'quota_mb' => ['nullable', 'integer', 'min:1'],
            'password' => ['required', 'string', 'min:10', 'max:255'],
        ]);

        // Email shares the package's space with website files and databases,
        // so a new mailbox can have at most the space that's left — and that's
        // its default, rather than "unlimited".
        $spaceLeftMb = $this->spaceLeftMb($service);

        abort_if($spaceLeftMb !== null && $spaceLeftMb <= 0, 422, "Your package's storage is full. Free up some space or upgrade your plan before adding another email account.");

        if ($spaceLeftMb !== null && isset($payload['quota_mb']) && $payload['quota_mb'] > $spaceLeftMb) {
            abort(422, "That quota is more than the {$spaceLeftMb} MB left in your package. Choose {$spaceLeftMb} MB or less.");
        }

        $emailAddress = $payload['username'].'@'.$service->primary_domain;

        // A failed attempt never made a mailbox in ISPConfig — clear it so
        // the address can simply be tried again.
        MailboxRecord::query()
            ->where('hosting_service_id', $service->id)
            ->where('email_address', $emailAddress)
            ->where('status', 'failed')
            ->whereNull('ispconfig_mailbox_id')
            ->delete();

        abort_if(
            MailboxRecord::query()->where('hosting_service_id', $service->id)->where('email_address', $emailAddress)->exists(),
            422,
            'An email account with this address already exists.',
        );

        $mailbox = MailboxRecord::query()->create([
            'hosting_service_id' => $service->id,
            'email_address' => $emailAddress,
            'display_name' => $payload['display_name'] ?? null,
            'quota_mb' => $payload['quota_mb'] ?? ($spaceLeftMb ?? 0),
            'status' => 'provisioning',
        ]);

        MailboxProvisioningActionJob::dispatch($mailbox->id, 'create', ['password' => $payload['password']]);

        return response()->json($mailbox, 202);
    }

    public function update(Request $request, HostingService $service, MailboxRecord $mailbox)
    {
        $this->authorize('update', $mailbox);
        abort_if($mailbox->hosting_service_id !== $service->id, 404);

        $payload = $request->validate([
            'display_name' => ['nullable', 'string', 'max:255'],
            'quota_mb' => ['nullable', 'integer', 'min:1'],
        ]);

        $packageMb = $this->packageSpaceMb($service);

        if ($packageMb !== null && isset($payload['quota_mb']) && $payload['quota_mb'] > $packageMb) {
            abort(422, "A mailbox can't be bigger than your package's {$packageMb} MB of space.");
        }

        $mailbox->forceFill(['status' => 'provisioning'])->save();

        MailboxProvisioningActionJob::dispatch($mailbox->id, 'update', $payload);

        return response()->json($mailbox->fresh(), 202);
    }

    public function changePassword(Request $request, HostingService $service, MailboxRecord $mailbox)
    {
        $this->authorize('update', $mailbox);
        abort_if($mailbox->hosting_service_id !== $service->id, 404);

        $payload = $request->validate([
            'password' => ['required', 'string', 'min:10', 'max:255', 'confirmed'],
        ]);

        MailboxProvisioningActionJob::dispatch($mailbox->id, 'update', ['password' => $payload['password']]);

        return response()->json(['message' => 'Password change requested.'], 202);
    }

    public function suspend(Request $request, HostingService $service, MailboxRecord $mailbox)
    {
        $this->authorize('update', $mailbox);
        abort_if($mailbox->hosting_service_id !== $service->id, 404);

        MailboxProvisioningActionJob::dispatch($mailbox->id, 'suspend');

        return response()->json(['message' => 'Mailbox suspend requested.'], 202);
    }

    public function resume(Request $request, HostingService $service, MailboxRecord $mailbox)
    {
        $this->authorize('update', $mailbox);
        abort_if($mailbox->hosting_service_id !== $service->id, 404);

        MailboxProvisioningActionJob::dispatch($mailbox->id, 'resume');

        return response()->json(['message' => 'Mailbox resume requested.'], 202);
    }

    public function destroy(Request $request, HostingService $service, MailboxRecord $mailbox)
    {
        $this->authorize('delete', $mailbox);
        abort_if($mailbox->hosting_service_id !== $service->id, 404);

        $payload = $request->validate(['confirm' => ['required', 'accepted']]);

        $mailbox->forceFill(['status' => 'provisioning'])->save();

        MailboxProvisioningActionJob::dispatch($mailbox->id, 'delete');

        return response()->json(['message' => 'Mailbox deletion requested.'], 202);
    }

    /** The package's total space in MB (shared by files, email and databases), or null when unlimited/unknown. */
    private function packageSpaceMb(HostingService $service): ?int
    {
        $quota = (int) ($service->hostingPlan?->configuration()['disk_quota_mb'] ?? 0);

        return $quota > 0 ? $quota : null;
    }

    /** Space still free in the package according to the latest usage snapshot, or null when unlimited/unknown. */
    private function spaceLeftMb(HostingService $service): ?int
    {
        $packageMb = $this->packageSpaceMb($service);

        if ($packageMb === null) {
            return null;
        }

        // Email-only plans have no website usage snapshot to read; their space is
        // shared out as mailbox quotas, so what's left is what isn't allocated yet.
        if ($service->isEmailOnly()) {
            return $packageMb - (int) MailboxRecord::query()
                ->where('hosting_service_id', $service->id)
                ->whereNotIn('status', ['deleted', 'failed'])
                ->sum('quota_mb');
        }

        return $packageMb - (int) ($service->latestUsageSnapshot()?->disk_used_mb ?? 0);
    }
}
