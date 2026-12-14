<?php

namespace App\Providers;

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
    }
}
