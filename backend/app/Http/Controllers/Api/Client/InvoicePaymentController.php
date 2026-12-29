<?php

namespace App\Http\Controllers\Api\Client;

use App\Exceptions\PaymentGatewayException;
use App\Http\Controllers\Controller;
use App\Models\Invoice;
use App\Models\NotificationLog;
use App\Models\Payment;
use App\Models\User;
use App\Notifications\NaiTalkPaymentProofUploaded;
use App\Services\Billing\Money;
use App\Services\Payments\FlutterwaveGateway;
use App\Services\Payments\NaipayGateway;
use App\Services\Payments\PaymentMethodSettings;
use App\Services\Payments\PayPalGateway;
use App\Services\Payments\PaystackGateway;
use App\Services\Payments\StripeGateway;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Notification as NotificationFacade;
use Illuminate\Support\Str;

class InvoicePaymentController extends Controller
{
    public function paystack(Request $request, Invoice $invoice, PaystackGateway $gateway)
    {
        $this->authorizeInvoice($request, $invoice);
        $this->ensureAvailable('paystack');

        $reference = $this->generateReference();
        $callbackUrl = rtrim(config('app.url'), '/').'/api/v1/payments/paystack/callback';

        try {
            $result = $gateway->initialize($request->user()->email, $invoice->payableKobo(), $reference, $callbackUrl);
        } catch (PaymentGatewayException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }

        Payment::query()->create([
            'client_id' => $invoice->client_id,
            'invoice_id' => $invoice->id,
            'gateway' => 'paystack',
            'reference' => $reference,
            'status' => 'pending',
            'amount_kobo' => $invoice->payableKobo(),
            'currency' => 'NGN',
        ]);

        return response()->json([
            'authorization_url' => $result['authorization_url'],
            'reference' => $reference,
        ]);
    }

    public function flutterwave(Request $request, Invoice $invoice, FlutterwaveGateway $gateway)
    {
        $this->authorizeInvoice($request, $invoice);
        $this->ensureAvailable('flutterwave');

        $reference = $this->generateReference();
        $redirectUrl = rtrim(config('app.url'), '/').'/api/v1/payments/flutterwave/callback';

        try {
            $result = $gateway->initialize($request->user()->email, $request->user()->name, $invoice->payableKobo(), $reference, $redirectUrl);
        } catch (PaymentGatewayException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }

        Payment::query()->create([
            'client_id' => $invoice->client_id,
            'invoice_id' => $invoice->id,
            'gateway' => 'flutterwave',
            'reference' => $reference,
            'status' => 'pending',
            'amount_kobo' => $invoice->payableKobo(),
            'currency' => 'NGN',
        ]);

        return response()->json([
            'link' => $result['link'],
            'reference' => $reference,
        ]);
    }

    /**
     * Stripe Checkout. Charged in the currency the admin set for Stripe, at
     * their Naira rate; the invoice is credited the Naira amount once Stripe
     * confirms the full converted amount was paid.
     */
    public function stripe(Request $request, Invoice $invoice, StripeGateway $gateway, PaymentMethodSettings $settings)
    {
        $this->authorizeInvoice($request, $invoice);
        $this->ensureAvailable('stripe');

        $reference = $this->generateReference();
        $charge = $settings->chargeFor('stripe', $invoice->payableKobo());
        $callback = rtrim(config('app.url'), '/').'/api/v1/payments/stripe/callback?reference='.$reference;

        try {
            $session = $gateway->createCheckout(
                $request->user()->email,
                "NAI TALK invoice {$invoice->invoice_number}",
                $charge['currency'],
                $charge['amount_minor'],
                $reference,
                $callback,
                $this->cancelUrl($invoice),
            );
        } catch (PaymentGatewayException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }

        $this->createPendingPayment($invoice, 'stripe', $reference, $charge + ['session_id' => $session['session_id']]);

        return response()->json(['redirect_url' => $session['redirect_url'], 'reference' => $reference]);
    }

    /** PayPal Checkout — PayPal can't take Naira, so it is always converted at the admin's rate. */
    public function paypal(Request $request, Invoice $invoice, PayPalGateway $gateway, PaymentMethodSettings $settings)
    {
        $this->authorizeInvoice($request, $invoice);
        $this->ensureAvailable('paypal');

        $reference = $this->generateReference();
        $charge = $settings->chargeFor('paypal', $invoice->payableKobo());

        try {
            $order = $gateway->createOrder(
                "NAI TALK invoice {$invoice->invoice_number}",
                $charge['currency'],
                $charge['amount_minor'],
                $reference,
                rtrim(config('app.url'), '/').'/api/v1/payments/paypal/callback?reference='.$reference,
                $this->cancelUrl($invoice),
            );
        } catch (PaymentGatewayException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }

        $this->createPendingPayment($invoice, 'paypal', $reference, $charge + ['order_id' => $order['order_id']]);

        return response()->json(['redirect_url' => $order['redirect_url'], 'reference' => $reference]);
    }

    /**
     * NaiPay direct pay: the client pays by bank transfer on NaiPay (plus NaiPay's fee) and the invoice
     * is marked paid when NaiPay confirms the money. Clicking again reuses the open NaiPay order.
     */
    public function naipay(Request $request, Invoice $invoice, NaipayGateway $gateway)
    {
        $this->authorizeInvoice($request, $invoice);
        $this->ensureAvailable('naipay');
        // Where in the client area to bring them back to once paid (only client-area paths).
        $returnPath = $request->validate(['return_path' => ['nullable', 'string', 'max:200', 'regex:#^/client(/[A-Za-z0-9_\-]+)*/?$#']])['return_path'] ?? null;

        $open = Payment::query()
            ->where('invoice_id', $invoice->id)->where('gateway', 'naipay')->where('status', 'pending')
            ->where('amount_kobo', $invoice->payableKobo())->where('created_at', '>', now()->subDays(2))
            ->latest('id')->first();
        if ($url = data_get($open?->gateway_payload, 'charge.pay_url')) {
            $open->forceFill(['gateway_payload' => array_replace_recursive((array) $open->gateway_payload, ['charge' => ['return_path' => $returnPath]])])->save();

            return response()->json(['redirect_url' => $url, 'reference' => $open->reference]);
        }

        $reference = $this->generateReference();
        $user = $request->user();

        try {
            $order = $gateway->createOrder($reference, $invoice->payableKobo(), "NAI TALK invoice {$invoice->invoice_number}", $user->email, $user->name);
        } catch (PaymentGatewayException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }

        $this->createPendingPayment($invoice, 'naipay', $reference, [
            'currency' => 'NGN', 'amount_minor' => $invoice->payableKobo(), 'pay_url' => $order['pay_url'], 'total_kobo' => $order['total_kobo'], 'return_path' => $returnPath,
        ]);

        return response()->json(['redirect_url' => $order['pay_url'], 'reference' => $reference]);
    }

    public function bankTransfer(Request $request, Invoice $invoice)
    {
        $this->authorizeInvoice($request, $invoice);
        $this->ensureAvailable('bank_transfer');

        $invoice->openBankTransferPayment('awaiting_bank_transfer', $invoice->payableKobo());

        return response()->json([
            'bank_name' => config('services.bank_transfer.bank_name'),
            'account_name' => config('services.bank_transfer.account_name'),
            'account_number' => config('services.bank_transfer.account_number'),
            'amount' => Money::naira($invoice->payableKobo()),
            'reference' => $invoice->invoice_number,
            'message' => 'Please use your invoice number as the transfer narration. Your service will be activated once we confirm receipt.',
        ]);
    }

    public function uploadBankTransferProof(Request $request, Invoice $invoice)
    {
        $this->authorizeInvoice($request, $invoice);

        $outstandingKobo = $invoice->payableKobo();

        $payload = $request->validate([
            'receipt' => ['required', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:5120'],
            // Optional: lets a client declare they only sent a partial amount.
            // Defaults to the full outstanding balance below when omitted, same
            // as before this field existed.
            'amount_kobo' => ['nullable', 'integer', 'min:1', 'max:'.$outstandingKobo],
        ]);

        // Uploading proof is itself the client saying "I paid by bank transfer",
        // so open the payment here if none is waiting — e.g. when they come back
        // to send the balance after an earlier instalment was already approved.
        $payment = $invoice->payments()->where('gateway', 'bank_transfer')->whereNull('reconciled_at')->latest('id')->first()
            ?? $invoice->openBankTransferPayment('awaiting_bank_transfer', $outstandingKobo);

        $path = $payload['receipt']->store('receipts', 'local');

        $payment->forceFill([
            'status' => 'pending_review',
            'receipt_path' => $path,
            'amount_kobo' => $payload['amount_kobo'] ?? $outstandingKobo,
        ])->save();

        $this->notifyAdminsOfPaymentProof($payment);

        return response()->json(['message' => 'Proof of payment submitted. We will confirm receipt shortly.']);
    }

    private function authorizeInvoice(Request $request, Invoice $invoice): void
    {
        $client = $request->user()->client;

        abort_if(! $client || $invoice->client_id !== $client->id, 403, 'This invoice does not belong to your account.');
        abort_if($invoice->status === 'paid', 422, 'This invoice has already been paid.');
        abort_if($invoice->status === 'cancelled', 422, 'This invoice has been cancelled.');
    }

    private function ensureAvailable(string $method): void
    {
        abort_unless(app(PaymentMethodSettings::class)->isAvailable($method), 422, 'That payment method is not available at the moment. Please choose another one.');
    }

    /** @param  array<string, mixed>  $charge  what the gateway was asked to collect, kept for verification */
    private function createPendingPayment(Invoice $invoice, string $gateway, string $reference, array $charge): Payment
    {
        return Payment::query()->create([
            'client_id' => $invoice->client_id,
            'invoice_id' => $invoice->id,
            'gateway' => $gateway,
            'reference' => $reference,
            'status' => 'pending',
            'amount_kobo' => $invoice->payableKobo(),
            'currency' => 'NGN',
            'gateway_payload' => ['charge' => $charge],
        ]);
    }

    private function cancelUrl(Invoice $invoice): string
    {
        return rtrim(config('app.frontend_url'), '/').'/client/orders?payment=cancelled&invoice='.$invoice->invoice_number;
    }

    private function generateReference(): string
    {
        return 'PAY-'.Str::upper(Str::random(12));
    }

    private function notifyAdminsOfPaymentProof(Payment $payment): void
    {
        $admins = User::query()->whereIn('role', ['super_admin', 'admin_staff'])->get();

        if ($admins->isEmpty()) {
            return;
        }

        NotificationFacade::send($admins, new NaiTalkPaymentProofUploaded($payment));

        foreach ($admins as $admin) {
            NotificationLog::query()->create([
                'client_id' => $payment->client_id,
                'channel' => 'mail',
                'template' => 'payment_proof_uploaded',
                'recipient' => $admin->email,
                'status' => 'sent',
                'payload' => ['payment_id' => $payment->id, 'invoice_id' => $payment->invoice_id],
                'sent_at' => now(),
            ]);
        }
    }
}
