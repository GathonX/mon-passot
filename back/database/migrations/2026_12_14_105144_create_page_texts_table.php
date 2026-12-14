<?php

use App\Support\PageTexts;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Les textes des pages du site, remplis avec les textes d'origine (config/page_texts/).
     */
    public function up(): void
    {
        Schema::create('page_texts', function (Blueprint $table) {
            $table->id();
            $table->string('page', 40);
            $table->string('key', 60);
            $table->text('value')->nullable();
            $table->text('value_en')->nullable();
            $table->text('value_pl')->nullable();
            $table->text('value_it')->nullable();
            $table->text('value_de')->nullable();
            $table->timestamps();

            $table->unique(['page', 'key']);
        });

        PageTexts::insertMissingDefaults();
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('page_texts');
    }
};
