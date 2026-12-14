<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        /*
         * Le site public est écrit en HTML dans le dossier front/ (à côté de back/).
         * Laravel lit ces pages comme des vues Blade : un fichier front/Accueil.html
         * devient la vue « Accueil ». Le HTML reste du HTML ; on pourra y glisser
         * des repères Blade ({{ ... }}) pour les contenus gérés depuis l'admin.
         */
        View::addLocation(base_path('../front'));
        View::addExtension('html', 'blade');

        // Formulaire de contact : 5 messages par minute et par adresse IP.
        // Le code « rate_limited » est traduit par la page Contact (msg_rate).
        RateLimiter::for('contact-form', fn (Request $request): Limit => Limit::perMinute(5)
            ->by($request->ip())
            ->response(fn (): JsonResponse => response()->json([
                'success' => false,
                'code' => 'rate_limited',
                'message' => 'Trop de messages envoyés. Réessayez dans quelques minutes.',
            ], 429)));
    }
}
