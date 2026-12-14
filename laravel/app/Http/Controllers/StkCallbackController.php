<?php

namespace App\Http\Controllers;

use App\Payments\SaveMessage;
use App\Payments\StkCallback;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

class StkCallbackController extends Controller
{
    /** Save it, say "got it", then do the work later. If saving fails, the error reaches Safaricom: we never accept what we didn't keep. */
    public function __invoke(Request $request, string $token, SaveMessage $save): JsonResponse
    {
        abort_unless(hash_equals((string) config('mpesa.callback_token'), $token), 404);

        try {
            $callback = StkCallback::fromPayload($request->json()->all());
        } catch (InvalidArgumentException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }
        $save->handle($callback, $request->json()->all());

        return response()->json(['ResultCode' => 0, 'ResultDesc' => 'Accepted']);
    }
}
