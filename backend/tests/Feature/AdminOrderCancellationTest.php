<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Client;
use App\Models\Domain;
use App\Models\DomainOrder;
use App\Models\HostingService;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use App\Services\Domains\SpaceshipDomainAvailabilityService;
use App\Services\Payments\ReconcileInvoicePaymentService;
use App\Services\Wallet\WalletService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreatesDomainFixtures;
use Tests\Concerns\FakesIspConfig;
use Tests\TestCase;

class AdminOrderCancellationTest extends TestCase
{
    use CreatesDomainFixtures, FakesIspConfig, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->fakeIspConfig();
        $this->seed();
        $this->activateDomainPricing('.com.ng');
    }

    /** Hosting plus a brand-new .com.ng name, not paid for yet. */
    private function placeOrder(string $token, string $domain = 'newshop.com.ng'): Order
    {
        cache()->flush();
        $this->mock(SpaceshipDomainAvailabilityService::class, function ($mock): void {
            $mock->shouldReceive('wasRecentlyVerifiedAvailable')->andReturn(true);
        });

        $this->withToken($token)->postJson('/api/v1/client/orders/cart', ['terms_accepted' => true, 'lines' => [
            ['type' => 'hosting', 'plan_slug' => 'business-website-care', 'primary_domain' => $domain, 'register_domain' => true],
        ]])->assertCreated();

        return Order::query()->latest('id')->firstOrFail();
    }

    private function asAdmin(): void
    {
        $this->app['auth']->forgetGuards();
        $this->withoutToken();
        Sanctum::actingAs(User::query()->where('role', 'super_admin')->firstOrFail());
    }

    private function asClient(Client $client): void
    {
        $this->app['auth']->forgetGuards();
        $this->withoutToken();
        Sanctum::actingAs($client->user);
    }

    private function cancel(Order $order)
    {
        $this->asAdmin();

        return $this->postJson("/api/v1/admin/orders/{$order->order_number}/cancel", ['reason' => 'Ordered by mistake']);
    }

    public function test_an_unpaid_order_and_everything_waiting_on_it_is_cancelled(): void
    {
        ['token' => $token, 'client' => $client] = $this->registerVerifiedDomainClient('cancel@example.test');
        $order = $this->placeOrder($token);

        $this->cancel($order)->assertOk()->assertJsonPath('order.status', 'cancelled');

        $invoice = Invoice::query()->where('order_id', $order->id)->firstOrFail();
        $this->assertSame('cancelled', $order->fresh()->status);
        $this->assertSame('cancelled', $invoice->status);
        $this->assertSame(0, $invoice->payableKobo());
        $this->assertSame('cancelled', HostingService::query()->where('order_id', $order->id)->value('status'));
        $this->assertSame('cancelled', DomainOrder::query()->where('order_id', $order->id)->value('status'));

        $domain = Domain::query()->where('domain_name', 'newshop.com.ng')->firstOrFail();
        $this->assertSame('cancelled', $domain->status);
        $this->assertNull($domain->linked_hosting_service_id);

        $log = AuditLog::query()->where('action', 'order_cancelled')->firstOrFail();
        $this->assertSame('Ordered by mistake', $log->reason);
        $this->assertSame($order->order_number, $log->supporting_reference);

        $this->cancel($order)->assertStatus(422);

        $this->asClient($client);
        $this->assertSame([], $this->getJson('/api/v1/client/domains')->assertOk()->json('data'));
        $this->postJson("/api/v1/client/invoices/{$invoice->invoice_number}/pay/bank-transfer")->assertStatus(422);
        $this->getJson("/api/v1/client/invoices/{$invoice->invoice_number}")->assertOk()->assertJsonPath('outstanding_amount_kobo', 0);
    }

    public function test_the_same_domain_can_be_ordered_again(): void
    {
        ['token' => $token] = $this->registerVerifiedDomainClient('again@example.test');
        $first = $this->placeOrder($token);
        $this->cancel($first)->assertOk();

        $this->app['auth']->forgetGuards();
        $second = $this->placeOrder($token);

        $this->assertNotSame($first->id, $second->id);
        $domain = Domain::query()->where('domain_name', 'newshop.com.ng')->sole();
        $this->assertSame(['pending', 'pending_payment'], [$domain->status, $domain->registration_status]);
        $this->assertSame('cancelled', $first->fresh()->status);
    }

    public function test_a_domain_the_client_already_owns_is_left_alone(): void
    {
        ['token' => $token, 'client' => $client] = $this->registerVerifiedDomainClient('owned@example.test');
        $this->withToken($token)->postJson('/api/v1/client/orders/cart', ['terms_accepted' => true, 'lines' => [
            ['type' => 'hosting', 'plan_slug' => 'business-website-care', 'primary_domain' => 'mine.com'],
        ]])->assertCreated();

        $this->cancel(Order::query()->latest('id')->firstOrFail())->assertOk();

        $domain = Domain::query()->where('client_id', $client->id)->sole();
        $this->assertSame('active', $domain->status);
        $this->assertNull($domain->linked_hosting_service_id);
    }

    public function test_wallet_money_already_used_goes_back_once(): void
    {
        ['token' => $token, 'client' => $client] = $this->registerVerifiedDomainClient('wallet@example.test');
        $order = $this->placeOrder($token);
        $invoice = $order->invoice()->firstOrFail();
        app(WalletService::class)->credit($client, 500_000, 'wallet_topup');

        $this->asClient($client);
        $this->postJson("/api/v1/client/invoices/{$invoice->invoice_number}/pay/wallet")->assertOk();
        $this->assertSame(0, (int) app(WalletService::class)->walletFor($client)->balance_kobo);

        $this->cancel($order)->assertOk();
        $this->cancel($order)->assertStatus(422);
        $this->assertSame(500_000, (int) app(WalletService::class)->walletFor($client)->balance_kobo);
    }

    public function test_a_payment_that_lands_after_cancelling_goes_to_the_wallet_and_does_not_revive_the_order(): void
    {
        ['token' => $token, 'client' => $client] = $this->registerVerifiedDomainClient('late@example.test');
        $order = $this->placeOrder($token);
        $invoice = $order->invoice()->firstOrFail();
        $payment = Payment::query()->create([
            'client_id' => $client->id, 'invoice_id' => $invoice->id, 'gateway' => 'paystack',
            'reference' => 'PAY-LATE', 'status' => 'pending', 'amount_kobo' => $invoice->total_kobo, 'currency' => 'NGN',
        ]);
        $this->cancel($order)->assertOk();
        $this->assertSame('pending', $payment->fresh()->status);

        foreach ([1, 2] as $delivery) {
            app(ReconcileInvoicePaymentService::class)->reconcile($invoice, $payment, (int) $invoice->total_kobo, 'paystack');
        }

        $this->assertSame((int) $invoice->total_kobo, (int) app(WalletService::class)->walletFor($client)->balance_kobo);
        $this->assertSame('cancelled', $invoice->fresh()->status);
        $this->assertSame('cancelled', $order->fresh()->status);
        $this->assertSame('cancelled', HostingService::query()->where('order_id', $order->id)->value('status'));
    }

    public function test_paid_orders_and_ones_with_proof_to_review_are_refused(): void
    {
        ['token' => $token, 'client' => $client] = $this->registerVerifiedDomainClient('paid@example.test');
        $order = $this->placeOrder($token);
        $invoice = $order->invoice()->firstOrFail();
        $payment = $invoice->openBankTransferPayment('pending_review', (int) $invoice->total_kobo);

        $this->cancel($order)->assertStatus(422)->assertJsonPath('message', 'The client has sent proof of payment for this order. Approve or reject it under Payments first.');
        $this->assertSame('pending_payment', $order->fresh()->status);

        app(ReconcileInvoicePaymentService::class)->reconcile($invoice, $payment, (int) $invoice->total_kobo, 'bank_transfer');
        $this->cancel($order)->assertStatus(422)->assertJsonPath('message', "This order has been paid, so it can't be cancelled here.");
        $this->assertSame('completed', $order->fresh()->status);
    }

    public function test_a_reason_is_required_and_clients_cannot_cancel(): void
    {
        ['token' => $token, 'client' => $client] = $this->registerVerifiedDomainClient('noreason@example.test');
        $order = $this->placeOrder($token);

        $this->asAdmin();
        $this->postJson("/api/v1/admin/orders/{$order->order_number}/cancel")->assertStatus(422);
        $this->assertSame($order->order_number, $this->getJson('/api/v1/admin/domain-orders')->assertOk()->json('data.0.order_number'));

        $rows = $this->getJson('/api/v1/admin/orders')->assertOk()->assertJsonPath('meta.total', Order::query()->count())->json('data');
        $row = collect($rows)->firstWhere('order_number', $order->order_number);
        $this->assertSame([$order->order_number, 'newshop.com.ng', 'pending_payment'], [$row['order_number'], $row['domain'], $row['status']]);
        $this->assertSame('Domain Test Client', $row['client']['name']);

        $this->asClient($client);
        $this->postJson("/api/v1/admin/orders/{$order->order_number}/cancel", ['reason' => 'x'])->assertForbidden();
        $this->assertSame('pending_payment', $order->fresh()->status);
    }
}
