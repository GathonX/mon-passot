<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * L'historique du contenu (voir App\Support\Admin\ContentHistory) : l'état d'un écran de l'admin mis de côté
     * avant chaque publication, annulation ou retour en arrière, et les points de restauration créés à la main.
     */
    public function up(): void
    {
        Schema::create('content_versions', function (Blueprint $table) {
            $table->id();
            $table->string('section', 40);
            $table->string('kind', 20);
            $table->string('label', 120)->nullable();
            $table->boolean('pinned')->default(false);
            $table->string('author', 100)->nullable();
            $table->json('summary')->nullable();
            $table->longText('payload');
            $table->text('files')->nullable();
            $table->timestamps();

            $table->index(['section', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('content_versions');
    }
};
