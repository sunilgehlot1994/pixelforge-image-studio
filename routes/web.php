<?php

use App\Http\Controllers\AdminReportController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\CreditController;
use App\Http\Controllers\GenerationController;
use App\Http\Controllers\PixelforgeWebhookController;
use Illuminate\Support\Facades\Route;

Route::get('/', fn() => to_route('studio'));
Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:5,1')->name('login.store');
    Route::get('/register', [AuthController::class, 'showRegister'])->name('register');
    Route::post('/register', [AuthController::class, 'register'])->name('register.store');
});
Route::post('/webhooks/pixelforge', PixelforgeWebhookController::class)->name('webhooks.pixelforge');
Route::middleware('auth')->group(function () {
    Route::get('/admin/report', AdminReportController::class)->name('admin.report');
    Route::post('/credits/buy', [CreditController::class, 'purchase'])->middleware('throttle:10,1')->name('credits.buy');
    Route::get('/studio', [GenerationController::class, 'index'])->name('studio');
    Route::get('/generations/{id}', [GenerationController::class, 'show'])->whereUuid('id')->name('generations.show');
    Route::post('/generations', [GenerationController::class, 'store'])->middleware('throttle:10,1')->name('generations.store');
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
});
