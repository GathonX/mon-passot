<?php

namespace Tests\Feature;

use App\Models\Circuit;
use App\Models\PageText;
use App\Support\Translation\Translator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\ActsAsAdmin;
use Tests\Concerns\FakesTranslation;
use Tests\TestCase;

/**
 * La traduction automatique depuis le français à l'enregistrement dans l'admin (service MyMemory simulé).
 */
class AutoTranslationTest extends TestCase
{
    use ActsAsAdmin, FakesTranslation, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        config(['services.translation.provider' => 'mymemory']);
        Http::preventStrayRequests();
    }

    public function test_changing_the_french_translates_the_languages_left_untouched(): void
    {
        $this->fakeTranslator();
        $this->signIn();
        $old = $this->contactLabel();

        $this->putJson('/api/admin/sections/contact/texts', ['texts' => ['contact_label' => [
            ...$old, 'fr' => 'Écrivez-nous vite', 'pl' => 'Napisz do nas szybko',
        ]]])
            ->assertOk()
            ->assertJsonPath('message', 'Textes enregistrés et traduits automatiquement dans les autres langues.')
            ->assertJsonPath('warning', null);

        $row = PageText::query()->where(['page' => 'contact', 'key' => 'contact_label'])->firstOrFail()->withDraft();
        $this->assertSame('[en] Écrivez-nous vite', $row->value_en);
        $this->assertSame('Napisz do nas szybko', $row->value_pl);
        $this->assertSame('[it] Écrivez-nous vite', $row->value_it);
        $this->assertSame('[de] Écrivez-nous vite', $row->value_de);
        Http::assertSentCount(3);
    }

    public function test_a_text_whose_french_has_not_changed_is_not_sent(): void
    {
        $this->fakeTranslator();
        $this->signIn();

        $this->putJson('/api/admin/sections/contact/texts', ['texts' => ['contact_label' => [...$this->contactLabel(), 'en' => 'Write to us!']]])
            ->assertOk()
            ->assertJsonPath('message', 'Textes enregistrés.');

        $this->assertSame('Write to us!', PageText::query()->where(['page' => 'contact', 'key' => 'contact_label'])->firstOrFail()->withDraft()->value_en);
        Http::assertNothingSent();
    }

    public function test_when_the_service_fails_the_languages_keep_their_text_and_the_admin_is_warned(): void
    {
        $this->fakeTranslator(fn (): ?string => null);
        $this->signIn();
        $old = $this->contactLabel();

        $this->putJson('/api/admin/sections/contact/texts', ['texts' => ['contact_label' => [...$old, 'fr' => 'Écrivez-nous vite']]])
            ->assertOk()
            ->assertJsonPath('message', 'Textes enregistrés.')
            ->assertJsonPath('warning', 'La traduction automatique n\'a pas répondu (EN, PL, IT, DE) : ces langues gardent leur texte précédent. Réessayez plus tard en enregistrant à nouveau, ou traduisez-les vous-même.');

        $row = PageText::query()->where(['page' => 'contact', 'key' => 'contact_label'])->firstOrFail()->withDraft();
        $this->assertSame('Écrivez-nous vite', $row->value);
        $this->assertSame($old['en'], $row->value_en);
    }

    public function test_a_sentence_from_the_public_memory_of_the_service_is_never_used(): void
    {
        $sentence = 'Le coucher de soleil est magnifique.';
        $this->fakeTranslator(memory: [$sentence => 'E\' uno splendido tramonto, Kenny.']);

        $translations = Translator::fromConfig()->translate([
            'known' => ['text' => $sentence, 'languages' => ['it', 'de']],
            'new' => ['text' => 'Bienvenue au Mont Passot.', 'languages' => ['it']],
        ]);

        $this->assertSame(['it' => "[it] {$sentence}", 'de' => "[de] {$sentence}"], $translations['known']);
        $this->assertSame(['it' => '[it] Bienvenue au Mont Passot.'], $translations['new']);
        Http::assertSentCount(5);
    }

    public function test_the_machine_translation_is_preferred_to_the_sentence_put_forward_by_the_service(): void
    {
        Http::fake(['api.mymemory.translated.net/*' => Http::response([
            'responseStatus' => 200,
            'responseData' => ['translatedText' => 'Beautiful sunset'],
            'matches' => [
                ['translation' => 'Beautiful sunset', 'created-by' => 'MateCat'],
                ['translation' => 'The sunset is beautiful.', 'created-by' => 'MT!'],
            ],
        ])]);

        $translations = Translator::fromConfig()->translate(['a' => ['text' => 'Le coucher de soleil est magnifique.', 'languages' => ['en']]]);

        $this->assertSame('The sunset is beautiful.', $translations['a']['en']);
        Http::assertSentCount(1);
    }

    public function test_a_sentence_without_machine_translation_counts_as_a_failure(): void
    {
        $sentence = 'Le coucher de soleil est magnifique.';
        $this->fakeTranslator(memory: [$sentence => 'Kenny', '{repere_1} '.$sentence => 'Kenny']);

        $translations = Translator::fromConfig()->translate(['a' => ['text' => $sentence, 'languages' => ['it']]]);

        $this->assertNull($translations['a']['it']);
        Http::assertSentCount(2);
    }

    public function test_a_translation_that_lost_the_mark_put_before_the_sentence_is_refused(): void
    {
        $sentence = 'Le coucher de soleil est magnifique.';
        $this->fakeTranslator(fn (): string => 'repere_1 Il tramonto è bellissimo.', memory: [$sentence => 'Kenny']);

        $translations = Translator::fromConfig()->translate(['a' => ['text' => $sentence, 'languages' => ['it']]]);

        $this->assertNull($translations['a']['it']);
    }

    public function test_nothing_is_sent_when_automatic_translation_is_turned_off(): void
    {
        config(['services.translation.provider' => 'none']);
        $this->fakeTranslator();
        $this->signIn();

        $this->putJson('/api/admin/sections/contact/texts', ['texts' => ['contact_label' => [...$this->contactLabel(), 'fr' => 'Écrivez-nous vite']]])->assertOk();

        Http::assertNothingSent();
    }

    public function test_html_tags_and_placeholders_are_kept_and_entities_become_characters(): void
    {
        // Comme MyMemory : balises gardées (parfois réécrites), espaces insécables en entités.
        $this->fakeTranslator(fn (string $text, string $lang): string => "[{$lang}]&nbsp;".str_replace('class="highlight"', 'class = "highlight"', $text));

        $translations = Translator::fromConfig()->translate(['intro' => [
            'text' => "Né en <span class=\"highlight\">1890</span> à Nancy.<br>\nÉcrivez à {email}.",
            'languages' => ['pl'],
        ]]);

        $this->assertSame("[pl]\u{00A0}Né en <span class=\"highlight\">1890</span> à Nancy.<br>\n[pl]\u{00A0}Écrivez à {email}.", $translations['intro']['pl']);
        Http::assertSentCount(2);
    }

    public function test_a_line_whose_tags_were_lost_is_translated_again_without_them(): void
    {
        $this->fakeTranslator(fn (string $text, string $lang): string => "[{$lang}] ".strip_tags($text));

        $translations = Translator::fromConfig()->translate(['intro' => [
            'text' => 'Né en <span class="highlight">1890</span> à Nancy.',
            'languages' => ['de'],
        ]]);

        $this->assertSame('[de] Né en 1890 à Nancy.', $translations['intro']['de']);
        Http::assertSentCount(2);
    }

    public function test_a_translation_that_loses_a_placeholder_is_refused(): void
    {
        $this->fakeTranslator(fn (string $text): string => str_replace('{email}', 'notre adresse', $text));

        $translations = Translator::fromConfig()->translate(['error' => ['text' => 'Écrivez à {email}.', 'languages' => ['en']]]);

        $this->assertNull($translations['error']['en']);
    }

    public function test_a_passage_marked_do_not_translate_and_the_alignment_are_kept(): void
    {
        $sent = [];
        $this->fakeTranslator(function (string $text, string $lang) use (&$sent): string {
            $sent[] = $text;

            return "[{$lang}] {$text}";
        });

        $translations = Translator::fromConfig()->translate(['visit' => [
            'text' => '<span style="display:block;text-align:center">Visitez le <span translate="no"><span style="color:#d9a441">Mont Passot</span></span> demain</span>',
            'languages' => ['en'],
        ]]);

        $this->assertSame('<span style="display:block;text-align:center">[en] Visitez le <span translate="no"><span style="color:#d9a441">Mont Passot</span></span> demain</span>', $translations['visit']['en']);
        $this->assertSame(['Visitez le {np_a} demain'], $sent);
    }

    public function test_tags_invented_by_the_service_never_reach_the_page(): void
    {
        $this->fakeTranslator(fn (string $text, string $lang): string => "<a>[{$lang}] ".strip_tags($text).'</a></p>');
        $this->signIn();

        $this->putJson('/api/admin/sections/contact/texts', ['texts' => ['contact_label' => [
            'fr' => 'Écrivez-<strong>nous</strong>', 'en' => '', 'pl' => '', 'it' => '', 'de' => '',
        ]]])->assertOk();
        $this->postJson('/api/admin/drafts/publish')->assertOk();

        $this->assertSame('[en] Écrivez-nous', $this->contactLabel()['en']);
    }

    public function test_a_long_text_is_sent_in_pieces_under_the_service_limit(): void
    {
        $this->fakeTranslator();
        $sentence = 'Le Mont Passot offre une vue exceptionnelle sur les lacs sacrés et les îles voisines de Nosy Be.';
        $text = implode(' ', array_fill(0, 15, $sentence));

        $translation = Translator::fromConfig()->translate(['long' => ['text' => $text, 'languages' => ['it']]])['long']['it'];

        Http::assertSent(fn (Request $request): bool => strlen($this->queryOf($request)['q']) <= 450);
        $this->assertGreaterThanOrEqual(4, count(Http::recorded()));
        $this->assertSame(15, substr_count($translation, 'Le Mont Passot offre'));
    }

    public function test_a_new_circuit_is_translated_with_its_points_and_captions(): void
    {
        $this->fakeTranslator();
        $this->signIn();
        $french = fn (?string $text): array => ['fr' => $text, 'en' => null, 'pl' => null, 'it' => null, 'de' => null];

        $item = $this->send('/api/admin/lists/circuits', [
            'title' => ['fr' => 'Les cascades', 'en' => 'The waterfalls', 'pl' => null, 'it' => null, 'de' => null],
            'icon' => 'fas fa-water',
            'subtitle' => $french(null),
            'description' => $french('Une balade fraîche.'),
            'points' => [['icon' => 'fas fa-clock', 'text' => $french('Durée : 2 h')]],
            'slides' => [['image_path' => null, 'original_image' => null, 'caption' => $french('La grande cascade')]],
        ], ['slides' => [0 => ['image_path' => $this->jpeg()]]])
            ->assertCreated()
            ->assertJsonPath('message', 'Circuit ajouté : il apparaîtra sur le site à la publication. Textes traduits automatiquement.')
            ->json('item');

        $circuit = Circuit::query()->findOrFail($item['id']);
        $this->assertSame('The waterfalls', $circuit->title['en']);
        $this->assertSame('[pl] Les cascades', $circuit->title['pl']);
        $this->assertNull($circuit->subtitle['de']);
        $this->assertSame('[it] Une balade fraîche.', $circuit->description['it']);
        $this->assertSame('[de] Durée : 2 h', $circuit->points[0]['text']['de']);
        $this->assertSame('[en] La grande cascade', $circuit->slides[0]['caption']['en']);
    }

    public function test_reordering_the_points_of_a_circuit_keeps_their_translations(): void
    {
        $this->fakeTranslator();
        $this->signIn();
        $item = collect($this->getJson('/api/admin/lists/circuits')->json('items'))->firstWhere('title', 'Circuit Antsidihy');
        $values = $item['values'];
        $values['points'] = array_reverse($values['points']);
        $values['points'][0]['text']['fr'] .= ' environ';

        $this->send("/api/admin/lists/circuits/{$item['id']}", $values)->assertOk();

        $points = Circuit::query()->findOrFail($item['id'])->withDraft()->points;
        $this->assertSame(array_reverse($item['values']['points'])[1]['text'], $points[1]['text']);
        $this->assertSame('[en] '.$values['points'][0]['text']['fr'], $points[0]['text']['en']);
        Http::assertSentCount(4);
    }

    /**
     * @return array<string, string|null>
     */
    private function contactLabel(): array
    {
        $row = PageText::query()->where(['page' => 'contact', 'key' => 'contact_label'])->firstOrFail();

        return ['fr' => $row->value, 'en' => $row->value_en, 'pl' => $row->value_pl, 'it' => $row->value_it, 'de' => $row->value_de];
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $files
     */
    private function send(string $url, array $data, array $files = []): TestResponse
    {
        return $this->post($url, ['data' => json_encode($data), 'files' => $files], ['Accept' => 'application/json']);
    }
}
