<?php

use App\Http\Controllers\Admin\AuthController;
use App\Http\Controllers\Api\ContactMessageController;
use Illuminate\Support\Facades\Route;

/*
 * API du site (préfixe /api), appelée en JavaScript par les pages de front/.
 */

// --- Public (consommé par le site) ---
Route::post('/contact', [ContactMessageController::class, 'store'])
    ->middleware('throttle:contact-form')
    ->name('contact.store');

// --- Administration (pages de front/admin/) ---
Route::prefix('admin')->name('admin.')->group(function () {
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:admin-login')->name('login');

    Route::middleware('auth:sanctum')->group(function () {
        Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
        Route::get('/me', [AuthController::class, 'me'])->name('me');
    });
});
