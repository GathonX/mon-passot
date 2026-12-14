<?php

namespace Tests\Feature;

use App\Models\Circuit;
use App\Models\GalleryImage;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Les circuits, les produits de l'artisanat et la galerie de l'Accueil : des listes que l'admin complète,
 * réordonne ou réduit. Leurs textes suivent le menu des langues comme ceux du reste de la page.
 */
class PageListsTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_new_circuit_gets_its_card_its_slideshow_and_its_footer_link(): void
    {
        $circuit = Circuit::factory()->create(['slug' => 'lac-amparihibe', 'icon' => 'fas fa-water']);

        $html = $this->get('/Circuits.html')->assertOk()->getContent();

        $this->assertStringContainsString('<!-- Circuit Lac Amparihibe -->', $html);
        $this->assertStringContainsString('<div class="circuit-card reveal" id="lac-amparihibe-card">', $html);
        $this->assertStringContainsString('<h2><i class="fas fa-water"></i> <span data-i18n="circuit4_title">'.$circuit->title['fr'].'</span></h2>', $html);
        $this->assertStringContainsString('<span data-i18n="circuit4_li2">'.$circuit->points[1]['text']['fr'].'</span>', $html);
        $this->assertStringContainsString('<div class="slide" style="background-image: url(\''.Storage::disk('public')->url($circuit->slides[1]['image_path']).'\');">', $html);
        $this->assertStringContainsString('<li><a href="#lac-amparihibe-card" data-cursor data-i18n="circuit4_title">'.$circuit->title['fr'].'</a></li>', $html);

        $card = substr($html, strpos($html, 'id="lac-amparihibe-card"'));
        $this->assertSame(2, substr_count(strstr($card, '<div class="carousel-dots">'), '<div class="dot'));
        $this->assertStringContainsString('<div class="dot active"></div>', $card);

        $dictionary = $this->dictionary($html);
        $this->assertSame($circuit->title['de'], $dictionary['de']['circuit4_title']);
        $this->assertSame($circuit->slides[0]['caption']['pl'], $dictionary['pl']['circuit4_cap1']);
    }

    public function test_removing_a_circuit_numbers_the_next_ones_again(): void
    {
        $third = Circuit::query()->where('slug', 'amparihibe')->firstOrFail();
        Circuit::query()->where('slug', 'antsidihy')->delete();

        $html = $this->get('/Circuits.html')->getContent();

        $this->assertStringNotContainsString('antsidihy-card', $html);
        $this->assertStringContainsString('<li><a href="#amparihibe-card" data-cursor data-i18n="circuit2_title">'.$third->title['fr'].'</a></li>', $html);
        $dictionary = $this->dictionary($html);
        $this->assertSame($third->title['it'], $dictionary['it']['circuit2_title']);
        $this->assertArrayNotHasKey('circuit3_title', $dictionary['fr']);
    }

    public function test_a_missing_translation_of_a_list_text_is_left_out_of_the_language_menu(): void
    {
        $circuit = Circuit::query()->where('slug', 'antsamanavaka')->firstOrFail();
        $circuit->update(['subtitle' => [...$circuit->subtitle, 'pl' => null]]);

        $dictionary = $this->dictionary($this->get('/Circuits.html')->getContent());

        $this->assertArrayNotHasKey('circuit1_sub', $dictionary['pl']);
        $this->assertArrayHasKey('circuit1_sub', $dictionary['en']);
    }

    public function test_a_new_product_follows_the_grid_of_three(): void
    {
        $product = Product::factory()->create(['alt' => 'Paniers tressés']);

        $html = $this->get('/Produits.html')->assertOk()->getContent();

        $this->assertStringContainsString(implode("\n", [
            '',
            '            <article class="art-card reveal reveal-delay-1" data-cursor>',
            '                <div class="art-img">',
            '                    <img loading="lazy" src="'.Storage::disk('public')->url($product->image_path).'" alt="Paniers tressés">',
            '                </div>',
            '                <div class="art-body">',
            '                    <h4 data-i18n="art4_title">'.$product->title['fr'].'</h4>',
            '                    <p data-i18n="art4_text">'.$product->text['fr'].'</p>',
        ]), $html);
        $this->assertSame($product->text['en'], $this->dictionary($html)['en']['art4_text']);
    }

    public function test_the_products_follow_their_order(): void
    {
        $last = Product::query()->ordered()->get()->last();
        $last->update(['position' => 0]);

        $html = $this->get('/Produits.html')->getContent();

        $this->assertMatchesRegularExpression('/<article class="art-card reveal reveal-delay-1" data-cursor>\s*<div class="art-img">\s*<img loading="lazy" src="'.preg_quote($last->original_image, '/').'"/', $html);
        $this->assertStringContainsString('<h4 data-i18n="art1_title">'.$last->title['fr'].'</h4>', $html);
    }

    public function test_the_gallery_can_grow_and_shrink(): void
    {
        $image = GalleryImage::factory()->create(['alt' => 'Baobab']);
        GalleryImage::query()->where('alt', 'Nature')->delete();

        $html = $this->get('/Accueil.html')->getContent();

        $this->assertSame(6, substr_count($html, '<div class="gallery-item reveal" data-cursor>'));
        $this->assertStringContainsString('<div class="gallery-item reveal" data-cursor><img loading="lazy" src="'.Storage::disk('public')->url($image->image_path).'" alt="Baobab"></div>', $html);
        $this->assertStringNotContainsString('alt="Nature"', $html);
    }

    /**
     * @return array<string, array<string, string>>
     */
    private function dictionary(string $html): array
    {
        $this->assertSame(1, preg_match('/const translations = ([^\r\n]*);(?=\r?$)/m', $html, $match));

        return json_decode($match[1], true);
    }
}
