<?php

use App\Http\Controllers\Admin\AccountController;
use App\Http\Controllers\Admin\AuthController;
use App\Http\Controllers\Admin\BackupController;
use App\Http\Controllers\Admin\DraftController;
use App\Http\Controllers\Admin\HelpController;
use App\Http\Controllers\Admin\HistoryController;
use App\Http\Controllers\Admin\ListController;
use App\Http\Controllers\Admin\MessageController;
use App\Http\Controllers\Admin\NotificationController;
use App\Http\Controllers\Admin\PreviewController;
use App\Http\Controllers\Admin\SearchController;
use App\Http\Controllers\Admin\SectionController;
use App\Http\Controllers\Admin\TranslationController;
use App\Http\Controllers\Admin\VisitStatsController;
use App\Http\Controllers\Api\ContactMessageController;
use App\Http\Controllers\Api\VisitController;
use Illuminate\Support\Facades\Route;

/*
 * API du site (préfixe /api), appelée en JavaScript par les pages de front/.
 */

// --- Public (consommé par le site) ---
Route::post('/contact', [ContactMessageController::class, 'store'])
    ->middleware('throttle:contact-form')
    ->name('contact.store');

// Une page vue du site (sans donnée personnelle : voir VisitController).
Route::post('/visits', [VisitController::class, 'store'])
    ->middleware('throttle:120,1')
    ->name('visits.store');

// --- Administration (pages de front/admin/) ---
Route::prefix('admin')->name('admin.')->group(function () {
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:admin-login')->name('login');

    // Le téléchargement de la sauvegarde : un lien temporaire signé (voir BackupController::link), ouvert par le navigateur lui-même.
    Route::get('/backup/download', [BackupController::class, 'download'])->middleware(['signed:relative', 'throttle:12,1'])->name('backup.download');

    Route::middleware('auth:sanctum')->group(function () {
        Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
        Route::get('/me', [AuthController::class, 'me'])->name('me');
        Route::put('/account', [AccountController::class, 'update'])->name('account.update');

        Route::get('/sections', [SectionController::class, 'index'])->name('sections.index');
        Route::get('/sections/{section}', [SectionController::class, 'show'])->name('sections.show');
        Route::put('/sections/{section}/texts', [SectionController::class, 'updateTexts'])->name('sections.texts');
        Route::post('/sections/{section}/images/{key}', [SectionController::class, 'updateImage'])->name('sections.image');
        Route::put('/settings', [SectionController::class, 'updateSettings'])->name('settings.update');

        Route::get('/lists/{type}', [ListController::class, 'index'])->name('lists.index');
        Route::post('/lists/{type}', [ListController::class, 'store'])->name('lists.store');
        Route::put('/lists/{type}/order', [ListController::class, 'order'])->name('lists.order');
        Route::post('/lists/{type}/{id}', [ListController::class, 'update'])->whereNumber('id')->name('lists.update');
        Route::delete('/lists/{type}/{id}', [ListController::class, 'destroy'])->whereNumber('id')->name('lists.destroy');
        Route::post('/lists/{type}/{id}/restore', [ListController::class, 'restore'])->whereNumber('id')->name('lists.restore');

        Route::get('/drafts', [DraftController::class, 'index'])->name('drafts.index');
        Route::post('/drafts/publish', [DraftController::class, 'publish'])->name('drafts.publish');
        Route::post('/drafts/discard', [DraftController::class, 'discard'])->name('drafts.discard');
        Route::get('/preview', [PreviewController::class, 'index'])->name('preview');

        Route::get('/history', [HistoryController::class, 'index'])->name('history.index');
        Route::post('/history/points', [HistoryController::class, 'createPoint'])->name('history.points');
        Route::post('/history/{version}/restore', [HistoryController::class, 'restore'])->whereNumber('version')->name('history.restore');
        Route::patch('/history/{version}', [HistoryController::class, 'update'])->whereNumber('version')->name('history.update');
        Route::delete('/history/{version}', [HistoryController::class, 'destroy'])->whereNumber('version')->name('history.destroy');
        Route::get('/backup/info', [BackupController::class, 'info'])->name('backup.info');
        Route::post('/backup/link', [BackupController::class, 'link'])->name('backup.link');

        Route::get('/messages', [MessageController::class, 'index'])->name('messages.index');
        Route::get('/messages/non-lus', [MessageController::class, 'unread'])->name('messages.unread');
        Route::delete('/messages/indesirables', [MessageController::class, 'destroySpam'])->name('messages.destroy-spam');
        Route::get('/messages/{id}', [MessageController::class, 'show'])->whereNumber('id')->name('messages.show');
        Route::patch('/messages/{id}', [MessageController::class, 'update'])->whereNumber('id')->name('messages.update');
        Route::delete('/messages/{id}', [MessageController::class, 'destroy'])->whereNumber('id')->name('messages.destroy');

        Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
        Route::post('/notifications/read-all', [NotificationController::class, 'readAll'])->name('notifications.read-all');
        Route::post('/notifications/{notification}/read', [NotificationController::class, 'read'])->name('notifications.read');
        Route::delete('/notifications', [NotificationController::class, 'destroyAll'])->name('notifications.destroy-all');
        Route::delete('/notifications/{notification}', [NotificationController::class, 'destroy'])->name('notifications.destroy');
        Route::get('/notifications/recipients', [NotificationController::class, 'recipients'])->name('notifications.recipients');
        Route::put('/notifications/recipients', [NotificationController::class, 'updateRecipients'])->name('notifications.recipients.update');
        Route::post('/notifications/recipients/test', [NotificationController::class, 'test'])->middleware('throttle:5,1')->name('notifications.recipients.test');

        Route::get('/search', SearchController::class)->name('search');
        Route::get('/help', HelpController::class)->name('help');

        Route::get('/visits', [VisitStatsController::class, 'index'])->name('visits.index');

        Route::get('/translations', [TranslationController::class, 'index'])->name('translations.index');
        Route::put('/translations', [TranslationController::class, 'update'])->name('translations.update');
        Route::post('/translations/machine', [TranslationController::class, 'machine'])->middleware('throttle:120,1')->name('translations.machine');
        Route::post('/translations/kept-words', [TranslationController::class, 'storeKeptWord'])->name('translations.kept-words.store');
        Route::delete('/translations/kept-words/{keptWord}', [TranslationController::class, 'destroyKeptWord'])->name('translations.kept-words.destroy');
    });
});
