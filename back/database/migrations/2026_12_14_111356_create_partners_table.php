<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Les partenaires du pied de page, remplis avec les 3 logos d'origine.
     */
    public function up(): void
    {
        Schema::create('partners', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('logo_path')->nullable();
            $table->string('original_logo')->nullable();
            $table->unsignedInteger('position')->default(0);
            $table->timestamps();
        });

        $now = now();

        foreach (['Follio/Logo/Commune.jpg', 'Follio/Logo/ORTNB.png', 'Follio/Logo/CLBA.jfif'] as $index => $logo) {
            DB::table('partners')->insert([
                'name' => 'Logo partenaire '.($index + 1),
                'original_logo' => $logo,
                'position' => $index + 1,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('partners');
    }
};
