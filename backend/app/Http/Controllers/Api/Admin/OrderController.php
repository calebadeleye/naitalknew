<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Services\Billing\OrderCancellationService;
use Illuminate\Http\Request;

class OrderController extends Controller
{
    public function cancel(Request $request, Order $order, OrderCancellationService $cancellation)
    {
        $payload = $request->validate(['reason' => ['required', 'string', 'max:1000']]);

        $order = $cancellation->cancel($order, $request->user(), $payload['reason']);

        return response()->json(['message' => "Order {$order->order_number} cancelled.", 'order' => ['order_number' => $order->order_number, 'status' => $order->status]]);
    }
}
