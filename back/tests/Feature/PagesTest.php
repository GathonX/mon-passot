<?php

namespace Tests\Feature;

use App\Http\Controllers\PageController;
use App\Models\PageImage;
use App\Models\PageText;
use App\Models\Setting;
use App\Support\AdminButton;
use App\Support\HeadTags;
use App\Support\LanguageMemory;
use App\Support\PageTexts;
use App\Support\Visits;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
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
     * Erreurs du site d'origine corrigées par les contenus communs : contact@montpassot.mg n'existe pas
     * (le domaine n'a pas de serveur mail), le lien téléphone du pied de page de Capitaine avait un chiffre
     * en trop, et la fenêtre « À découvrir » de l'Accueil reprend le texte alternatif de sa carte.
     */
    private const ORIGINAL_FIXES = [
        'mailto:contact@montpassot.mg' => 'mailto:montpassot@gmail.com',
        'tel:+261 32 03 316 563' => 'tel:+261 32 03 316 56',
        '<img src="Follio/Img/Accueil/Altutide.jpg" alt="Découvrir">' => '<img src="Follio/Img/Accueil/Altutide.jpg" alt="À découvrir">',
    ];

    /**
     * La page carte n'avait pas de description pour Google : elle a été ajoutée sous la ligne « viewport »
     * (ce fichier a des fins de ligne Windows, \r\n).
     */
    private const INDEX_VIEWPORT = '<meta name="viewport" content="width=device-width, initial-scale=1.0">'."\r\n";

    private const INDEX_DESCRIPTION = '<meta name="description" content="Carte interactive de Nosy Be : les itinéraires vers le Mont Passot depuis l\'aéroport, le port de Hell-Ville, les hôtels et le centre-ville.">'."\r\n";

    /**
     * Accueil : le bouton des langues annonçait l'anglais (drapeau, « EN », choix coché) alors que la page s'ouvre
     * en français. Il annonce le français, comme sur les autres pages.
     */
    private const LANGUAGE_FIXES = [
        'id="currentLangText">EN</span>' => 'id="currentLangText">FR</span>',
        '<button class="lang-option" data-lang="fr" data-cursor>' => '<button class="lang-option active" data-lang="fr" data-cursor>',
        '<button class="lang-option active" data-lang="en" data-cursor>' => '<button class="lang-option" data-lang="en" data-cursor>',
    ];

    private const CURRENT_FLAG = '~<img id="currentFlagImg" src="[^"]*" alt="[A-Z]{2}" class="current-flag">~';

    /** Fin du pied de page d'origine, sous laquelle le lien vers l'administration a été ajouté. */
    private const FOOTER_END = "        </div>\n    </div>\n</footer>";

    /** Seul ajout au HTML d'origine : un lien discret vers l'administration, tout en bas du pied de page. */
    private const ADMIN_LINK = "        <div class=\"footer-admin\" style=\"padding-top: 18px; text-align: center; font-family: var(--mono); font-size: 10.5px; letter-spacing: 1px; text-transform: uppercase;\">\n"
        ."            <a href=\"/admin/\" rel=\"nofollow\" style=\"color: rgba(255,255,255,.3); padding-left: 0;\">Admin</a>\n"
        ."        </div>\n";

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
        $original = strtr($original, self::ORIGINAL_FIXES);
        $original = str_replace(self::FOOTER_END, "        </div>\n".self::ADMIN_LINK."    </div>\n</footer>", $original);
        if ($file === 'index') {
            $original = str_replace(self::INDEX_VIEWPORT, self::INDEX_VIEWPORT.self::INDEX_DESCRIPTION, $original);
        }

        if ($file === 'Accueil') {
            $original = strtr($original, self::LANGUAGE_FIXES);
            $original = preg_replace(self::CURRENT_FLAG, $this->currentFlag(file_get_contents(base_path('tests/Fixtures/original-pages/Nous.html'))), $original);
        }

        $rendered = $this->withoutHeadTagsAndLazyLoading($this->get($this->urlOf($file))->assertOk()->getContent());

        $this->assertSame(
            $this->withSameEntities($this->withoutOriginalDictionary($original)),
            $this->withSameEntities($this->withoutRenderedDictionary($rendered)),
        );
    }

    public function test_the_language_button_announces_the_language_the_page_opens_in(): void
    {
        foreach (array_diff(PageController::PAGES, ['index']) as $file) {
            $html = $this->get($this->urlOf($file))->assertOk()->assertSee('<html lang="fr">', false)->getContent();

            $this->assertStringContainsString('alt="FR"', $this->currentFlag($html), $file);
            $this->assertStringContainsString('id="currentLangText">FR</span>', $html, $file);
            $this->assertSame(1, preg_match_all('~class="lang-option active" data-lang="([a-z]+)"~', $html, $active), $file);
            $this->assertSame(['fr'], $active[1], $file);
        }
    }

    #[DataProvider('pages')]
    public function test_each_page_remembers_the_language_chosen_by_the_visitor(string $file): void
    {
        $html = $this->get($this->urlOf($file))->assertOk()->getContent();

        $this->assertSame(1, substr_count($html, LanguageMemory::SCRIPT), $file);
        $this->assertGreaterThan(
            strpos($html, 'const translations = '),
            strpos($html, LanguageMemory::SCRIPT),
            "{$file} : le menu des langues doit être prêt quand le choix du visiteur est refait",
        );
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

    public function test_every_page_with_a_footer_links_to_the_admin_at_the_very_bottom(): void
    {
        foreach (PageController::PAGES as $file) {
            $html = $this->get($this->urlOf($file))->assertOk()->getContent();

            if (! str_contains($html, '</footer>')) {
                $this->assertStringNotContainsString('href="/admin/"', $html, $file);

                continue;
            }

            $this->assertSame(1, substr_count($html, 'href="/admin/"'), $file);
            $this->assertStringContainsString(self::ADMIN_LINK."    </div>\n</footer>", $html, $file);
        }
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

    public function test_contact_details_changed_in_the_database_appear_on_every_page(): void
    {
        Setting::current()->update([
            'phone' => '+261 34 00 000 00',
            'email' => 'accueil@exemple.mg',
            'facebook_url' => 'https://www.facebook.com/exemple',
            'instagram_url' => 'https://www.instagram.com/exemple/',
        ]);

        foreach (PageController::PAGES as $file) {
            if ($file === 'index') {
                continue;
            }

            $html = $this->get($this->urlOf($file))->assertOk()->getContent();

            $this->assertStringContainsString('href="tel:+261 34 00 000 00"', $html, $file);
            $this->assertStringContainsString('>+261 34 00 000 00<', $html, $file);
            $this->assertStringContainsString('href="mailto:accueil@exemple.mg"', $html, $file);
            $this->assertStringContainsString('>accueil@exemple.mg<', $html, $file);
            if ($file !== 'Accueil') {
                $this->assertStringContainsString('href="https://www.facebook.com/exemple"', $html, $file);
                $this->assertStringContainsString('href="https://www.instagram.com/exemple/"', $html, $file);
            }

            foreach (['316 56', 'montpassot@gmail.com', 'montpassot.mg', '100090406984299', 'montpassot12'] as $old) {
                $this->assertStringNotContainsString($old, $html, "{$file} : {$old}");
            }
        }
    }

    public function test_a_text_can_quote_the_site_email(): void
    {
        Setting::current()->update(['email' => 'accueil@exemple.mg']);

        $dictionary = $this->renderedDictionary($this->get('/Contact.html')->getContent());

        $this->assertSame('L\'envoi a échoué. Réessayez ou écrivez-nous à accueil@exemple.mg.', $dictionary['fr']['msg_server']);
        $this->assertStringEndsWith('schreiben Sie uns an accueil@exemple.mg.', $dictionary['de']['msg_server']);
    }

    public function test_numbers_and_untranslated_texts_change_in_the_page_but_stay_out_of_the_translations(): void
    {
        PageText::query()->where(['page' => 'accueil', 'key' => 'numbers_altitude_count'])->update(['value' => '330']);
        PageText::query()->where(['page' => 'nous', 'key' => 'stat_team_value'])->update(['value' => '12']);
        PageText::query()->where(['page' => PageTexts::SHARED_PAGE, 'key' => 'footer_copyright'])->update(['value' => '© 2026 Mont Passot']);

        $accueil = $this->get('/Accueil.html')->assertOk()->getContent();
        $this->assertStringContainsString('<div class="number" data-count="330" data-suffix=" m">0</div>', $accueil);
        $this->assertStringContainsString('<span>© 2026 Mont Passot</span>', $accueil);
        $this->get('/Nous.html')->assertSee('<b>12</b>', false);

        foreach ($this->renderedDictionary($accueil) as $lang => $texts) {
            foreach (['numbers_altitude_count', 'numbers_altitude_suffix', 'video_url', 'footer_copyright', 'nav_button'] as $key) {
                $this->assertArrayNotHasKey($key, $texts, "{$lang}.{$key}");
            }
        }
    }

    public function test_values_written_in_attributes_are_escaped(): void
    {
        PageText::query()->where(['page' => 'accueil', 'key' => 'video_url'])
            ->update(['value' => 'https://www.youtube.com/embed/abc?rel=0&x="><script>']);

        $this->get('/Accueil.html')
            ->assertSee('src="https://www.youtube.com/embed/abc?rel=0&amp;x=&quot;&gt;&lt;script&gt;"', false);
    }

    #[DataProvider('pages')]
    public function test_each_page_has_share_tags_with_its_own_title_description_and_image(string $file): void
    {
        $html = $this->get($this->urlOf($file))->assertOk()->getContent();
        $head = substr($html, 0, (int) strpos($html, '</head>'));

        $this->assertSame(1, preg_match('~<title>(.*?)</title>~s', $head, $title));
        $this->assertSame(1, preg_match('~<meta name="description" content="([^"]+)"~', $head, $description));
        $this->assertSame(html_entity_decode($title[1]), html_entity_decode($this->shareTag($head, 'og:title')));
        $this->assertSame(html_entity_decode($description[1], ENT_QUOTES), html_entity_decode($this->shareTag($head, 'og:description'), ENT_QUOTES));

        $base = rtrim(config('app.url'), '/');
        $address = array_search($file, PageController::PAGES, true);
        $this->assertSame($address === 'index' ? "{$base}/" : "{$base}/{$address}.html", $this->shareTag($head, 'og:url'));
        $this->assertStringContainsString('<meta name="twitter:card" content="summary_large_image">', $head);

        $image = $this->shareTag($head, 'og:image');
        $this->assertStringStartsWith("{$base}/Follio/", $image);
        $path = base_path('../front/'.rawurldecode(substr($image, strlen("{$base}/"))));
        $this->assertFileExists($path, $file);
        $this->assertGreaterThanOrEqual(1200, getimagesize($path)[0], "{$file} : image d'aperçu trop petite pour Facebook");
    }

    #[DataProvider('pages')]
    public function test_photos_load_when_needed_except_those_visible_on_arrival(string $file): void
    {
        $html = $this->get($this->urlOf($file))->assertOk()->getContent();
        preg_match_all('~<img (?!loading="lazy")(?:src="(?!data:)[^"]*"|id=)[^>]*>~', $html, $eager);

        $expected = match ($file) {
            'index' => [],
            'Produits' => ['logo-img', 'hero_1', 'hero_2', 'hero_3'],
            'Capitaine' => ['logo-img', 'hero_1'],
            default => ['logo-img'],
        };
        $this->assertCount(count($expected), array_filter($eager[0], fn (string $tag): bool => ! str_contains($tag, 'currentFlagImg')), $file);
        if ($file !== 'index') {
            $this->assertStringContainsString('class="logo-img"', $eager[0][0], $file);
            $this->assertGreaterThan(0, substr_count($html, '<img loading="lazy" src="'), $file);
        }
    }

    #[DataProvider('pages')]
    public function test_the_loading_screen_does_not_wait_for_what_is_not_visible_yet(string $file): void
    {
        $html = $this->get($this->urlOf($file))->assertOk()->getContent();
        $head = substr($html, 0, (int) strpos($html, '</head>'));

        preg_match_all('~<iframe [^>]*>~', $html, $frames);
        foreach ($frames[0] as $frame) {
            $this->assertStringContainsString('loading="lazy"', $frame, "{$file} : une vidéo ou une carte retarde l'ouverture");
        }

        $hasLoadingScreen = str_contains($html, 'id="loader"');
        $this->assertSame($file !== 'index', $hasLoadingScreen, $file);
        $this->assertSame($hasLoadingScreen ? 1 : 0, substr_count($head, HeadTags::LATER), $file);
        $this->assertSame(
            $hasLoadingScreen ? 1 : 0,
            preg_match('~classList\.add\(\'done\'\);[^}]*\}, Math\.max\(0, \d+ - performance\.now\(\)\)\);~', $html),
            "{$file} : l'écran de chargement ajoute une attente une fois la page chargée",
        );
    }

    #[DataProvider('pages')]
    public function test_the_fonts_requested_early_are_those_of_the_style_sheet(string $file): void
    {
        $html = $this->get($this->urlOf($file))->assertOk()->getContent();
        $this->assertSame(1, preg_match('~<link rel="preload" as="style" href="([^"]+)">~', $html, $preload), $file);

        $css = file_get_contents(base_path('../front/Css/'.ucfirst($file).'.css'));
        $this->assertSame(1, preg_match("~^@import url\('([^']+)'\)~", $css, $import), $file);

        $this->assertSame($import[1], html_entity_decode($preload[1]), "{$file} : adresse différente, les polices seraient chargées deux fois");
    }

    #[DataProvider('pages')]
    public function test_a_visitor_only_gets_the_check_for_the_admin_button(string $file): void
    {
        $address = (string) array_search($file, PageController::PAGES, true);
        $html = $this->get($this->urlOf($file))->assertOk()->getContent();

        $this->assertSame(1, substr_count($html, AdminButton::script($address)), $file);
        $this->assertStringNotContainsString('<script type="module"', $html, "{$file} : le bouton de l'admin serait téléchargé par tout le monde");
        $this->assertFileExists(base_path('../front/admin/js/site.js'));
    }

    public function test_every_page_points_to_the_site_icon_with_a_fresh_address(): void
    {
        foreach (PageController::PAGES as $file) {
            $this->assertStringContainsString(HeadTags::ICONS, $this->get($this->urlOf($file))->assertOk()->getContent(), $file);
        }

        $this->assertGreaterThan(0, filesize(public_path('favicon.ico')), 'favicon.ico vide');
        $this->assertSame([180, 180], array_slice(getimagesize(public_path('apple-touch-icon.png')), 0, 2));
    }

    public function test_pages_with_the_decorative_cursor_keep_the_mouse_arrow_visible(): void
    {
        foreach (PageController::PAGES as $file) {
            $html = $this->get($this->urlOf($file))->assertOk()->getContent();
            $head = substr($html, 0, (int) strpos($html, '</head>'));

            if ($file === 'index') {
                $this->assertStringNotContainsString(HeadTags::CURSOR, $html, 'la page carte n\'a pas de curseur décoratif');

                continue;
            }

            $this->assertStringContainsString('id="cursorDot"', $html, $file);
            $this->assertSame(1, substr_count($head, HeadTags::CURSOR), $file);
            $this->assertGreaterThan(
                strpos($head, '</title>'),
                strpos($head, HeadTags::CURSOR),
                "{$file} : le réglage du curseur doit être dans <head>",
            );
        }

        $css = file_get_contents(base_path('../front/Css/Curseur.css'));
        $this->assertStringContainsString('html body { cursor: auto; }', $css);
        $this->assertStringContainsString('html .cursor-ring { display: none; }', $css);
    }

    public function test_only_the_home_page_gets_the_phone_adjustment(): void
    {
        foreach (PageController::PAGES as $file) {
            $html = $this->get($this->urlOf($file))->assertOk()->getContent();
            $head = substr($html, 0, (int) strpos($html, '</head>'));

            $this->assertSame($file === 'Accueil' ? 1 : 0, substr_count($head, HeadTags::PHONE), $file);
        }

        $this->assertFileExists(base_path('../front/Css/Telephone.css'));
    }

    public function test_every_element_whose_page_hides_the_mouse_arrow_gets_it_back(): void
    {
        $restored = file_get_contents(base_path('../front/Css/Curseur.css'));

        foreach (['Accueil', 'Nous', 'Circuits', 'Produits', 'Capitaine', 'Contact'] as $page) {
            $css = preg_replace('~/\*.*?\*/~s', '', file_get_contents(base_path("../front/Css/{$page}.css")));
            preg_match_all('~([^{}]+)\{[^{}]*cursor:\s*none~', $css, $rules);

            foreach ($rules[1] as $selectors) {
                foreach (array_map('trim', explode(',', $selectors)) as $selector) {
                    $this->assertMatchesRegularExpression(
                        '~html '.preg_quote($selector, '~').'\b~',
                        $restored,
                        "{$page} : « {$selector} » cache la flèche de la souris et n'est pas rétabli dans Curseur.css",
                    );
                }
            }
        }
    }

    public function test_the_share_image_follows_the_image_sent_from_the_admin(): void
    {
        PageImage::query()->where(['page' => 'circuits', 'key' => 'hero'])->update(['path' => 'page-images/nouvelle.jpg']);

        $html = $this->get('/Circuits.html')->assertOk()->getContent();

        $this->assertSame(Storage::disk('public')->url('page-images/nouvelle.jpg'), $this->shareTag($html, 'og:image'));
    }

    public function test_the_sitemap_lists_every_page_once(): void
    {
        $response = $this->get('/sitemap.xml')->assertOk()->assertHeader('Content-Type', 'application/xml; charset=UTF-8');

        $this->assertNotFalse(simplexml_load_string($response->getContent()));
        preg_match_all('~<loc>(.*?)</loc>~', $response->getContent(), $urls);

        $base = rtrim(config('app.url'), '/');
        $this->assertSame([
            "{$base}/",
            "{$base}/Accueil.html",
            "{$base}/Nous.html",
            "{$base}/Circuits.html",
            "{$base}/Produits.html",
            "{$base}/Capitaine.html",
            "{$base}/Contact.html",
        ], $urls[1]);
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

    /** Le drapeau affiché dans le bouton des langues. */
    private function currentFlag(string $html): string
    {
        $this->assertSame(1, preg_match(self::CURRENT_FLAG, $html, $match), 'drapeau du bouton des langues');

        return $match[0];
    }

    /**
     * Ajouts au HTML d'origine : l'icône, les polices, les réglages du curseur et du téléphone, les photos d'après
     * l'ouverture et les balises de partage sous le <title> (voir HeadTags) ; la langue choisie, le comptage des visites et
     * le bouton de l'administrateur connecté avant </body> (voir LanguageMemory, Visits et AdminButton) ; le chargement
     * différé des photos et de la vidéo (loading="lazy"). L'écran de chargement a gardé sa durée d'origine, comptée depuis
     * l'ouverture de la page et non plus ajoutée une fois tout chargé.
     */
    private function withoutHeadTagsAndLazyLoading(string $html): string
    {
        $html = str_replace([
            HeadTags::ICONS, HeadTags::fonts(), HeadTags::CURSOR, HeadTags::PHONE, HeadTags::LATER, LanguageMemory::SCRIPT,
            ...array_map(Visits::script(...), array_keys(PageController::PAGES)),
            ...array_map(AdminButton::script(...), array_keys(PageController::PAGES)),
        ], '', $html);
        $html = preg_replace('~<meta (?:property="og:|name="twitter:)[^>]*>\n~', '', $html) ?? '';
        $html = preg_replace('~Math\.max\(0, (\d+) - performance\.now\(\)\)~', '$1', $html) ?? '';

        return str_replace(['<img loading="lazy" ', '<iframe loading="lazy" '], ['<img ', '<iframe '], $html);
    }

    private function shareTag(string $html, string $property): string
    {
        $this->assertSame(1, preg_match('~<meta property="'.preg_quote($property, '~').'" content="([^"]*)">~', $html, $match), $property);

        return $match[1];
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

    /**
     * Les valeurs écrites dans les attributs passent par {{ }}, qui encode « & » et « ' » :
     * même rendu dans le navigateur (adresse de la vidéo : ?rel=0&amp;modestbranding=1).
     */
    private function withSameEntities(string $html): string
    {
        return str_replace(['&amp;', '&#039;'], ['&', "'"], $html);
    }

    /** Guillemets simples ou doubles dans les attributs (class='x' / class="x") : même rendu. */
    private function normalize(string $text): string
    {
        return trim(preg_replace("/='([^']*)'/", '="$1"', $text));
    }
}
