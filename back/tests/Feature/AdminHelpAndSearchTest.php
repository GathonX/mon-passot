<?php

namespace Tests\Feature;

use App\Models\Circuit;
use App\Models\ContactMessage;
use App\Models\KeptWord;
use App\Models\PageText;
use App\Models\Setting;
use App\Models\TeamMember;
use App\Support\Admin\ContentHistory;
use App\Support\Admin\ContentSections;
use App\Support\Admin\ListTypes;
use App\Support\Admin\RichText;
use App\Support\PageImages;
use App\Support\PageTexts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\ActsAsAdmin;
use Tests\TestCase;

/**
 * « Aide » et recherche de l'administration : chaque résultat mène au bon endroit, et l'aide n'utilise que des noms
 * écrits à l'écran.
 */
class AdminHelpAndSearchTest extends TestCase
{
    use ActsAsAdmin, RefreshDatabase;

    /** Les écrans qui ne modifient pas une page : adresse => leur module dans front/admin/js/views/. */
    private const array VIEWS = [
        'messages' => 'messages',
        'notifications' => 'notifications',
        'visites' => 'visits',
        'traductions' => 'translations',
        'historique' => 'history',
        'compte' => 'account',
        'aide' => 'help',
    ];

    public function test_the_help_and_the_search_need_a_session(): void
    {
        $this->getJson('/api/admin/help')->assertUnauthorized();
        $this->getJson('/api/admin/search?q=logo')->assertUnauthorized();
    }

    // ---------- Recherche ----------

    #[DataProvider('searches')]
    public function test_the_first_result_is_the_place_to_go(string $query, string $path): void
    {
        $this->assertSame($path, $this->search($query)->first()['path'] ?? null);
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function searches(): array
    {
        return [
            'un réglage' => ['logo', '/s/commun/images/logo'],
            'une phrase avec un verbe et des petits mots' => ['changer le téléphone', '/s/commun/coordonnees/phone'],
            'sans accents ni majuscules' => ['TELEPHONE', '/s/commun/coordonnees/phone'],
            'un numéro sans l\'indicatif ni les espaces' => ['0320331656', '/s/commun/coordonnees/phone'],
            'un e-mail écrit sans tiret' => ['qui reçoit les emails', '/notifications/adresses'],
            'une question entière' => ['Comment changer la vidéo ?', '/s/accueil/textes/video_url'],
            'une action' => ['ajouter un circuit', '/s/circuits/circuits/nouveau'],
            'une action au féminin' => ['ajouter une image', '/s/accueil/gallery/nouveau'],
            'un synonyme' => ['statistiques', '/visites'],
            'une langue' => ['anglais', '/traductions'],
            'les publicités' => ['spam', '/messages/indesirables'],
            'un écran et une partie' => ['images contact', '/s/contact/images'],
            'le mot de passe' => ['mot de passe', '/compte/mot-de-passe'],
            'la sauvegarde' => ['sauvegarde', '/historique/sauvegarde'],
            'une adresse du site' => ['https://montpassotnosybe.com/Contact.html?lang=en', '/s/contact/textes'],
            'une adresse courte' => ['/circuits.html', '/s/circuits/textes'],
            'l\'adresse du site seule' => ['http://localhost/', '/s/index/textes'],
        ];
    }

    public function test_a_text_is_found_in_every_language_and_opens_its_field(): void
    {
        $text = PageText::query()->where(['page' => 'contact', 'key' => 'contact_label'])->firstOrFail();
        $text->update(['value' => 'Écrivez-nous <strong>avant la zébrure</strong>', 'value_de' => 'Schreiben Sie uns, Quarzsand']);

        $french = $this->resultsIn('zebrure ecrivez', 'texts');
        $this->assertSame(['/s/contact/textes/contact_label'], $french->pluck('path')->all());
        $this->assertSame('Écrivez-nous avant la zébrure', $french[0]['label'], 'Le texte est montré sans ses balises.');
        $this->assertStringStartsWith('Contact · ', $french[0]['place']);
        $this->assertFalse($french[0]['draft']);

        $german = $this->resultsIn('quarzsand', 'texts');
        $this->assertSame(['/s/contact/textes/contact_label:de'], $german->pluck('path')->all());
        $this->assertStringEndsWith('(allemand)', $german[0]['place']);
    }

    public function test_a_long_text_is_cut_around_the_words_found(): void
    {
        PageText::query()->where(['page' => 'contact', 'key' => 'contact_label'])->firstOrFail()
            ->update(['value' => str_repeat('Une phrase sans rien. ', 20).'Voici la zébrure du matin. '.str_repeat('Et la suite. ', 20)]);

        $label = $this->resultsIn('zébrure', 'texts')[0]['label'];

        $this->assertStringContainsString('zébrure', $label);
        $this->assertStringStartsWith('… ', $label);
        $this->assertStringEndsWith('…', $label);
        $this->assertLessThan(130, mb_strlen($label));
    }

    public function test_the_words_are_only_found_at_the_start_of_a_word(): void
    {
        PageText::query()->where(['page' => 'contact', 'key' => 'contact_label'])->firstOrFail()->update(['value' => 'La stratozébrure']);

        $this->assertTrue($this->resultsIn('zebrure', 'texts')->isEmpty());
        $this->assertCount(1, $this->resultsIn('stratozeb', 'texts'));
    }

    public function test_a_modification_waiting_for_publication_is_found_instead_of_the_public_text(): void
    {
        PageText::query()->where(['page' => 'contact', 'key' => 'contact_label'])->firstOrFail()->update(['value' => 'Ancienne zébrure']);
        PageText::query()->where(['page' => 'contact', 'key' => 'contact_label'])->firstOrFail()->saveChanges(['value' => 'Nouvelle quartzite']);

        $this->assertTrue($this->resultsIn('zébrure', 'texts')->isEmpty());
        $this->assertTrue($this->resultsIn('quartzite', 'texts')->sole()['draft']);
    }

    public function test_a_list_item_is_found_by_its_name_or_by_one_of_its_fields(): void
    {
        $circuit = Circuit::query()->orderBy('id')->firstOrFail();
        $points = $circuit->points;
        $points[1]['text'] = [...$points[1]['text'], 'fr' => 'Prévoir une zébrure', 'it' => 'Portare la quarzite'];
        $circuit->update(['title' => [...$circuit->title, 'fr' => 'Circuit Xylophone'], 'points' => $points]);
        $member = TeamMember::factory()->create(['name' => 'Zoé Quartz', 'role' => 'Guide volcanologue']);

        $base = "/s/circuits/circuits/{$circuit->id}";
        $this->assertSame($base, $this->resultsIn('xylophone', 'lists')->sole()['path']);
        $this->assertSame("{$base}:points.1.text", $this->resultsIn('zébrure', 'lists')->sole()['path']);
        $italian = $this->resultsIn('quarzite', 'lists')->sole();
        $this->assertSame("{$base}:points.1.text:it", $italian['path']);
        $this->assertSame('Circuit Xylophone', $italian['label']);
        $this->assertSame('Portare la quarzite', $italian['excerpt']);
        $this->assertStringContainsString('Points pratiques n° 2 (italien)', $italian['place']);
        $this->assertSame("/s/nous/team/{$member->id}:role", $this->resultsIn('volcanologue', 'lists')->sole()['path']);
    }

    public function test_a_message_is_found_by_its_sender_or_its_text(): void
    {
        $message = ContactMessage::factory()->create(['name' => 'Hélène Rabe', 'email' => 'helene@example.com', 'subject' => 'Groupe', 'message' => 'Nous serons douze zèbres.']);
        ContactMessage::factory()->create(['name' => 'Autre', 'email' => 'autre@example.com', 'subject' => 'Autre', 'message' => 'Rien à voir.']);

        foreach (['helene', 'helene@example.com', 'douze zebres', 'zebres helene'] as $query) {
            $this->assertSame("/messages/{$message->id}", $this->resultsIn($query, 'messages')->sole()['path'], $query);
        }
        $this->assertNull($message->fresh()->read_at, 'Chercher ne marque pas un message comme lu.');
    }

    public function test_a_spam_message_is_found_after_the_normal_ones(): void
    {
        $normal = ContactMessage::factory()->create(['name' => 'Zébulon', 'created_at' => now()->subDay()]);
        $spam = ContactMessage::factory()->spam()->create(['name' => 'Zébulon']);

        $results = $this->resultsIn('zebulon', 'messages');

        $this->assertSame(["/messages/{$normal->id}", "/messages/{$spam->id}"], $results->pluck('path')->all());
        $this->assertStringNotContainsString('Indésirables', $results[0]['place']);
        $this->assertStringContainsString('Indésirables', $results[1]['place']);
    }

    public function test_a_never_translated_word_and_the_contact_details_are_found_by_their_value(): void
    {
        KeptWord::query()->create(['word' => 'Zanzibar']);
        Setting::current()->saveChanges(['facebook_url' => 'https://facebook.com/nouvellepage']);

        $this->assertSame('/traductions/mots', $this->search('zanzibar')->sole()['path']);
        $facebook = $this->search('nouvellepage')->sole();
        $this->assertSame('/s/commun/coordonnees/facebook_url', $facebook['path']);
        $this->assertTrue($facebook['draft']);
    }

    public function test_an_address_of_another_site_is_searched_like_any_text(): void
    {
        $this->assertSame('/s/commun/coordonnees/instagram_url', $this->search('https://www.instagram.com/montpassot12/')->first()['path'] ?? null);
        $this->assertTrue($this->search('https://example.org/')->isEmpty());
    }

    public function test_a_group_is_cut_but_says_how_many_results_there_are(): void
    {
        $this->signIn();

        $texts = collect($this->getJson('/api/admin/search?q=passot')->assertOk()->json('groups'))->firstWhere('key', 'texts');

        $this->assertCount(8, $texts['items']);
        $this->assertGreaterThan(8, $texts['total']);
    }

    public function test_a_search_without_a_real_word_finds_nothing(): void
    {
        $this->signIn();

        foreach (['', '?q=', '?q=a', '?q=%3F%21', '?q='.urlencode('  ')] as $query) {
            $this->getJson("/api/admin/search{$query}")->assertOk()->assertExactJson(['words' => [], 'groups' => []]);
        }
        $this->getJson('/api/admin/search?q='.str_repeat('a', 201))->assertUnprocessable()->assertJsonValidationErrors('q');
    }

    public function test_every_result_leads_to_a_place_that_exists(): void
    {
        ContactMessage::factory()->create();
        $paths = collect(['accueil', 'passot', 'image', 'nosy be', 'circuit', 'produit', 'partenaire', 'guide', 'email', 'message', 'ajouter', 'réglages', 'historique', 'traductions', 'site', 'panorama', 'sunset', 'lac'])
            ->flatMap(fn (string $query): Collection => $this->search($query)->pluck('path'))
            ->unique();

        $this->assertGreaterThan(50, $paths->count());
        $paths->each(fn (string $path) => $this->assertPlaceExists($path));
    }

    // ---------- Aide ----------

    public function test_the_help_explains_every_topic_with_steps(): void
    {
        $this->signIn();

        $topics = collect($this->getJson('/api/admin/help')->assertOk()->json('topics'));

        $this->assertGreaterThan(15, $topics->count());
        $this->assertSame($topics->count(), $topics->unique('id')->count());
        foreach ($topics as $topic) {
            $this->assertMatchesRegularExpression('/^[a-z-]+$/', $topic['id']);
            $this->assertGreaterThan(1, count($topic['steps']), $topic['id']);
            $this->assertNotEmpty($topic['title'].$topic['intro'].$topic['icon'], $topic['id']);
            $this->assertNotEmpty($topic['screens'], "{$topic['id']} n'est proposé par le bouton « ? » d'aucun écran.");
        }
    }

    public function test_every_link_and_screen_of_the_help_exists(): void
    {
        foreach (config('admin_help.topics') as $topic) {
            foreach ($topic['links'] as $link) {
                $this->assertPlaceExists($link['path']);
            }
            foreach (array_diff($topic['screens'], ['/s']) as $screen) {
                // « * » : au moins un écran a cet onglet.
                [, $tab] = array_pad(explode('*/', $screen), 2, null);
                $section = $tab === null ? null : (ListTypes::all()[$tab]['section'] ?? 'accueil');
                $this->assertPlaceExists(str_replace('*', (string) $section, $screen));
            }
        }
    }

    public function test_every_screen_has_a_help_topic(): void
    {
        $screens = collect(config('admin_help.topics'))->pluck('screens')->flatten()->unique();

        foreach (['/', '/s', ...array_map(fn (string $view): string => "/{$view}", array_keys(self::VIEWS))] as $screen) {
            $this->assertContains($screen, $screens->all());
        }
    }

    /** Un bouton renommé rend l'aide fausse : les noms entre « » doivent être écrits quelque part à l'écran. */
    public function test_the_help_only_names_things_written_on_the_screens(): void
    {
        $screens = collect(File::allFiles(base_path('../front/admin')))
            ->filter(fn (\SplFileInfo $file): bool => in_array($file->getExtension(), ['js', 'html'], true))
            ->map(fn (\SplFileInfo $file): string => File::get($file->getPathname()))
            ->implode("\n");
        $words = str_replace("\\'", "'", $screens)."\n".json_encode([
            ContentSections::SECTIONS, ListTypes::all(), ContentHistory::KINDS, RichText::COLORS, PageImages::defaults('commun'),
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        foreach (config('admin_help.topics') as $topic) {
            preg_match_all('/« (.+?) »/u', implode("\n", [$topic['title'], $topic['intro'], ...$topic['steps']]), $names);
            foreach ($names[1] as $name) {
                $this->assertTrue(str_contains($words, $name), "« {$name} » (aide « {$topic['id']} ») n'est écrit sur aucun écran.");
            }
        }
    }

    // ---------- Outils ----------

    /**
     * Tous les résultats, dans l'ordre affiché.
     *
     * @return Collection<int, array<string, mixed>>
     */
    private function search(string $query): Collection
    {
        return $this->resultGroups($query)->flatMap(fn (array $group): array => $group['items'])->values();
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    private function resultsIn(string $query, string $key): Collection
    {
        return collect($this->resultGroups($query)->firstWhere('key', $key)['items'] ?? []);
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    private function resultGroups(string $query): Collection
    {
        $this->signIn();

        return collect($this->getJson('/api/admin/search?q='.urlencode($query))->assertOk()->json('groups'));
    }

    /** Une adresse de l'admin : l'écran, l'onglet et le champ existent. */
    private function assertPlaceExists(string $path): void
    {
        $parts = explode('/', trim($path, '/'));

        if ($path === '/') {
            return;
        }

        if ($parts[0] !== 's') {
            $this->assertArrayHasKey($parts[0], self::VIEWS, $path);
            if ($parts[0] === 'aide' && isset($parts[1])) {
                $this->assertContains($parts[1], array_column(config('admin_help.topics'), 'id'), $path);
            } elseif ($path === '/messages/indesirables') {
                $this->assertStringContainsString("const SPAM = 'indesirables';", File::get(base_path('../front/admin/js/views/messages.js')));
            } elseif ($parts[0] === 'messages' && isset($parts[1])) {
                $this->assertModelExists(ContactMessage::query()->findOrFail((int) $parts[1]));
            } elseif (isset($parts[1])) {
                $view = File::get(base_path('../front/admin/js/views/'.self::VIEWS[$parts[0]].'.js'));
                $this->assertTrue(str_contains($view, "data-anchor=\"{$parts[1]}\""), "{$path} : l'écran n'a pas ce repère.");
            }

            return;
        }

        [, $section, $tab, $target] = array_pad($parts, 4, null);
        $this->assertArrayHasKey($section, ContentSections::SECTIONS, $path);
        [$key, $field, $lang] = array_pad(explode(':', (string) $target), 3, null);

        match (true) {
            $tab === null => null,
            $tab === 'textes' && $target === null => $this->assertNotEmpty(PageTexts::defaults($section), $path),
            $tab === 'images' && $target === null => $this->assertNotEmpty(PageImages::defaults($section), $path),
            $tab === 'textes' => $this->assertTrue(isset(PageTexts::defaults($section)[$key]) && in_array($field, [null, ...PageTexts::LANGUAGES], true), $path),
            $tab === 'images' => $this->assertArrayHasKey($key, PageImages::defaults($section), $path),
            $tab === 'coordonnees' => $this->assertTrue($section === 'commun' && ($target === null || in_array($key, (new Setting)->draftableAttributes(), true)), $path),
            default => (function () use ($section, $tab, $key, $field, $lang, $path): void {
                $list = ListTypes::forSection($section)[$tab] ?? null;
                $this->assertNotNull($list, $path);
                if ($key === '' || $key === 'nouveau') {
                    return;
                }
                $item = $list['model']::query()->findOrFail((int) $key);
                if ($field !== null) {
                    $this->assertNotNull(data_get($item->toArray(), $field), $path);
                    $this->assertContains($lang, [null, ...PageTexts::LANGUAGES], $path);
                }
            })(),
        };
    }
}
