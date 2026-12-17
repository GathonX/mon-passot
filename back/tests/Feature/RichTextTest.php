<?php

namespace Tests\Feature;

use App\Models\Circuit;
use App\Models\PageText;
use App\Support\Admin\RichText;
use App\Support\Admin\TextContexts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\ActsAsAdmin;
use Tests\TestCase;

/**
 * La barre de style des textes de l'admin (gras, italique, couleur, « ne pas traduire », lien, alignement) : seule la
 * mise en forme permise arrive sur les pages, et les textes d'origine gardent la leur.
 */
class RichTextTest extends TestCase
{
    use ActsAsAdmin, RefreshDatabase;

    /**
     * @return array<string, array{string, string}>
     */
    public static function allowedFormatting(): array
    {
        return [
            'gras' => ['<b>Mont</b> <strong>Passot</strong>', '<strong>Mont</strong> <strong>Passot</strong>'],
            'italique' => ['<i>Nosy</i> <em>Be</em>', '<em>Nosy</em> <em>Be</em>'],
            'retour à la ligne' => ['Ligne 1<br/>Ligne 2<div>Ligne 3</div>', 'Ligne 1<br>Ligne 2<br>Ligne 3'],
            'couleur de la palette' => ['<font color="#EF4444">rouge</font>', '<span style="color:#ef4444">rouge</span>'],
            'couleur écrite en rgb' => ['<span style="color: rgb(217, 164, 65)">doré</span>', '<span style="color:#d9a441">doré</span>'],
            'couleur courte' => ['<span style="color:#fff">blanc</span>', '<span style="color:#ffffff">blanc</span>'],
            'encadré doré' => ["<span class='highlight'>329 mètres</span>", '<span class="highlight">329 mètres</span>'],
            'ne pas traduire' => ['<span translate="no">Mont Passot</span>', '<span translate="no">Mont Passot</span>'],
            'mélange' => ['<b><i><font color="#4ade80">vert</font></i></b>', '<strong><em><span style="color:#4ade80">vert</span></em></strong>'],
            'caractères spéciaux' => ['Prix &lt; 10 € &amp; plus', 'Prix &lt; 10 € &amp; plus'],
        ];
    }

    #[DataProvider('allowedFormatting')]
    public function test_the_allowed_formatting_is_kept_and_always_written_the_same_way(string $sent, string $stored): void
    {
        $this->assertSame($stored, RichText::clean($sent));
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function forbiddenMarkup(): array
    {
        return [
            'script' => ['Bonjour<script>alert(1)</script>', 'Bonjour'],
            'événement' => ['<strong onclick="alert(1)">Bonjour</strong>', '<strong>Bonjour</strong>'],
            'image' => ['<img src="x" onerror="alert(1)">Bonjour', 'Bonjour'],
            'cadre' => ['<iframe src="https://exemple.com"></iframe>Bonjour', 'Bonjour'],
            'style' => ['<style>body{display:none}</style><span style="position:fixed;font-size:90px">Bonjour</span>', 'Bonjour'],
            'couleur hors palette' => ['<span style="color:#123456">Bonjour</span>', 'Bonjour'],
            'autre classe' => ['<span class="hero">Bonjour</span>', 'Bonjour'],
            'lien javascript' => ['<a href="javascript:alert(1)">Bonjour</a>', 'Bonjour'],
            'lien data' => ['<a href="data:text/html,x">Bonjour</a>', 'Bonjour'],
            'titre' => ['<h1>Bonjour</h1>', 'Bonjour'],
            'balise non fermée' => ['<strong>Bonjour', '<strong>Bonjour</strong>'],
        ];
    }

    #[DataProvider('forbiddenMarkup')]
    public function test_anything_else_is_removed_so_a_text_cannot_break_the_page(string $sent, string $stored): void
    {
        $this->assertSame($stored, RichText::clean($sent));
    }

    public function test_links_lead_only_to_the_site_pages_the_web_an_email_or_a_phone(): void
    {
        $this->assertSame('<a href="Contact.html#form" style="text-decoration:underline">écrire</a>', RichText::clean('<a href="Contact.html#form">écrire</a>'));
        $this->assertSame('<a href="https://exemple.mg/page" target="_blank" rel="noopener" style="text-decoration:underline">site</a>', RichText::clean('<a href="https://exemple.mg/page" target="_self">site</a>'));
        $this->assertSame('<a href="mailto:contact@exemple.mg" style="text-decoration:underline">e-mail</a>', RichText::clean('<a href="mailto:contact@exemple.mg">e-mail</a>'));
        $this->assertSame('<a href="tel:+261 32 00 000 00" style="text-decoration:underline">appeler</a>', RichText::clean('<a href="tel:+261 32 00 000 00">appeler</a>'));
        $this->assertSame('ailleurs', RichText::clean('<a href="Inconnue.html">ailleurs</a>'));
    }

    public function test_a_text_shown_inside_a_link_keeps_its_words_and_style_but_not_its_links(): void
    {
        $this->assertSame('Accueil <strong>ici</strong>', RichText::clean('<a href="Contact.html">Accueil</a> <b>ici</b>', links: false));
    }

    public function test_the_alignment_of_the_whole_text_is_kept(): void
    {
        $centered = '<span style="display:block;text-align:center">Bonjour <strong>à tous</strong></span>';

        $this->assertSame($centered, RichText::clean($centered));
        $this->assertSame('center', RichText::alignment($centered));
        $this->assertSame('Bonjour <strong>à tous</strong>', RichText::withoutAlignment($centered));
        $this->assertSame('Bonjour', RichText::clean('<span style="display:block;text-align:middle">Bonjour</span>'));
    }

    public function test_every_original_text_keeps_its_words_and_its_formatting(): void
    {
        $checked = 0;

        foreach (glob(config_path('page_texts/*.php')) as $file) {
            foreach ((require $file)['texts'] ?? [] as $definition) {
                if (($definition['type'] ?? 'text') !== 'text') {
                    continue;
                }

                foreach (['fr', 'en', 'pl', 'it', 'de'] as $lang) {
                    $original = $definition[$lang] ?? null;
                    if (! is_string($original) || $original === '') {
                        continue;
                    }

                    $cleaned = (string) RichText::clean($original);
                    $this->assertSame(RichText::plain($original), RichText::plain($cleaned), $original);
                    foreach (['highlight', '<strong>', '<br>'] as $formatting) {
                        $this->assertSame(substr_count($original, $formatting), substr_count($cleaned, $formatting), $original);
                    }
                    $this->assertTrue(RichText::sameContent($original, $cleaned));
                    $checked++;
                }
            }
        }

        $this->assertGreaterThan(1000, $checked);
    }

    public function test_the_editor_offers_the_same_colors_as_the_server(): void
    {
        $script = (string) file_get_contents(base_path('../front/admin/js/components/rich.js'));
        preg_match_all("/\{ label: '([^']+)', hex: '(#[0-9a-f]{6})', group: '(\w+)' \}/", $script, $colors, PREG_SET_ORDER);

        $this->assertSame(
            array_values(array_map(fn (array $color): array => [$color['label'], $color['hex'], $color['group']], RichText::COLORS)),
            array_map(fn (array $match): array => [$match[1], $match[2], $match[3]], $colors),
        );
    }

    public function test_each_text_gets_the_formatting_its_place_in_the_page_allows(): void
    {
        $this->assertSame(TextContexts::RICH, TextContexts::format('contact_label'));
        $this->assertSame(TextContexts::NO_LINK, TextContexts::format('nav_home'));
        $this->assertSame(TextContexts::PLAIN, TextContexts::format('intro_title2'));
        $this->assertSame(TextContexts::NO_LINK, TextContexts::format('circuit3_title'));
        $this->assertSame(TextContexts::RICH, TextContexts::format('circuit3_desc'));
    }

    public function test_the_admin_is_told_which_formatting_each_text_accepts(): void
    {
        $this->signIn();

        $contact = collect($this->getJson('/api/admin/sections/contact')->assertOk()->json('texts'))->keyBy('key');
        $this->assertSame('rich', $contact['contact_label']['format']);
        $this->assertFalse($contact['contact_label']['highlight']);

        $nous = collect($this->getJson('/api/admin/sections/nous')->json('texts'))->keyBy('key');
        $this->assertTrue($nous['mission_p1']['highlight']);

        $common = collect($this->getJson('/api/admin/sections/commun')->json('texts'))->keyBy('key');
        $this->assertSame('nolink', $common['nav_home']['format']);

        $fields = collect($this->getJson('/api/admin/lists/circuits')->json('fields'))->keyBy('name');
        $this->assertSame('nolink', $fields['title']['format']);
        $this->assertSame('rich', $fields['description']['format']);
        $this->assertSame('rich', collect($fields['points']['fields'])->firstWhere('name', 'text')['format']);
    }

    public function test_a_saved_text_keeps_only_the_allowed_formatting_and_shows_it_on_the_page(): void
    {
        $this->signIn();

        $this->saveText('contact', 'contact_label', '<b onclick="alert(1)">Écrivez</b><script>alert(1)</script> <a href="javascript:alert(1)">nous</a>')->assertOk();

        $this->assertSame('<strong>Écrivez</strong> nous', $this->text('contact', 'contact_label')->value);
        $this->assertStringContainsString('data-i18n="contact_label"><strong>Écrivez</strong> nous</div>', $this->preview('Contact'));
    }

    public function test_a_text_shown_inside_a_menu_link_cannot_receive_a_link(): void
    {
        $this->signIn();

        $this->saveText('commun', 'nav_home', '<a href="Contact.html">Accueil</a> <strong>ici</strong>')->assertOk();

        $this->assertSame('Accueil <strong>ici</strong>', $this->text('commun', 'nav_home')->value);
    }

    public function test_a_plain_text_is_saved_as_typed(): void
    {
        $this->signIn();

        $this->saveText('accueil', 'intro_title2', 'Mont <Passot>')->assertOk();

        $this->assertSame('Mont <Passot>', $this->text('accueil', 'intro_title2')->value);
    }

    public function test_an_unchanged_text_stays_written_exactly_as_before(): void
    {
        $this->signIn();
        $original = PageText::query()->where(['page' => 'nous', 'key' => 'mission_p1'])->firstOrFail();
        $this->assertStringContainsString("class='highlight'", $original->value_en);

        $this->putJson('/api/admin/sections/nous/texts', ['texts' => ['mission_p1' => [
            'fr' => $original->value.' Bienvenue.',
            'en' => str_replace("'", '"', $original->value_en),
            'pl' => $original->value_pl, 'it' => $original->value_it, 'de' => $original->value_de,
        ]]])->assertOk();

        $this->assertSame($original->value_en, $this->text('nous', 'mission_p1')->value_en);
    }

    public function test_the_french_alignment_applies_to_every_language(): void
    {
        $this->signIn();
        $row = PageText::query()->where(['page' => 'contact', 'key' => 'contact_label'])->firstOrFail();

        $this->putJson('/api/admin/sections/contact/texts', ['texts' => ['contact_label' => [
            'fr' => '<span style="display:block;text-align:center">'.$row->value.'</span>',
            'en' => $row->value_en, 'pl' => $row->value_pl, 'it' => $row->value_it, 'de' => $row->value_de,
        ]]])->assertOk();

        $saved = $this->text('contact', 'contact_label');
        foreach (['value', 'value_en', 'value_pl', 'value_it', 'value_de'] as $column) {
            $this->assertSame('center', RichText::alignment($saved->{$column}), $column);
        }
    }

    public function test_the_texts_of_a_circuit_are_cleaned_too(): void
    {
        Storage::fake('public');
        $this->signIn();
        $french = fn (?string $text): array => ['fr' => $text, 'en' => null, 'pl' => null, 'it' => null, 'de' => null];

        $item = $this->post('/api/admin/lists/circuits', ['data' => json_encode([
            'title' => $french('<a href="Contact.html">Les</a> <b>cascades</b>'),
            'icon' => 'fas fa-water',
            'subtitle' => $french(null),
            'description' => $french('Une <i>balade</i><script>alert(1)</script> <a href="Contact.html">fraîche</a>'),
            'points' => [['icon' => 'fas fa-clock', 'text' => $french('<span style="color:#d9a441">2 h</span>')]],
            'slides' => [['image_path' => null, 'original_image' => null, 'caption' => $french('La cascade')]],
        ]), 'files' => ['slides' => [0 => ['image_path' => $this->jpeg()]]]], ['Accept' => 'application/json'])
            ->assertCreated()
            ->assertJsonPath('item.title', 'Les cascades')
            ->json('item');

        $circuit = Circuit::query()->findOrFail($item['id']);
        $this->assertSame('Les <strong>cascades</strong>', $circuit->title['fr']);
        $this->assertSame('Une <em>balade</em> <a href="Contact.html" style="text-decoration:underline">fraîche</a>', $circuit->description['fr']);
        $this->assertSame('<span style="color:#d9a441">2 h</span>', $circuit->points[0]['text']['fr']);
    }

    private function saveText(string $section, string $key, string $french): TestResponse
    {
        return $this->putJson("/api/admin/sections/{$section}/texts", ['texts' => [$key => ['fr' => $french]]]);
    }

    private function text(string $section, string $key): PageText
    {
        return PageText::query()->where(['page' => $section, 'key' => $key])->firstOrFail()->withDraft();
    }
}
