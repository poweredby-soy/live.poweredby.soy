<?php

use App\Http\Controllers\DashboardController;
use App\Http\Controllers\PushSubscriptionController;
use Illuminate\Support\Facades\Route;

Route::get('/', DashboardController::class)->name('dashboard');

Route::middleware('throttle:10,1')->controller(PushSubscriptionController::class)->group(function () {
    Route::post('/push-subscriptions', 'store')->name('push-subscriptions.store');
    Route::delete('/push-subscriptions', 'destroy')->name('push-subscriptions.destroy');
});
