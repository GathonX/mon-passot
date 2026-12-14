<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * L'équipe de la page « Nous », remplie avec les 10 membres d'origine (photo et délai d'apparition d'origine).
     */
    public function up(): void
    {
        Schema::create('team_members', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('role', 160)->nullable();
            $table->string('photo_path')->nullable();
            $table->string('original_photo')->nullable();
            $table->string('facebook_url')->nullable();
            $table->string('linkedin_url')->nullable();
            $table->string('email', 150)->nullable();
            $table->unsignedTinyInteger('reveal_delay')->nullable();
            $table->unsignedInteger('position')->default(0);
            $table->timestamps();
        });

        $now = now();

        foreach (self::ORIGINAL_TEAM as $index => $member) {
            DB::table('team_members')->insert([...$member, 'position' => $index + 1, 'created_at' => $now, 'updated_at' => $now]);
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('team_members');
    }

    /** L'équipe du site d'origine, dans l'ordre d'affichage. */
    private const array ORIGINAL_TEAM = [
        ['name' => 'BOTRALAHY Caril Stipemitchite', 'role' => 'Directeur Exécutif', 'original_photo' => 'Follio/Img/Nous/BOTRALAHY Caril Stipemitchite  Directeur Exécutif.jpeg', 'reveal_delay' => 1],
        ['name' => 'TOMBOLAZA Nestor', 'role' => 'Responsable Accueil', 'original_photo' => 'Follio/Img/Nous/TOMBOLAZA Nestor  Responsable Accueil.jpeg', 'reveal_delay' => 1],
        ['name' => 'AVILAZA Donatien', 'role' => 'Responsable Logistique', 'original_photo' => 'Follio/Img/Nous/AVILAZA Donatien  Responsable Logistique.jpeg', 'reveal_delay' => 2],
        ['name' => 'ARISTIDE', 'role' => 'Gardien', 'original_photo' => 'Follio/Img/Nous/ARISTIDE  Gardien.jpeg', 'reveal_delay' => 2],
        ['name' => 'TOMBOANJARA Remi', 'role' => 'Jardinier', 'original_photo' => 'Follio/Img/Nous/TOMBOANJARA Remi  Jardinier.jpeg', 'reveal_delay' => 3],
        ['name' => 'TOMBOZARA Marie Viviane', 'role' => 'Femme de Ménage', 'original_photo' => 'Follio/Img/Nous/TOMBOZARA Marie Viviane  Femme de Ménage.jpeg', 'reveal_delay' => 3],
        ['name' => 'RAMAROSON Lisy', 'role' => 'Communication Marketing & Conservation', 'original_photo' => 'Follio/Img/Nous/RAMAROSON Lisy Responsable Communication Marketing et Conservation.jpeg', 'reveal_delay' => 1],
        ['name' => 'ZAFITOMBO Trefy Amondine', 'role' => 'Agent d\'accueil', 'original_photo' => 'Follio/Img/Nous/ZAFITOMBO Trefy Amondine  Agent d\'accueil.jpeg', 'reveal_delay' => 2],
        ['name' => 'SAMBOBELO Marius', 'role' => 'Jardinier', 'original_photo' => 'Follio/Img/Nous/SAMBOBELO Marius  Jardinier.jpeg', 'reveal_delay' => 3],
        ['name' => 'SOAMANJARY Pascalina Danis', 'role' => 'Gardienne CSB', 'original_photo' => 'Follio/Img/Nous/SOAMANJARY Pascalina Danis.jpeg', 'reveal_delay' => 3],
    ];
};
