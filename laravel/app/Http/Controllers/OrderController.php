<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Payments\CheckOrder;
use App\Payments\OrderView;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\StreamedEvent;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

class OrderController extends Controller
{
    /** GET /api/orders: the most recent orders, newest first. */
    public function index(): JsonResponse
    {
        return response()->json(Order::latest('id')->limit(10)->get()->map(fn (Order $order) => OrderView::of($order)));
    }

    /** POST /api/orders {amount}: a new unpaid order. M-Pesa takes whole shillings, 1 to 250,000 per transaction. */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate(['amount' => ['required', 'integer', 'min:1', 'max:250000']]);
        $order = Order::create(['reference' => 'ORD-'.strtoupper(Str::random(6)), 'amount' => $data['amount']]);

        return response()->json(OrderView::of($order->refresh()), 201);
    }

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


    /** Paid, failed or under review: nothing more will change, so the stream can end. */
    private static function isFinal(array $view): bool
    {
        return $view['status'] === 'paid'
            || ($view['payment']['status'] ?? null) === 'failed'
            || ($view['payment']['review'] ?? null) !== null;
    }

    /** GET /api/orders/{order}/events: Server-Sent Events, a `status` event whenever OrderView::of($order) changes. */
    public function events(Order $order): StreamedResponse
    {
        // Sends the current state at once, then re-reads the order every second and sends only changes. Ends when the
        // state is final or after stream_seconds (the browser's EventSource then reconnects and gets the current state).
        return response()->eventStream(function () use ($order) {
            $deadline = now()->addSeconds(config('mpesa.stream_seconds'));

            $view = OrderView::of($order->refresh());
            yield new StreamedEvent(event: 'status', data: $view);

            $last = $view;
            while (! self::isFinal($view) && now()->lt($deadline)) {
                sleep(1);
                $view = OrderView::of($order->refresh());
                if ($view !== $last) {
                    yield new StreamedEvent(event: 'status', data: $view);
                    $last = $view;
                }
            }
        }, endStreamWith: null);
    }
}
