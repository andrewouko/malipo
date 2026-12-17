<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Payments\NoPublicUrl;
use App\Payments\RequestPayment;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;
use RuntimeException;

class PayOrderController extends Controller
{
    public function __invoke(Request $request, Order $order, RequestPayment $requestPayment): JsonResponse
    {
        $data = $request->validate(['phone' => ['required', 'string', 'max:20']]);

        try {
            $paymentRequest = $requestPayment->handle($order, $data['phone']);
        } catch (InvalidArgumentException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        } catch (NoPublicUrl|ConnectionException $e) {
            // Our side can't take a payment right now (no tunnel, or a service unreachable): nothing was sent.
            report($e);

            return response()->json(['error' => 'Payments are unavailable right now. Try again in a moment.'], 503);
        } catch (RuntimeException $e) {
            report($e);

            return response()->json(['error' => 'M-Pesa did not accept the request. Try again.'], 502);
        }

        return response()->json([
            'checkout_request_id' => $paymentRequest->checkout_request_id,
            'status' => $paymentRequest->status,
        ], 202);
    }
}
