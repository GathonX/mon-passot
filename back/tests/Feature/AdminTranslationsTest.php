<?php

namespace Tests\Feature;

use App\Models\Circuit;
use App\Models\KeptWord;
use App\Models\PageText;
use App\Support\Translation\Translator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\ActsAsAdmin;
use Tests\Concerns\FakesTranslation;
use Tests\TestCase;

/**
 * L'écran « Traductions » : toutes les traductions au même endroit, corrigées ou traduites automatiquement (brouillon),
 * et les mots jamais traduits.
 */
class AdminTranslationsTest extends TestCase
{
    use ActsAsAdmin, FakesTranslation, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
    }

    public function test_the_screen_needs_a_session(): void
    {
        $this->getJson('/api/admin/translations')->assertUnauthorized();
        $this->putJson('/api/admin/translations', ['ref' => 'text:contact:contact_label', 'lang' => 'en', 'value' => 'x'])->assertUnauthorized();
        $this->postJson('/api/admin/translations/machine', ['ref' => 'text:contact:contact_label', 'lang' => 'en'])->assertUnauthorized();
        $this->postJson('/api/admin/translations/kept-words', ['word' => 'Nosy Be'])->assertUnauthorized();
    }

    public function test_every_translated_text_of_the_pages_and_lists_is_listed(): void
    {
        $this->signIn();
        $circuit = Circuit::query()->orderBy('id')->firstOrFail();

        $response = $this->getJson('/api/admin/translations')->assertOk()
            ->assertJsonPath('languages', ['en' => 'Anglais', 'pl' => 'Polonais', 'it' => 'Italien', 'de' => 'Allemand'])
            ->assertJsonPath('sections.contact', 'Contact')
            ->assertJsonPath('enabled', false);
        $entries = collect($response->json('entries'))->keyBy('ref');

        $label = $entries['text:contact:contact_label'];
        $this->assertSame('contact', $label['section']);
        $this->assertSame('rich', $label['format']);
        $this->assertSame('Contactez-nous', $label['fr']);
        $this->assertSame(['en', 'pl', 'it', 'de'], array_keys($label['values']));

        $point = $entries["list:circuits:{$circuit->id}:points.0.text"];
        $this->assertSame('circuits', $point['section']);
        $this->assertSame($circuit->points[0]['text']['fr'], $point['fr']);
        $this->assertSame($circuit->points[0]['text']['de'], $point['values']['de']);
        $this->assertStringContainsString('Points pratiques n° 1', $point['place']);

        $this->assertArrayNotHasKey('text:produits:prod_hero_badge_value', $entries->all(), 'Un texte identique dans toutes les langues n\'a rien à traduire.');
    }

    public function test_a_corrected_translation_is_a_draft_and_keeps_only_the_allowed_formatting(): void
    {
        $this->signIn();
        $before = PageText::query()->where(['page' => 'contact', 'key' => 'contact_label'])->firstOrFail();

        $this->putJson('/api/admin/translations', ['ref' => 'text:contact:contact_label', 'lang' => 'en', 'value' => '<b>Write</b> to us<script>alert(1)</script>'])
            ->assertOk()
            ->assertJsonPath('entry.values.en', '<strong>Write</strong> to us');

        $row = $before->fresh();
        $this->assertSame($before->value_en, $row->value_en, 'Le site ne change pas avant « Publier ».');
        $this->assertSame('<strong>Write</strong> to us', $row->withDraft()->value_en);
        $this->assertSame($before->value_pl, $row->withDraft()->value_pl);
    }

    public function test_a_translation_inside_a_menu_link_cannot_get_a_link_and_follows_the_french_alignment(): void
    {
        $this->signIn();
        $this->putJson('/api/admin/sections/contact/texts', ['texts' => ['contact_label' => [
            ...$this->values('contact', 'contact_label'), 'fr' => '<span style="display:block;text-align:center">Contactez-nous</span>',
        ]]])->assertOk();

        $this->putJson('/api/admin/translations', ['ref' => 'text:commun:nav_home', 'lang' => 'it', 'value' => '<a href="Contact.html">Casa</a>'])
            ->assertJsonPath('entry.values.it', 'Casa');
        $this->putJson('/api/admin/translations', ['ref' => 'text:contact:contact_label', 'lang' => 'de', 'value' => 'Schreiben Sie uns'])
            ->assertJsonPath('entry.values.de', '<span style="display:block;text-align:center">Schreiben Sie uns</span>');
    }

    public function test_an_unchanged_translation_stays_written_as_before(): void
    {
        $this->signIn();
        $original = PageText::query()->where(['page' => 'nous', 'key' => 'mission_p1'])->firstOrFail();

        $this->putJson('/api/admin/translations', ['ref' => 'text:nous:mission_p1', 'lang' => 'en', 'value' => str_replace("'", '"', $original->value_en)])->assertOk();

        $this->assertNull($original->fresh()->draft);
    }

    public function test_the_translation_of_a_circuit_point_is_corrected_alone(): void
    {
        $this->signIn();
        $circuit = Circuit::query()->orderBy('id')->firstOrFail();

        $this->putJson('/api/admin/translations', ['ref' => "list:circuits:{$circuit->id}:points.0.text", 'lang' => 'en', 'value' => 'Distance: about 4 km'])->assertOk();

        $points = $circuit->fresh()->withDraft()->points;
        $this->assertSame('Distance: about 4 km', $points[0]['text']['en']);
        $this->assertSame($circuit->points[0]['text']['pl'], $points[0]['text']['pl']);
        $this->assertSame($circuit->points[1], $points[1]);
        $this->assertSame($circuit->points[0]['text']['en'], $circuit->fresh()->points[0]['text']['en'], 'Le site ne change pas avant « Publier ».');
    }

    public function test_unknown_texts_and_too_long_translations_are_refused(): void
    {
        $this->signIn();
        $circuit = Circuit::query()->orderBy('id')->firstOrFail();

        $this->putJson('/api/admin/translations', ['ref' => 'text:contact:inconnu', 'lang' => 'en', 'value' => 'x'])->assertNotFound();
        $this->putJson('/api/admin/translations', ['ref' => 'text:produits:prod_hero_badge_value', 'lang' => 'en', 'value' => 'x'])->assertNotFound();
        $this->putJson('/api/admin/translations', ['ref' => 'text:contact:contact_label', 'lang' => 'fr', 'value' => 'x'])->assertJsonValidationErrors('lang');
        $this->putJson('/api/admin/translations', ['ref' => "list:circuits:{$circuit->id}:title", 'lang' => 'en', 'value' => str_repeat('a', 151)])->assertJsonValidationErrors('value');
    }

    public function test_an_automatic_translation_is_proposed_or_saved(): void
    {
        $this->signIn();
        $this->postJson('/api/admin/translations/machine', ['ref' => 'text:contact:contact_label', 'lang' => 'pl'])
            ->assertJsonValidationErrors(['lang' => 'La traduction automatique est désactivée sur ce site.']);

        config(['services.translation.provider' => 'mymemory']);
        $this->fakeTranslator();

        $this->postJson('/api/admin/translations/machine', ['ref' => 'text:contact:contact_label', 'lang' => 'pl'])
            ->assertOk()
            ->assertJsonPath('value', '[pl] Contactez-nous');
        $this->assertNull(PageText::query()->where(['page' => 'contact', 'key' => 'contact_label'])->firstOrFail()->draft);

        $this->postJson('/api/admin/translations/machine', ['ref' => 'text:contact:contact_label', 'lang' => 'pl', 'save' => true])
            ->assertOk()
            ->assertJsonPath('entry.values.pl', '[pl] Contactez-nous');
    }

    public function test_when_the_service_fails_nothing_changes(): void
    {
        $this->signIn();
        config(['services.translation.provider' => 'mymemory']);
        $this->fakeTranslator(fn (): ?string => null);

        $this->postJson('/api/admin/translations/machine', ['ref' => 'text:contact:contact_label', 'lang' => 'it', 'save' => true])
            ->assertJsonValidationErrors(['lang' => 'Le service de traduction n\'a pas répondu. Réessayez dans un instant.']);
        $this->assertNull(PageText::query()->where(['page' => 'contact', 'key' => 'contact_label'])->firstOrFail()->draft);
    }

    public function test_kept_words_are_added_once_and_removed(): void
    {
        $this->signIn();

        $this->postJson('/api/admin/translations/kept-words', ['word' => '  Mont   Passot '])
            ->assertCreated()
            ->assertJsonPath('kept_words.0.word', 'Mont Passot');
        $this->postJson('/api/admin/translations/kept-words', ['word' => 'Mont Passot'])->assertJsonValidationErrors(['word' => 'Ce mot est déjà dans la liste.']);
        $this->postJson('/api/admin/translations/kept-words', ['word' => ' … '])->assertJsonValidationErrors('word');

        $word = KeptWord::query()->sole();
        $this->deleteJson("/api/admin/translations/kept-words/{$word->id}")->assertOk()->assertJsonPath('kept_words', []);
    }

    public function test_the_automatic_translation_keeps_the_kept_words_as_they_are(): void
    {
        KeptWord::query()->create(['word' => 'Passot']);
        KeptWord::query()->create(['word' => 'Mont Passot']);
        config(['services.translation.provider' => 'mymemory']);
        $sent = [];
        $this->fakeTranslator(function (string $text, string $lang) use (&$sent): string {
            $sent[] = $text;

            return "[{$lang}] {$text}";
        });

        $translation = Translator::fromConfig()->translate(['visit' => [
            'text' => 'Le <a href="Capitaine.html#Passot">Mont Passot</a> et le capitaine Passot, pas les Passotins',
            'languages' => ['en'],
        ]])['visit']['en'];

        $this->assertSame(['Le <a href="Capitaine.html#Passot">{np_a}</a> et le capitaine {np_b}, pas les Passotins'], $sent);
        $this->assertSame('[en] Le <a href="Capitaine.html#Passot">Mont Passot</a> et le capitaine Passot, pas les Passotins', $translation);
    }

    /**
     * @return array<string, string|null>
     */
    private function values(string $page, string $key): array
    {
        $row = PageText::query()->where(['page' => $page, 'key' => $key])->firstOrFail();

        return ['fr' => $row->value, 'en' => $row->value_en, 'pl' => $row->value_pl, 'it' => $row->value_it, 'de' => $row->value_de];
    }
}
