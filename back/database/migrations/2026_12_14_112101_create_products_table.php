<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Les produits de l'artisanat (page « Produits »), remplis avec les 3 produits d'origine. Leurs textes (5 langues)
     * quittent page_texts et leurs images page_images.
     */
    public function up(): void
    {
        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->string('image_path')->nullable();
            $table->string('original_image')->nullable();
            $table->string('alt')->nullable();
            $table->json('title');
            $table->json('text');
            $table->unsignedInteger('position')->default(0);
            $table->timestamps();
        });

        $now = now();

        foreach (self::ORIGINAL_PRODUCTS as $index => $product) {
            DB::table('products')->insert([
                'original_image' => $product['original_image'],
                'alt' => $product['alt'],
                'title' => json_encode($product['title'], JSON_UNESCAPED_UNICODE),
                'text' => json_encode($product['text'], JSON_UNESCAPED_UNICODE),
                'position' => $index + 1,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        DB::table('page_texts')->where('page', 'produits')->whereIn('key', ['art1_title', 'art1_text', 'art2_title', 'art2_text', 'art3_title', 'art3_text'])->delete();
        DB::table('page_images')->where('page', 'produits')->whereIn('key', ['crafts_1', 'crafts_2', 'crafts_3'])->delete();
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('products');
    }

    /** Les produits du site d'origine, dans l'ordre d'affichage (textes : fr, en, pl, it, de). */
    private const array ORIGINAL_PRODUCTS = [
        [
            'original_image' => 'Follio/Img/Produits/Sculpture.jpg',
            'alt' => 'Sculptures en bois',
            'title' => [
                'fr' => 'Sculptures en bois',
                'en' => 'Wood carvings',
                'pl' => 'Rzeźby w drewnie',
                'it' => 'Sculture in legno',
                'de' => 'Holzschnitzereien',
            ],
            'text' => [
                'fr' => 'Objets en palissandre sculptés à la main, transmis de génération en génération.',
                'en' => 'Hand-carved rosewood objects, passed down from generation to generation.',
                'pl' => 'Ręcznie rzeźbione przedmioty z palisandru, przekazywane z pokolenia na pokolenie.',
                'it' => 'Oggetti in palissandro intagliati a mano, tramandati di generazione in generazione.',
                'de' => 'Handgeschnitzte Palisanderobjekte, von Generation zu Generation weitergegeben.',
            ],
        ],
        [
            'original_image' => 'Follio/Img/Produits/Madagascarjpg.jpg',
            'alt' => 'Bijoux faits main',
            'title' => [
                'fr' => 'Bijoux faits main',
                'en' => 'Handmade jewelry',
                'pl' => 'Ręcznie robiona biżuteria',
                'it' => 'Gioielli fatti a mano',
                'de' => 'Handgemachter Schmuck',
            ],
            'text' => [
                'fr' => 'Bijoux en graines naturelles et raphia, créés par les artisans de la région.',
                'en' => 'Jewelry made from natural seeds and raffia, created by local artisans.',
                'pl' => 'Biżuteria z naturalnych nasion i rafii, tworzona przez lokalnych rzemieślników.',
                'it' => 'Gioielli in semi naturali e rafia, creati dagli artigiani della regione.',
                'de' => 'Schmuck aus natürlichen Samen und Raffia, hergestellt von lokalen Handwerkern.',
            ],
        ],
        [
            'original_image' => 'Follio/Img/Produits/Savoir faire.jpg',
            'alt' => 'Tissus traditionnels',
            'title' => [
                'fr' => 'Tissus traditionnels',
                'en' => 'Traditional fabrics',
                'pl' => 'Tradycyjne tkaniny',
                'it' => 'Tessuti tradizionali',
                'de' => 'Traditionelle Stoffe',
            ],
            'text' => [
                'fr' => 'Tissus en raphia et coton, témoins du savoir-faire textile malgache.',
                'en' => 'Raffia and cotton fabrics, witnesses of Malagasy textile craftsmanship.',
                'pl' => 'Tkaniny z rafii i bawełny, świadkowie malgaskiego rzemiosła tekstylnego.',
                'it' => 'Tessuti in rafia e cotone, testimoni dell\'artigianato tessile malgascio.',
                'de' => 'Raffia- und Baumwollstoffe, Zeugen des madagassischen Textilhandwerks.',
            ],
        ],
    ];
};
