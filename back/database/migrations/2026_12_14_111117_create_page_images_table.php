<?php

use App\Support\PageImages;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Les images des pages du site (config/page_images/). Chaque image reçoit sa ligne, sans image envoyée :
     * la page garde ainsi son image d'origine tant que l'admin n'en change pas.
     */
    public function up(): void
    {
        Schema::create('page_images', function (Blueprint $table) {
            $table->id();
            $table->string('page', 40);
            $table->string('key', 60);
            $table->string('path')->nullable();
            $table->string('alt')->nullable();
            $table->timestamps();

            $table->unique(['page', 'key']);
        });

        PageImages::insertMissingDefaults();
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('page_images');
    }
};
