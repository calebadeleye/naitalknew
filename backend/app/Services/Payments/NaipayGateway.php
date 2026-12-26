<?php

namespace App\Services\Payments;

use App\Exceptions\PaymentGatewayException;
use App\Models\Payment;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

/**
 * NaiPay (naipay.naitalk.com), through its shop API, with NAI TALK's NaiPay account as the "shop".
 *
 * Every order is direct pay (no escrow): the client pays NaiPay by bank transfer and the money goes
 * straight to NAI TALK's NaiPay wallet. A bank transfer can take a few minutes, so an order is
 * "pending" until NaiPay says it was paid; NaiPay pings notify_url when it changes and we then read
 * the order with our key (a ping proves nothing by itself).
 */
class NaipayGateway
{
    public function __construct(private readonly PaymentMethodSettings $settings) {}

    /**
     * @return array{pay_url: string, total_kobo: int, raw: array}
     */
    public function createOrder(string $reference, int $amountKobo, string $title, string $email, ?string $name, string $description = ''): array
    {
        $response = $this->send(fn (PendingRequest $http) => $http->post('/orders', array_filter([
            'reference' => $reference,
            'amount' => $amountKobo,
            'title' => $title,
            'description' => $description ?: null,
            'buyer_email' => $email,
            'buyer_name' => $name,
            'return_url' => self::callbackBase().'/api/v1/payments/naipay/return?reference='.$reference,
            'notify_url' => self::callbackBase().'/api/v1/payments/naipay/notify',
            'service' => 'direct',
        ], fn ($v) => $v !== null)));

        $payUrl = (string) ($response['pay_url'] ?? '');
        if ($payUrl === '') {
            throw new PaymentGatewayException('NaiPay did not return a payment page. Please try again or choose another method.');
        }

        return ['pay_url' => $payUrl, 'total_kobo' => (int) ($response['total'] ?? $amountKobo), 'raw' => $response];
    }

    /**
     * Where a NaiPay order stands, checked against what we asked for.
     *
     * @return array{state: 'paid'|'pending'|'failed', successful: bool, amount_kobo: int, raw: array}
     */
    public function check(Payment $payment): array
    {
        $order = $this->send(fn (PendingRequest $http) => $http->get('/orders/'.rawurlencode($payment->reference)));
        $status = (string) ($order['status'] ?? '');

        // Direct pay: "released" means the money is already in NAI TALK's NaiPay wallet.
        $paid = $status === 'released'
            && ($order['service'] ?? null) === 'direct'
            && (int) ($order['amount'] ?? 0) === (int) $payment->amount_kobo;

        $state = match (true) {
            $paid => 'paid',
            $status === 'pending_payment' => 'pending',
            default => 'failed', // cancelled, or anything that isn't a finished direct payment of the right amount
        };

        return ['state' => $state, 'successful' => $paid, 'amount_kobo' => $paid ? (int) $payment->amount_kobo : 0, 'raw' => ['naipay' => $order]];
    }

    /** NAI TALK's public address for NaiPay to send clients back to and ping (www: the apex redirects). */
    public static function callbackBase(): string
    {
        return rtrim((string) config('services.naipay.callback_url'), '/');
    }

    private function send(\Closure $call): array
    {
        $key = $this->settings->value('naipay', 'api_key');
        if (blank($key)) {
            throw new PaymentGatewayException('NaiPay is not set up yet. Please choose another payment method.');
        }
        $base = rtrim((string) ($this->settings->value('naipay', 'base_url') ?: 'https://naipay.naitalk.com'), '/');

        try {
            $response = $call(Http::withToken($key)->acceptJson()->asJson()->timeout(20)->baseUrl($base.'/api/shop/v1'));
        } catch (ConnectionException) {
            throw new PaymentGatewayException('NaiPay could not be reached. Please try again in a moment.');
        }

        if (! $response->successful()) {
            $message = (string) ($response->json('message') ?: 'NaiPay answered with an error ('.$response->status().').');
            throw new PaymentGatewayException($message);
        }

        return (array) $response->json();
    }
}
