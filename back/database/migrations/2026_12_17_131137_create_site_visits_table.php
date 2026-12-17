<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Les pages vues du site public, sans aucune donnée personnelle : ni adresse IP, ni cookie. Le « visiteur » est une empreinte
     * qui change chaque jour (voir App\Http\Controllers\Api\VisitController) : on sait combien de personnes sont venues un jour
     * donné, jamais qui, et on ne peut pas les suivre d'un jour à l'autre.
     */
    public function up(): void
    {
        Schema::create('site_visits', function (Blueprint $table) {
            $table->id();
            // Le jour (heure de Madagascar).
            $table->date('visited_on');
            // La page (Accueil, Nous... ; « index » : la page carte).
            $table->string('page', 20);
            // Empreinte du visiteur pour ce jour seulement.
            $table->string('visitor', 16);
            // Le site d'où vient le visiteur (nom de domaine seulement), vide : accès direct.
            $table->string('referrer', 120)->nullable();
            // mobile | tablet | desktop
            $table->string('device', 10);
            // La langue de l'appareil du visiteur : fr, en, pl, it, de, ou « other ».
            $table->string('lang', 5);
            // Le pays, déduit du fuseau horaire de l'appareil (code à 2 lettres), vide si inconnu.
            $table->string('country', 2)->nullable();

            $table->index(['visited_on', 'visitor']);
            $table->index(['visited_on', 'page']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('site_visits');
    }
};
