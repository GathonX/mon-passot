<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Les contenus d'une seule ligne par élément (textes, images, coordonnées). */
    private const array SINGLE_TABLES = ['page_texts', 'page_images', 'settings'];

    /** Les listes, dont les éléments s'ajoutent et se suppriment. */
    private const array LIST_TABLES = ['team_members', 'partners', 'circuits', 'products', 'gallery_images'];

    /**
     * Brouillon → aperçu → publication (voir App\Models\Concerns\HasDraft) : une modification faite dans l'admin
     * est rangée dans `draft` jusqu'à sa publication. Un élément de liste ajouté n'est pas public avant la
     * publication (`is_published`) ; un élément supprimé reste public jusqu'à la publication (`pending_delete`).
     */
    public function up(): void
    {
        foreach ([...self::SINGLE_TABLES, ...self::LIST_TABLES] as $table) {
            Schema::table($table, function (Blueprint $table) {
                $table->json('draft')->nullable();
            });
        }

        foreach (self::LIST_TABLES as $table) {
            Schema::table($table, function (Blueprint $table) {
                $table->boolean('is_published')->default(true);
                $table->boolean('pending_delete')->default(false);
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        foreach (self::LIST_TABLES as $table) {
            Schema::table($table, function (Blueprint $table) {
                $table->dropColumn(['is_published', 'pending_delete']);
            });
        }

        foreach ([...self::SINGLE_TABLES, ...self::LIST_TABLES] as $table) {
            Schema::table($table, function (Blueprint $table) {
                $table->dropColumn('draft');
            });
        }
    }
};
