<?php

use App\Http\Controllers\PayOrderController;
use App\Http\Controllers\StkCallbackController;
use Illuminate\Support\Facades\Route;

Route::post('/mpesa/{token}/stk-callback', StkCallbackController::class);
Route::post('/orders/{order}/pay', PayOrderController::class);
