<?php

use App\Http\Controllers\PaymentController;
use Illuminate\Support\Facades\Route;

// Example routes - add to your web.php
Route::get('/checkout', [PaymentController::class, 'checkout'])->name('checkout');
Route::post('/pay-with-eps', [PaymentController::class, 'pay'])->name('payment.initiate');

Route::get('/payment/success', [PaymentController::class, 'success'])->name('payment.success');
Route::get('/payment/fail', [PaymentController::class, 'fail'])->name('payment.fail');
Route::get('/payment/cancel', [PaymentController::class, 'cancel'])->name('payment.cancel');
