<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * La galerie de l'Accueil, remplie avec les 6 images d'origine (qui quittent page_images).
     */
    public function up(): void
    {
        Schema::create('gallery_images', function (Blueprint $table) {
            $table->id();
            $table->string('image_path')->nullable();
            $table->string('original_image')->nullable();
            $table->string('alt')->nullable();
            $table->unsignedInteger('position')->default(0);
            $table->timestamps();
        });

        $now = now();

        foreach (self::ORIGINAL_GALLERY as $index => $image) {
            DB::table('gallery_images')->insert([...$image, 'position' => $index + 1, 'created_at' => $now, 'updated_at' => $now]);
        }

        DB::table('page_images')->where('page', 'accueil')->whereIn('key', ['gallery_1', 'gallery_2', 'gallery_3', 'gallery_4', 'gallery_5', 'gallery_6'])->delete();
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('gallery_images');
    }

    /** La galerie du site d'origine, dans l'ordre d'affichage. */
    private const array ORIGINAL_GALLERY = [
        [
            'original_image' => 'Follio/Img/Accueil/Panorama.jpg',
            'alt' => 'Panorama',
        ],
        [
            'original_image' => 'Follio/Img/Accueil/Lac volcanique.jpg',
            'alt' => 'Lac',
        ],
        [
            'original_image' => 'Follio/Img/Accueil/Couche.jpg',
            'alt' => 'Coucher de soleil',
        ],
        [
            'original_image' => 'Follio/Img/Accueil/Vue 360.JPG',
            'alt' => 'Vue',
        ],
        [
            'original_image' => 'Follio/Img/Accueil/Nature.jpg',
            'alt' => 'Nature',
        ],
        [
            'original_image' => 'Follio/Img/Accueil/Randonne.jpg',
            'alt' => 'Sentier',
        ],
    ];
};
