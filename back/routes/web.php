<?php

use App\Http\Controllers\PageController;
use Illuminate\Support\Facades\Route;

/*
 * Site public : les pages HTML de front/, avec les mêmes adresses que le site d'origine.
 * Les fichiers statiques (Css/, Follio/) sont servis directement par le serveur web
 * depuis public/ (liens vers front/, créés par « php artisan storage:link »).
 */
Route::get('/', [PageController::class, 'home'])->name('home');

Route::get('/sitemap.xml', [PageController::class, 'sitemap'])->name('sitemap');

Route::get('/{page}.html', [PageController::class, 'show'])
    ->where('page', implode('|', array_keys(PageController::PAGES)))
    ->name('page');
