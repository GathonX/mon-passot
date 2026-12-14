<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Laravel\Sanctum\Sanctum;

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

        // Connexion à l'administration : quelques essais par minute et par adresse IP.
        RateLimiter::for('admin-login', fn (Request $request): Limit => Limit::perMinute((int) config('admin.login_attempts_per_minute'))
            ->by($request->ip())
            ->response(fn (): JsonResponse => response()->json([
                'message' => 'Trop de tentatives de connexion. Patientez une minute avant de réessayer.',
            ], 429)));

        // Une session de l'administration restée sans activité trop longtemps est fermée (config/admin.php).
        // Sanctum vérifie le jeton avant de noter sa nouvelle utilisation : last_used_at est encore celle d'avant.
        Sanctum::authenticateAccessTokensUsing(fn (Model $token, bool $isValid): bool => $isValid
            && ($token->last_used_at === null || $token->last_used_at->gt(now()->subMinutes((int) config('admin.idle_logout_minutes')))));
    }
}
