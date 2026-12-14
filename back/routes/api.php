<?php

use App\Http\Controllers\Api\ContactMessageController;
use Illuminate\Support\Facades\Route;

/*
 * API du site (préfixe /api), appelée en JavaScript par les pages de front/.
 */

// --- Public (consommé par le site) ---
Route::post('/contact', [ContactMessageController::class, 'store'])
    ->middleware('throttle:contact-form')
    ->name('contact.store');
