<?php

namespace App\Services\Billing;

use App\Models\AuditLog;
use App\Models\Domain;
use App\Models\DomainTransfer;
use App\Models\HostingService;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use App\Services\Wallet\WalletService;
use Illuminate\Support\Facades\DB;

/**
 * Cancels an order that hasn't been fully paid: closes its invoice, the
 * hosting and domain records waiting on that payment, and hands back anything
 * the client had put towards it from their wallet. Paid orders are refused:
 * refunding one is a decision for a person, not a side effect of a button.
 */
class OrderCancellationService
{
    public function __construct(private readonly WalletService $wallet) {}

    public function cancel(Order $order, User $actor, string $reason): Order
    {
        return DB::transaction(function () use ($order, $actor, $reason) {
            // Invoices first, the same order reconcile() locks them in, so a payment
            // landing right now either wins (and we refuse) or sees the cancellation.
            $invoices = Invoice::query()->where('order_id', $order->id)->lockForUpdate()->get();
            $order = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
            $services = HostingService::query()->where('order_id', $order->id)->get();

            $this->ensureCancellable($order, $invoices, $services);

            $before = ['order_status' => $order->status, 'invoices' => $invoices->pluck('status', 'invoice_number')->all()];
            $refundedKobo = 0;

            foreach ($invoices as $invoice) {
                $refundedKobo += $this->closeInvoice($invoice, $actor);
            }

            foreach ($services as $service) {
                $service->forceFill(['status' => 'cancelled', 'auto_renew_enabled' => false, 'renews_at' => null, 'next_due_date' => null])->save();
            }

            $this->closeDomains($order, $services->pluck('id')->all());

            $order->forceFill([
                'status' => 'cancelled',
                'metadata' => array_merge($order->metadata ?? [], ['cancelled_at' => now()->toIso8601String(), 'cancel_reason' => $reason]),
            ])->save();

            AuditLog::query()->create([
                'staff_user_id' => $actor->id,
                'client_id' => $order->client_id,
                'invoice_id' => $invoices->first()?->id,
                'action' => 'order_cancelled',
                'reason' => $reason,
                'before_state' => $before,
                'after_state' => ['order_status' => 'cancelled', 'order_number' => $order->order_number, 'wallet_refund_kobo' => $refundedKobo],
                'notify_client' => false,
                'source' => 'admin',
                'supporting_reference' => $order->order_number,
            ]);

            return $order;
        });
    }

    private function ensureCancellable(Order $order, $invoices, $services): void
    {
        abort_if($order->status === 'cancelled', 422, 'This order has already been cancelled.');
        abort_if(
            $order->status !== 'pending_payment' || $invoices->contains('status', 'paid'),
            422,
            'This order has been paid, so it can\'t be cancelled here.'
        );
        abort_if($services->contains(fn (HostingService $service) => $service->status !== 'pending_payment'), 422, 'Hosting from this order is already in use, so it can\'t be cancelled here.');
        abort_if($order->domainOrders()->where('status', '!=', 'pending_payment')->exists(), 422, 'A domain on this order is already being processed, so it can\'t be cancelled here.');
        abort_if(
            Payment::query()->whereIn('invoice_id', $invoices->pluck('id'))->where('status', 'pending_review')->exists(),
            422,
            'The client has sent proof of payment for this order. Approve or reject it under Payments first.'
        );
    }

    /** @return int what went back to the client's wallet, in kobo */
    private function closeInvoice(Invoice $invoice, User $actor): int
    {
        // Part payments from outside were already credited to the wallet when they
        // arrived (see reconcile()); only money taken out of the wallet is still held.
        $refundKobo = (int) $invoice->wallet_amount_applied_kobo;

        if ($refundKobo > 0) {
            $this->wallet->credit($invoice->client, $refundKobo, 'order_cancelled_refund', [
                'invoice_id' => $invoice->id,
                'order_id' => $invoice->order_id,
                'payment_reference' => 'CANCEL-'.$invoice->invoice_number,
                'description' => "Refund for cancelled invoice {$invoice->invoice_number}",
                'actor' => $actor,
            ]);
        }

        // Online payments stay pending on purpose: if one completes later, it is
        // still picked up and credited to the client's wallet.
        Payment::query()->where('invoice_id', $invoice->id)->where('status', 'awaiting_bank_transfer')->update(['status' => 'cancelled']);

        $invoice->forceFill(['status' => 'cancelled', 'reconciliation_status' => 'cancelled', 'outstanding_amount_kobo' => 0])->save();

        return $refundKobo;
    }

    /** @param  array<int, int>  $serviceIds */
    private function closeDomains(Order $order, array $serviceIds): void
    {
        // The domain itself may outlive the order (e.g. one the client already owned).
        Domain::query()->whereIn('linked_hosting_service_id', $serviceIds)->update(['linked_hosting_service_id' => null]);

        foreach ($order->domainOrders()->with('domain')->get() as $domainOrder) {
            $domainOrder->forceFill(['status' => 'cancelled'])->save();

            DomainTransfer::query()
                ->where('invoice_id', $domainOrder->invoice_id)
                ->where('transfer_status', 'transfer_pending_payment')
                ->update(['transfer_status' => 'transfer_cancelled']);

            $domain = $domainOrder->domain;

            // Only a name that was never registered, and that no other order is waiting on.
            if ($domain && $domain->status === 'pending' && ! $domain->orders()->where('status', '!=', 'cancelled')->exists()) {
                $domain->forceFill([
                    'status' => 'cancelled',
                    'registration_status' => $domain->registration_status ? 'cancelled' : null,
                    'transfer_status' => $domain->transfer_status ? 'transfer_cancelled' : null,
                    'auto_renew' => false,
                ])->save();
            }
        }
    }
}
