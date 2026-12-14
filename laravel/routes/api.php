<?php

use App\Http\Controllers\StkCallbackController;
use Illuminate\Support\Facades\Route;

Route::post('/mpesa/{token}/stk-callback', StkCallbackController::class);
