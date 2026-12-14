<?php

namespace Tests\Feature;

use App\Models\PageImage;
use App\Support\PageImages;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Les images envoyées depuis l'admin remplacent celles d'origine, sans rien changer d'autre à la page.
 */
class PageImagesTest extends TestCase
{
    use RefreshDatabase;

    /** Les pages et leur feuille de style (front/Css/). */
    private const PAGES = ['Accueil', 'Nous', 'Circuits', 'Produits', 'Capitaine', 'Contact'];

    public function test_an_uploaded_image_replaces_the_original_with_its_alternative_text(): void
    {
        $this->upload('produits', 'hero_2', 'soleil.jpg', 'Coucher de soleil "rouge" & or');

        $this->get('/Produits.html')
            ->assertOk()
            ->assertSee('<img src="'.$this->url('soleil.jpg').'" alt="Coucher de soleil &quot;rouge&quot; &amp; or">', false)
            ->assertDontSee('Produits/Pilonne.jpg', false);
    }

    public function test_an_uploaded_image_replaces_an_inline_background(): void
    {
        $this->upload('accueil', 'hero_1', 'couchant.jpg');

        $this->get('/Accueil.html')
            ->assertSee('<div class="hero-slide active" style="background-image: url(\''.$this->url('couchant.jpg').'\');"></div>', false)
            ->assertDontSee('Hero/Couche.jpg', false);
    }

    public function test_a_card_window_on_the_home_page_follows_its_card_image(): void
    {
        $this->upload('accueil', 'cards_4', 'sommet.jpg', 'Le sommet');

        $html = $this->get('/Accueil.html')->getContent();

        $this->assertSame(2, substr_count($html, '<img loading="lazy" src="'.$this->url('sommet.jpg').'" alt="Le sommet">'));
    }

    public function test_an_uploaded_background_from_the_stylesheet_is_set_before_the_end_of_head(): void
    {
        $this->upload('nous', 'hero_2', 'equipe.jpg');
        $this->upload('nous', 'cta', 'lac.jpg');

        $this->get('/Nous.html')->assertSee(
            '<style>:root{--img-hero-2:url("'.$this->url('equipe.jpg').'");--img-cta:url("'.$this->url('lac.jpg').'");}</style></head>',
            false,
        );
        $this->get('/Contact.html')->assertDontSee('<style>:root{', false);
    }

    public function test_the_logo_changes_on_every_page_and_in_the_watermark(): void
    {
        $this->upload('commun', 'logo', 'logo.png', 'Mont Passot');

        foreach (self::PAGES as $page) {
            $html = $this->get("/{$page}.html")->getContent();

            $this->assertSame(2, substr_count($html, 'src="'.$this->url('logo.png').'" alt="Mont Passot"'), $page);
            $this->assertStringContainsString('<style>:root{--img-logo:url("'.$this->url('logo.png').'");}</style></head>', $html, $page);
            $this->assertStringNotContainsString('MPassot.jfif', $html, $page);
        }
    }

    public function test_an_image_address_cannot_break_out_of_the_style_tag(): void
    {
        PageImage::query()->where(['page' => 'contact', 'key' => 'hero'])->update(['path' => 'page-images/a"</style><script>.jpg']);

        $html = $this->get('/Contact.html')->getContent();

        $this->assertStringNotContainsString('</style><script>', $html);
        $this->assertStringContainsString('--img-hero:url("'.$this->url('a\"\3c /style>\3c script>.jpg').'");', $html);
    }

    public function test_each_stylesheet_background_is_a_variable_with_the_original_image_as_fallback(): void
    {
        foreach (self::PAGES as $page) {
            $css = file_get_contents(base_path("../front/Css/{$page}.css"));
            $original = file_get_contents(base_path("tests/Fixtures/original-pages/Css/{$page}.css"));

            $this->assertSame($original, preg_replace('/var\(--img-[a-z0-9-]+, (url\([^)]*\))\)/', '$1', $css), $page);

            $keys = array_keys(array_filter(
                PageImages::defaults(strtolower($page)) + PageImages::defaults('commun'),
                fn (array $image): bool => $image['css'] ?? false,
            ));
            foreach ($keys as $key) {
                $this->assertStringContainsString('var('.PageImages::variable($key).', url(', $css, "{$page} : {$key}");
            }
        }
    }

    public function test_every_image_of_the_pages_has_its_row_with_the_original_alternative_text(): void
    {
        foreach (glob(config_path('page_images/*.php')) as $file) {
            $page = basename($file, '.php');

            foreach (PageImages::defaults($page) as $key => $image) {
                $this->assertDatabaseHas('page_images', ['page' => $page, 'key' => $key, 'path' => null, 'alt' => $image['alt']]);
            }
        }
    }

    private function upload(string $page, string $key, string $file, ?string $alt = null): void
    {
        $row = PageImage::query()->where(['page' => $page, 'key' => $key])->firstOrFail();
        $row->update(['path' => PageImage::DIRECTORY.'/'.$file, 'alt' => $alt ?? $row->alt]);
    }

    private function url(string $file): string
    {
        return Storage::disk('public')->url(PageImage::DIRECTORY.'/'.$file);
    }
}
