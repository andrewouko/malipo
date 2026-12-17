<?php

use App\Http\Controllers\OrderController;
use App\Http\Controllers\PayOrderController;
use App\Http\Controllers\StkCallbackController;
use Illuminate\Support\Facades\Route;

Route::get('/health', fn () => ['ok' => true]); // for the web app's connection check

Route::post('/mpesa/{token}/stk-callback', StkCallbackController::class);
Route::post('/orders/{order}/pay', PayOrderController::class);
Route::get('/orders', [OrderController::class, 'index']);
Route::post('/orders', [OrderController::class, 'store']);
Route::get('/orders/{order}', [OrderController::class, 'show']);
Route::get('/orders/{order}/events', [OrderController::class, 'events']);
Route::post('/orders/{order}/check', [OrderController::class, 'check']);
