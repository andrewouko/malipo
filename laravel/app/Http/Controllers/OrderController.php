<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Payments\CheckOrder;
use App\Payments\OrderView;
use Illuminate\Http\JsonResponse;

class OrderController extends Controller
{
    /** GET /api/orders/{order}: read only. */
    public function show(Order $order): JsonResponse
    {
        return response()->json(OrderView::of($order));
    }

    /** POST /api/orders/{order}/check: may record a failed payment, so not a GET. */
    public function check(Order $order, CheckOrder $checkOrder): JsonResponse
    {
        $safaricom = $checkOrder->handle($order);

        return response()->json(OrderView::of($order->refresh()) + ['safaricom' => $safaricom]);
    }
}
