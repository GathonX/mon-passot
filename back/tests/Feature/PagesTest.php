<?php

namespace Tests\Feature;

use App\Http\Controllers\PageController;
use App\Models\PageText;
use App\Support\PageTexts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Le design ne change pas : avec les textes d'origine en base, chaque page doit s'afficher exactement
 * comme le HTML d'origine (copie dans tests/Fixtures/original-pages, faite avant l'étape 3).
 */
class PagesTest extends TestCase
{
    use RefreshDatabase;

    private const PLACEHOLDER = 'const translations = __DICTIONNAIRE__;';

    /** Clés du dictionnaire d'origine affichées nulle part (restes d'anciennes versions) : retirées. */
    private const UNUSED_KEYS = [
        'Accueil' => ['hero_line1', 'hero_line2', 'hero_line3', 'hero_sub', 'hero_btn1', 'hero_btn2', 'scroll', 'footer_nav3', 'back_top'],
        'Circuits' => ['footer_nav3'],
        'Contact' => ['contact_title1', 'contact_title2', 'contact_sub'],
        'Produits' => ['prod_hero_title1', 'prod_hero_title2', 'prod_hero_title3', 'prod_hero_btn'],
        'index' => ['fromHotel', 'hotelMeta'],
    ];

    /** Le français du dictionnaire différait du texte affiché par le HTML : c'est le texte affiché qui est gardé. */
    private const VISIBLE_FRENCH = [
        'Circuits' => ['footer_nav4' => 'Activités', 'footer_nav5' => 'Départements'],
        'Contact' => ['contact_info_loc' => 'Mont Passot Tsararivotra, Nosy Be<br>Madagascar'],
    ];

    /**
     * Capitaine : la clé hero_label servait à deux textes différents (titre du haut et lien du pied de page).
     * Le lien a désormais sa propre clé, avec les mêmes traductions qu'avant.
     */
    private const SPLIT_KEYS = [
        'Capitaine' => [
            'footer_chapter_hero' => ['from' => 'hero_label', 'fr' => 'Capitaine Passot',
                'html' => ['href="#hero" data-cursor data-i18n="hero_label"', 'href="#hero" data-cursor data-i18n="footer_chapter_hero"']],
        ],
    ];

    /**
     * @return array<string, array{0: string}>
     */
    public static function pages(): array
    {
        $pages = [];
        foreach (PageController::PAGES as $file) {
            $pages[$file] = [$file];
        }

        return $pages;
    }

    #[DataProvider('pages')]
    public function test_each_page_shows_exactly_the_original_html(string $file): void
    {
        $original = file_get_contents(base_path("tests/Fixtures/original-pages/{$file}.html"));
        foreach (self::SPLIT_KEYS[$file] ?? [] as $split) {
            $original = str_replace($split['html'][0], $split['html'][1], $original);
        }

        $rendered = $this->get($this->urlOf($file))->assertOk()->getContent();

        $this->assertSame($this->withoutOriginalDictionary($original), $this->withoutRenderedDictionary($rendered));
    }

    #[DataProvider('pages')]
    public function test_each_page_keeps_the_original_translations(string $file): void
    {
        $expected = json_decode(file_get_contents(base_path('tests/Fixtures/original-pages/dictionaries.json')), true)[$file];

        foreach (self::UNUSED_KEYS[$file] ?? [] as $key) {
            foreach (PageTexts::LANGUAGES as $lang) {
                unset($expected[$lang][$key]);
            }
        }
        foreach (self::VISIBLE_FRENCH[$file] ?? [] as $key => $french) {
            $expected['fr'][$key] = $french;
        }
        foreach (self::SPLIT_KEYS[$file] ?? [] as $key => $split) {
            foreach (PageTexts::LANGUAGES as $lang) {
                $expected[$lang][$key] = $lang === 'fr' ? $split['fr'] : $expected[$lang][$split['from']];
            }
        }

        $dictionary = $this->renderedDictionary($this->get($this->urlOf($file))->getContent());
        $sharedKeys = array_keys(PageTexts::defaults(PageTexts::SHARED_PAGE));

        foreach (PageTexts::LANGUAGES as $lang) {
            foreach ($expected[$lang] as $key => $value) {
                $this->assertArrayHasKey($key, $dictionary[$lang], "{$file} : {$lang}.{$key} manque");
                $this->assertSame($this->normalize($value), $this->normalize($dictionary[$lang][$key]), "{$file} : {$lang}.{$key}");
            }

            $extra = array_diff(array_keys($dictionary[$lang]), array_keys($expected[$lang]), $sharedKeys);
            $this->assertSame([], array_values($extra), "{$file} : clés en trop en {$lang}");
        }
    }

    public function test_a_text_changed_in_the_database_appears_in_the_page_and_its_translations(): void
    {
        PageText::query()->where(['page' => 'contact', 'key' => 'contact_label'])
            ->update(['value' => 'Écrivez-nous', 'value_en' => 'Write to us']);

        $html = $this->get('/Contact.html')->assertOk()->getContent();

        $this->assertStringContainsString('data-i18n="contact_label">Écrivez-nous</div>', $html);
        $dictionary = $this->renderedDictionary($html);
        $this->assertSame('Écrivez-nous', $dictionary['fr']['contact_label']);
        $this->assertSame('Write to us', $dictionary['en']['contact_label']);
    }

    public function test_a_shared_text_changes_on_every_page(): void
    {
        PageText::query()->where(['page' => PageTexts::SHARED_PAGE, 'key' => 'nav_contact'])->update(['value' => 'Nous écrire']);

        foreach (PageController::PAGES as $file) {
            $this->get($this->urlOf($file))->assertSee('data-i18n="nav_contact">Nous écrire<', false);
        }
    }

    public function test_an_empty_translation_is_left_out_so_the_language_menu_keeps_the_displayed_text(): void
    {
        PageText::query()->where(['page' => 'contact', 'key' => 'form_title'])->update(['value_pl' => null]);

        $dictionary = $this->renderedDictionary($this->get('/Contact.html')->getContent());

        $this->assertArrayNotHasKey('form_title', $dictionary['pl']);
        $this->assertArrayHasKey('form_title', $dictionary['en']);
    }

    public function test_a_text_missing_from_the_database_falls_back_to_the_original_text(): void
    {
        PageText::query()->where(['page' => 'contact', 'key' => 'form_title'])->delete();

        $this->get('/Contact.html')->assertSee('data-i18n="form_title">Envoyez-nous un message<', false);
    }

    public function test_the_home_page_is_the_index_page(): void
    {
        $this->assertSame($this->get('/index.html')->getContent(), $this->get('/')->assertOk()->getContent());
    }

    public function test_an_unknown_page_returns_404(): void
    {
        $this->get('/Inexistante.html')->assertNotFound();
    }

    private function urlOf(string $file): string
    {
        return '/'.array_search($file, PageController::PAGES, true).'.html';
    }

    /** Le dictionnaire d'origine, écrit en JavaScript sur plusieurs lignes, remplacé par un repère. */
    private function withoutOriginalDictionary(string $html): string
    {
        $start = strpos($html, 'const translations = {');
        $this->assertNotFalse($start, 'Dictionnaire d\'origine introuvable');

        $position = strpos($html, '{', $start);
        $depth = 0;
        $quote = null;
        for ($length = strlen($html); $position < $length; $position++) {
            $char = $html[$position];
            if ($quote !== null) {
                if ($char === '\\') {
                    $position++;
                } elseif ($char === $quote) {
                    $quote = null;
                }
            } elseif (in_array($char, ['"', "'", '`'], true)) {
                $quote = $char;
            } elseif ($char === '{') {
                $depth++;
            } elseif ($char === '}' && --$depth === 0) {
                break;
            }
        }
        $end = $position + 1 + (($html[$position + 1] ?? '') === ';' ? 1 : 0);

        return substr($html, 0, $start).self::PLACEHOLDER.substr($html, $end);
    }

    /** Le dictionnaire généré par Laravel (une seule ligne JSON), remplacé par le même repère. */
    private function withoutRenderedDictionary(string $html): string
    {
        return preg_replace('/const translations = [^\r\n]*;(?=\r?$)/m', self::PLACEHOLDER, $html, 1, $count) ?? '';
    }

    /**
     * @return array<string, array<string, string>>
     */
    private function renderedDictionary(string $html): array
    {
        $this->assertSame(1, preg_match('/const translations = ([^\r\n]*);(?=\r?$)/m', $html, $match));

        return json_decode($match[1], true);
    }

    /** Guillemets simples ou doubles dans les attributs (class='x' / class="x") : même rendu. */
    private function normalize(string $text): string
    {
        return trim(preg_replace("/='([^']*)'/", '="$1"', $text));
    }
}
