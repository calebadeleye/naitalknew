<?php

namespace App\Console\Commands;

use App\Http\Controllers\Api\Public\PaymentGatewayController;
use App\Models\Payment;
use Illuminate\Console\Command;

/**
 * Asks NaiPay about pending NaiPay payments, in case its ping never arrived. A bank transfer to NaiPay
 * can take a while; after 3 days an unpaid one is left alone (the client can start a new one).
 */
class NaipaySyncPayments extends Command
{
    protected $signature = 'payments:naipay-sync';

    protected $description = 'Settle pending NaiPay payments that NaiPay has confirmed';

    public function handle(PaymentGatewayController $controller): int
    {
        $payments = Payment::query()->where('gateway', 'naipay')->where('status', 'pending')
            ->where('created_at', '>', now()->subDays(3))->orderBy('id')->limit(100)->get();

        foreach ($payments as $payment) {
            app()->call([$controller, 'settleNaipay'], ['payment' => $payment]);
        }
        $this->info($payments->count().' checked');

        return self::SUCCESS;
    }
}
