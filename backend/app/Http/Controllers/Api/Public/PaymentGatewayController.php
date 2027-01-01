<?php

namespace App\Http\Controllers\Api\Public;

use App\Exceptions\PaymentGatewayException;
use App\Http\Controllers\Controller;
use App\Models\Payment;
use App\Notifications\NaiTalkWalletFunded;
use App\Services\Notifications\ClientNotifier;
use App\Services\Payments\FlutterwaveGateway;
use App\Services\Payments\NaipayGateway;
use App\Services\Payments\PayPalGateway;
use App\Services\Payments\PaystackGateway;
use App\Services\Payments\ReconcileInvoicePaymentService;
use App\Services\Payments\SavedPaymentMethodService;
use App\Services\Payments\StripeGateway;
use App\Services\Wallet\WalletService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class PaymentGatewayController extends Controller
{
    public function paystackCallback(Request $request, PaystackGateway $gateway, ReconcileInvoicePaymentService $reconciler, WalletService $wallet, SavedPaymentMethodService $savedCards)
    {
        $reference = (string) $request->query('reference');

        return $this->settleAndRedirect($reference, fn () => $gateway->verify($reference), $reconciler, $wallet, $savedCards, 'paystack');
    }

    public function paystackWebhook(Request $request, PaystackGateway $gateway, ReconcileInvoicePaymentService $reconciler, WalletService $wallet, SavedPaymentMethodService $savedCards)
    {
        $signature = $request->header('x-paystack-signature');

        if (! $gateway->verifyWebhookSignature($request->getContent(), $signature)) {
            Log::warning('Rejected Paystack webhook with invalid signature.');

            abort(401, 'Invalid webhook signature.');
        }

        $reference = (string) data_get($request->json()->all(), 'data.reference');

        if (! $reference) {
            return response()->json(['message' => 'ignored']);
        }

        // Re-verify server-side rather than trusting the webhook payload directly.
        $this->settle($reference, fn () => $gateway->verify($reference), $reconciler, $wallet, $savedCards, 'paystack');

        return response()->json(['message' => 'ok']);
    }

    public function flutterwaveCallback(Request $request, FlutterwaveGateway $gateway, ReconcileInvoicePaymentService $reconciler, WalletService $wallet, SavedPaymentMethodService $savedCards)
    {
        $reference = (string) $request->query('tx_ref');

        return $this->settleAndRedirect($reference, fn () => $gateway->verify($reference), $reconciler, $wallet, $savedCards, 'flutterwave');
    }

    public function flutterwaveWebhook(Request $request, FlutterwaveGateway $gateway, ReconcileInvoicePaymentService $reconciler, WalletService $wallet, SavedPaymentMethodService $savedCards)
    {
        $signature = $request->header('verif-hash');

        if (! $gateway->verifyWebhookSignature($signature)) {
            Log::warning('Rejected Flutterwave webhook with invalid or missing verif-hash.');

            abort(401, 'Invalid webhook signature.');
        }

        $reference = (string) data_get($request->json()->all(), 'data.tx_ref');

        if (! $reference) {
            return response()->json(['message' => 'ignored']);
        }

        // Re-verify server-side rather than trusting the webhook payload directly.
        $this->settle($reference, fn () => $gateway->verify($reference), $reconciler, $wallet, $savedCards, 'flutterwave');

        return response()->json(['message' => 'ok']);
    }

    public function stripeCallback(Request $request, StripeGateway $gateway, ReconcileInvoicePaymentService $reconciler, WalletService $wallet, SavedPaymentMethodService $savedCards)
    {
        $reference = (string) $request->query('reference');

        return $this->settleAndRedirect($reference, fn () => $this->verifyStripe($reference, $gateway), $reconciler, $wallet, $savedCards, 'stripe');
    }

    public function stripeWebhook(Request $request, StripeGateway $gateway, ReconcileInvoicePaymentService $reconciler, WalletService $wallet, SavedPaymentMethodService $savedCards)
    {
        if (! $gateway->verifyWebhookSignature($request->getContent(), $request->header('Stripe-Signature'))) {
            Log::warning('Rejected Stripe webhook with invalid signature.');

            abort(401, 'Invalid webhook signature.');
        }

        $event = $request->json()->all();
        $reference = (string) (data_get($event, 'data.object.metadata.reference') ?: data_get($event, 'data.object.client_reference_id'));

        if (($event['type'] ?? null) !== 'checkout.session.completed' || ! $reference) {
            return response()->json(['message' => 'ignored']);
        }

        // Re-verify server-side rather than trusting the webhook payload directly.
        $this->settle($reference, fn () => $this->verifyStripe($reference, $gateway), $reconciler, $wallet, $savedCards, 'stripe');

        return response()->json(['message' => 'ok']);
    }

    /** PayPal sends the client back here after they approve; capturing is what actually takes the money. */
    public function paypalCallback(Request $request, PayPalGateway $gateway, ReconcileInvoicePaymentService $reconciler, WalletService $wallet, SavedPaymentMethodService $savedCards)
    {
        $reference = (string) $request->query('reference');

        return $this->settleAndRedirect($reference, function () use ($reference, $gateway) {
            $payment = Payment::query()->where('reference', $reference)->firstOrFail();

            return $this->matchCharge($payment, $gateway->capture((string) data_get($payment->gateway_payload, 'charge.order_id')));
        }, $reconciler, $wallet, $savedCards, 'paypal');
    }

    /** The client is back from NaiPay. A bank transfer may still be on its way: then the payment stays pending. */
    public function naipayReturn(Request $request, NaipayGateway $gateway, ReconcileInvoicePaymentService $reconciler, WalletService $wallet, SavedPaymentMethodService $savedCards)
    {
        $payment = Payment::query()->where('reference', (string) $request->query('reference'))->where('gateway', 'naipay')->first();
        if (! $payment) {
            return redirect()->away(rtrim(config('app.frontend_url'), '/').'/client/orders?payment=not_found');
        }
        $this->settleNaipay($payment, $gateway, $reconciler, $wallet, $savedCards);

        return $this->redirectFor($payment->fresh());
    }

    /** NaiPay says an order changed. We read it with our own key, so a forged ping can't mark anything paid. */
    public function naipayNotify(Request $request, NaipayGateway $gateway, ReconcileInvoicePaymentService $reconciler, WalletService $wallet, SavedPaymentMethodService $savedCards)
    {
        $payment = Payment::query()->where('reference', (string) $request->input('reference'))->where('gateway', 'naipay')->first();
        if ($payment) {
            $this->settleNaipay($payment, $gateway, $reconciler, $wallet, $savedCards);
        }

        return response()->json(['message' => 'ok']);
    }

    /** Settles a pending NaiPay payment once NaiPay has an answer; leaves it pending while the transfer is on its way. */
    public function settleNaipay(Payment $payment, NaipayGateway $gateway, ReconcileInvoicePaymentService $reconciler, WalletService $wallet, SavedPaymentMethodService $savedCards): void
    {
        if ($payment->status !== 'pending') {
            return;
        }
        try {
            $result = $gateway->check($payment);
        } catch (PaymentGatewayException $exception) {
            Log::warning('NaiPay check failed; will try again.', ['reference' => $payment->reference, 'error' => $exception->getMessage()]);

            return; // NaiPay unreachable: not a failed payment
        }
        if ($result['state'] === 'pending') {
            return;
        }
        // Keep what we asked NaiPay for (incl. the page to return to): settling replaces the stored payload.
        $result['raw'] = ['charge' => (array) data_get($payment->gateway_payload, 'charge', [])] + $result['raw'];
        $this->settle($payment->reference, fn () => $result, $reconciler, $wallet, $savedCards, 'naipay');
    }

    private function verifyStripe(string $reference, StripeGateway $gateway): array
    {
        $payment = Payment::query()->where('reference', $reference)->firstOrFail();

        return $this->matchCharge($payment, $gateway->retrieveSession((string) data_get($payment->gateway_payload, 'charge.session_id')));
    }

    /**
     * Stripe/PayPal may charge in another currency. The payment only counts if
     * the gateway collected the full amount we asked for, in that currency;
     * the invoice is then credited the Naira amount the charge was priced at.
     *
     * @param  array{successful: bool, amount_minor: int, currency: string, raw: array}  $result
     */
    private function matchCharge(Payment $payment, array $result): array
    {
        $charge = (array) data_get($payment->gateway_payload, 'charge', []);
        $paidInFull = $result['successful']
            && strtoupper((string) ($charge['currency'] ?? '')) === $result['currency']
            && $result['amount_minor'] >= (int) ($charge['amount_minor'] ?? PHP_INT_MAX);

        return [
            'successful' => $paidInFull,
            'amount_kobo' => $paidInFull ? (int) $payment->amount_kobo : 0,
            'raw' => ['charge' => $charge, 'gateway' => $result['raw']],
        ];
    }

    /**
     * @param  \Closure(): array  $verify
     */
    private function settle(string $reference, \Closure $verify, ReconcileInvoicePaymentService $reconciler, WalletService $wallet, SavedPaymentMethodService $savedCards, string $gateway): ?Payment
    {
        $payment = Payment::query()->where('reference', $reference)->first();

        if (! $payment) {
            return null;
        }

        // Already settled: a repeat webhook or callback has nothing left to do,
        // and a failed re-check must never undo a completed payment.
        if ($payment->reconciled_at !== null) {
            return $payment;
        }

        try {
            $result = $verify();
        } catch (PaymentGatewayException $exception) {
            Log::warning('Payment gateway verification failed.', ['reference' => $reference, 'error' => $exception->getMessage()]);

            return $this->markFailed($payment, ['error' => $exception->getMessage()]);
        }

        if (! $result['successful']) {
            return $this->markFailed($payment, $result['raw'] ?? []);
        }

        if ($payment->purpose === 'greenmail_credits') {
            // Green Mail campaign emails: add the pack once (callback and webhook may both arrive).
            DB::transaction(function () use ($payment, $result) {
                $payment = Payment::query()->whereKey($payment->id)->lockForUpdate()->firstOrFail();
                if ($payment->reconciled_at !== null) {
                    return;
                }
                $pack = (array) data_get($payment->gateway_payload, 'greenmail_credits', []);
                $paidInFull = $result['amount_kobo'] >= (int) $payment->amount_kobo;

                $payment->forceFill([
                    'status' => $paidInFull ? 'paid' : 'failed',
                    'paid_at' => now(),
                    'reconciled_at' => now(),
                    'gateway_payload' => ['greenmail_credits' => $pack, 'gateway' => $result['raw'] ?? []],
                ])->save();

                if ($paidInFull && ! empty($pack['domain']) && (int) ($pack['emails'] ?? 0) > 0) {
                    app(\App\Services\Greenmail\CampaignQuota::class)->addCredits($pack['domain'], (int) $pack['emails'], 'purchase', $payment, 'Bought by '.($pack['mailbox'] ?? 'Green Mail'));
                }
            });
        } elseif ($payment->purpose === 'wallet_topup') {
            $transaction = DB::transaction(function () use ($payment, $result, $gateway, $wallet) {
                $payment = Payment::query()->whereKey($payment->id)->lockForUpdate()->firstOrFail();

                // Idempotency: a duplicate webhook/callback must never credit
                // the wallet twice for the same reference.
                if ($payment->reconciled_at !== null) {
                    return null;
                }

                $payment->forceFill([
                    'status' => 'paid',
                    'amount_kobo' => $result['amount_kobo'],
                    'paid_at' => now(),
                    'reconciled_at' => now(),
                    'gateway_payload' => $result['raw'],
                ])->save();

                return $wallet->credit($payment->client, $result['amount_kobo'], 'wallet_topup', [
                    'payment_reference' => $payment->reference,
                    'description' => 'Wallet top-up via '.$gateway,
                ]);
            });

            if ($transaction) {
                app(ClientNotifier::class)->notify(
                    $payment->client,
                    new NaiTalkWalletFunded($transaction),
                    'wallet_funded',
                    'Your NAI TALK wallet top-up was successful',
                );
            }
        } else {
            $reconciler->reconcile($payment->invoice, $payment, $result['amount_kobo'], $gateway, ['gateway_payload' => $result['raw']]);
        }

        $savedCards->captureFromGatewayPayload($payment->client, $gateway, $result['raw']);

        return $payment->fresh();
    }

    /**
     * Marks a payment failed for now. A later webhook or callback may still find
     * it paid, so keep what was being bought (greenmail_credits) and what the
     * gateway was asked to charge (charge): settling needs both. A payment
     * settled by another request in the meantime is left alone.
     */
    private function markFailed(Payment $payment, array $payload): Payment
    {
        return DB::transaction(function () use ($payment, $payload) {
            $payment = Payment::query()->whereKey($payment->id)->lockForUpdate()->firstOrFail();

            if ($payment->reconciled_at === null) {
                $keep = array_intersect_key((array) $payment->gateway_payload, ['greenmail_credits' => true, 'charge' => true]);
                $payment->forceFill(['status' => 'failed', 'gateway_payload' => $keep + $payload])->save();
            }

            return $payment;
        });
    }

    /**
     * @param  \Closure(): array  $verify
     */
    private function settleAndRedirect(string $reference, \Closure $verify, ReconcileInvoicePaymentService $reconciler, WalletService $wallet, SavedPaymentMethodService $savedCards, string $gateway)
    {
        $frontendUrl = rtrim(config('app.frontend_url'), '/');

        if (! $reference) {
            return redirect()->away($frontendUrl.'/client/orders?payment=not_found');
        }

        $payment = $this->settle($reference, $verify, $reconciler, $wallet, $savedCards, $gateway);

        if (! $payment) {
            return redirect()->away($frontendUrl.'/client/orders?payment=not_found');
        }

        return $this->redirectFor($payment);
    }

    /** Back to where the client started, saying how the payment went (success, pending or failed). */
    private function redirectFor(Payment $payment)
    {
        $frontendUrl = rtrim(config('app.frontend_url'), '/');
        $status = match ($payment->status) {
            'paid' => 'success',
            'pending' => 'pending',
            default => 'failed',
        };

        if ($payment->purpose === 'wallet_topup') {
            return redirect()->away($frontendUrl.'/client/wallet?funding='.$status);
        }

        if ($payment->purpose === 'greenmail_credits') {
            $domain = (string) data_get($payment->gateway_payload, 'greenmail_credits.domain', '');

            return redirect()->away($frontendUrl.'/greenmail?'.http_build_query(['domain' => $domain, 'credits' => $status]));
        }

        $path = data_get($payment->gateway_payload, 'charge.return_path') ?: '/client/orders'; // NaiPay: the page they paid from

        return redirect()->away($frontendUrl.$path.'?payment='.$status.'&invoice='.$payment->invoice->invoice_number);
    }
}
