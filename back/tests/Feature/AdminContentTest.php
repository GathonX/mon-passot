<?php

namespace Tests\Feature;

use App\Models\PageImage;
use App\Models\PageText;
use App\Models\Setting;
use App\Support\AdminButton;
use App\Support\LanguageMemory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\ActsAsAdmin;
use Tests\TestCase;

/**
 * Textes, images et coordonnées modifiés depuis l'admin : brouillon, aperçu, publication.
 */
class AdminContentTest extends TestCase
{
    use ActsAsAdmin, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
    }

    public function test_the_admin_screens_require_a_session(): void
    {
        foreach (['/api/admin/sections', '/api/admin/sections/accueil', '/api/admin/drafts', '/api/admin/preview', '/api/admin/lists/team'] as $url) {
            $this->getJson($url)->assertUnauthorized();
        }
        $this->putJson('/api/admin/sections/contact/texts', ['texts' => ['contact_label' => ['fr' => 'x']]])->assertUnauthorized();
    }

    public function test_an_admin_address_opened_in_the_browser_without_a_session_says_so(): void
    {
        $this->get('/api/admin/sections')
            ->assertUnauthorized()
            ->assertJsonPath('message', 'Unauthenticated.');
    }

    public function test_a_section_lists_its_texts_images_lists_and_settings(): void
    {
        $this->signIn();

        $this->getJson('/api/admin/sections/commun')
            ->assertOk()
            ->assertJsonPath('label', 'Tout le site')
            ->assertJsonPath('settings.values.email', 'montpassot@gmail.com')
            ->assertJsonPath('lists.0.type', 'partners')
            ->assertJsonFragment(['key' => 'nav_button', 'translatable' => false, 'values' => ['fr' => 'ACTIVITÉS & VISITES']])
            ->assertJsonFragment(['key' => 'logo', 'url' => '/Follio/Logo/MPassot.jfif', 'replaced' => false]);

        $this->getJson('/api/admin/sections')->assertOk()->assertJsonPath('sections.0.key', 'commun')->assertJsonPath('sections.0.pending', 0);
        $this->getJson('/api/admin/sections/inconnue')->assertNotFound();
    }

    public function test_a_text_stays_a_draft_until_it_is_published(): void
    {
        $this->signIn();

        $this->putJson('/api/admin/sections/contact/texts', ['texts' => ['contact_label' => [
            'fr' => 'Écrivez-nous', 'en' => 'Write to us', 'pl' => '', 'it' => 'Scriveteci', 'de' => 'Schreiben Sie uns',
        ]]])->assertOk()->assertJsonFragment(['key' => 'contact_label', 'draft' => true]);

        $this->get('/Contact.html')->assertDontSee('data-i18n="contact_label">Écrivez-nous', false);
        $this->assertStringContainsString('data-i18n="contact_label">Écrivez-nous</div>', $this->preview('Contact'));
        $this->getJson('/api/admin/drafts')
            ->assertJsonPath('total', 1)
            ->assertJsonPath('sections.0.section', 'contact')
            ->assertJsonPath('sections.0.changes.0.status', 'modified');

        $this->postJson('/api/admin/drafts/publish', ['section' => 'contact'])->assertOk()->assertJsonPath('count', 1);

        $this->get('/Contact.html')->assertSee('data-i18n="contact_label">Écrivez-nous</div>', false);
        $row = PageText::query()->where(['page' => 'contact', 'key' => 'contact_label'])->firstOrFail();
        $this->assertNull($row->draft);
        $this->assertNull($row->value_pl);
        $this->getJson('/api/admin/drafts')->assertJsonPath('total', 0);
    }

    public function test_a_text_changed_back_to_its_published_value_is_no_longer_a_draft(): void
    {
        $this->signIn();
        $original = PageText::query()->where(['page' => 'contact', 'key' => 'contact_label'])->firstOrFail();
        $values = ['fr' => $original->value, 'en' => $original->value_en, 'pl' => $original->value_pl, 'it' => $original->value_it, 'de' => $original->value_de];

        $this->putJson('/api/admin/sections/contact/texts', ['texts' => ['contact_label' => [...$values, 'fr' => 'Autre']]])->assertOk();
        $this->putJson('/api/admin/sections/contact/texts', ['texts' => ['contact_label' => $values]])->assertOk();

        $this->assertNull($original->fresh()->draft);
    }

    public function test_untranslated_texts_and_counters_are_checked(): void
    {
        $this->signIn();

        $this->putJson('/api/admin/sections/accueil/texts', ['texts' => ['numbers_altitude_count' => ['fr' => '329 m']]])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['texts.numbers_altitude_count.fr' => 'nombre entier']);
        $this->putJson('/api/admin/sections/accueil/texts', ['texts' => ['video_url' => ['fr' => 'javascript:alert(1)']]])
            ->assertUnprocessable();
        $this->putJson('/api/admin/sections/accueil/texts', ['texts' => ['cle_inconnue' => ['fr' => 'x']]])
            ->assertUnprocessable();

        $this->putJson('/api/admin/sections/accueil/texts', ['texts' => ['numbers_altitude_count' => ['fr' => '330', 'en' => 'ignoré']]])->assertOk();
        $this->postJson('/api/admin/drafts/publish')->assertOk();

        $this->get('/Accueil.html')->assertSee('data-count="330"', false);
        $this->assertNull(PageText::query()->where(['page' => 'accueil', 'key' => 'numbers_altitude_count'])->value('value_en'));
    }

    public function test_an_image_is_replaced_at_publication_and_the_old_upload_is_deleted_with_its_history(): void
    {
        $this->signIn();

        $first = $this->postJson('/api/admin/sections/nous/images/mission_1', ['image' => $this->jpeg(), 'alt' => 'Nouvelle mission'])
            ->assertOk()->assertJsonPath('image.replaced', true)->assertJsonPath('image.draft', true)->json('image.url');
        $this->get('/Nous.html')->assertDontSee($first, false);
        $this->assertStringContainsString('<img loading="lazy" src="'.$first.'" alt="Nouvelle mission">', $this->preview('Nous'));

        $this->postJson('/api/admin/drafts/publish')->assertOk();
        $this->get('/Nous.html')->assertSee('<img loading="lazy" src="'.$first.'" alt="Nouvelle mission">', false);
        $firstPath = PageImage::query()->where(['page' => 'nous', 'key' => 'mission_1'])->value('path');
        Storage::disk('public')->assertExists($firstPath);

        $this->postJson('/api/admin/sections/nous/images/mission_1', ['image' => $this->jpeg()])->assertOk();
        $secondPath = PageImage::query()->where(['page' => 'nous', 'key' => 'mission_1'])->firstOrFail()->draft['path'];
        $this->postJson('/api/admin/drafts/publish')->assertOk();

        // L'historique garde l'ancienne image (pour pouvoir revenir en arrière) ; elle part avec lui.
        Storage::disk('public')->assertExists($firstPath);
        $this->forgetHistory();
        Storage::disk('public')->assertMissing($firstPath);
        Storage::disk('public')->assertExists($secondPath);
    }

    public function test_a_discarded_image_is_deleted_with_its_history_and_the_original_can_be_restored(): void
    {
        $this->signIn();

        $this->postJson('/api/admin/sections/contact/images/hero', ['image' => $this->jpeg()])->assertOk();
        $draftPath = PageImage::query()->where(['page' => 'contact', 'key' => 'hero'])->firstOrFail()->draft['path'];
        $this->assertStringContainsString('<style>:root{--img-hero:url(', $this->preview('Contact'));

        $this->postJson('/api/admin/drafts/discard', ['section' => 'contact'])->assertOk()->assertJsonPath('count', 1);
        Storage::disk('public')->assertExists($draftPath);
        $this->forgetHistory();
        Storage::disk('public')->assertMissing($draftPath);

        $this->postJson('/api/admin/sections/contact/images/hero', ['image' => $this->jpeg()])->assertOk();
        $this->postJson('/api/admin/drafts/publish')->assertOk();
        $this->postJson('/api/admin/sections/contact/images/hero', ['reset' => true])
            ->assertOk()->assertJsonPath('image.replaced', false)->assertJsonPath('image.url', '/Follio/Img/Accueil/Capture.jpg');
        $this->postJson('/api/admin/drafts/publish')->assertOk();

        $this->get('/Contact.html')->assertDontSee('<style>:root{', false);
    }

    public function test_only_images_are_accepted(): void
    {
        $this->signIn();
        $path = tempnam(sys_get_temp_dir(), 'txt');
        file_put_contents($path, '<?php echo "pirate";');

        $this->postJson('/api/admin/sections/contact/images/hero', ['image' => new UploadedFile($path, 'photo.jpg', 'image/jpeg', null, true)])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['image' => 'Le fichier doit être une image.']);
        $this->postJson('/api/admin/sections/contact/images/inconnue', ['reset' => true])->assertNotFound();
    }

    public function test_contact_details_are_published_on_every_page(): void
    {
        $this->signIn();

        $this->putJson('/api/admin/settings', ['phone' => '+261 34 00 000 00', 'email' => 'accueil@exemple.mg', 'facebook_url' => null, 'instagram_url' => 'https://www.instagram.com/exemple/'])
            ->assertOk()->assertJsonPath('settings.draft', true);
        $this->get('/Contact.html')->assertDontSee('+261 34 00 000 00');
        $this->assertStringContainsString('href="tel:+261 34 00 000 00"', $this->preview('Nous'));

        $this->postJson('/api/admin/drafts/publish', ['section' => 'commun'])->assertOk();

        $this->get('/Capitaine.html')->assertSee('href="mailto:accueil@exemple.mg"', false);
        $this->assertSame('+261 34 00 000 00', Setting::current()->phone);
        $this->putJson('/api/admin/settings', ['phone' => 'appelez-nous', 'email' => 'pas-un-email'])
            ->assertUnprocessable()->assertJsonValidationErrors(['phone', 'email']);
    }

    public function test_preview_links_are_signed_and_expire(): void
    {
        $this->signIn();

        $links = $this->getJson('/api/admin/preview')->assertOk()->assertJsonPath('minutes', 30)->json('pages');

        $this->assertSame(['index', 'Accueil', 'Nous', 'Circuits', 'Produits', 'Capitaine', 'Contact'], array_column($links, 'page'));
        $this->get($links[1]['url'])->assertOk()->assertSee('Aperçu — modifications pas encore publiées')->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        $this->get('/Accueil.html?apercu=1')->assertForbidden();
        $this->get(str_replace('apercu=1', 'apercu=2', $links[1]['url']))->assertForbidden();
        $this->travel(31)->minutes();
        $this->get($links[1]['url'])->assertForbidden();
    }

    public function test_following_a_link_of_the_preview_opens_the_preview_of_the_other_page_until_the_same_time(): void
    {
        $this->signIn();
        $links = collect($this->getJson('/api/admin/preview')->assertOk()->json('pages'))->pluck('url', 'page');
        $this->travel(20)->minutes();

        $html = $this->get($links['Accueil'])->assertOk()->getContent();
        $this->assertSame(1, preg_match('~var links=(\{[^}]*\});~', $html, $match), 'liens d\'aperçu introuvables');
        $followed = json_decode($match[1], true);

        $this->assertSame($links->all(), $followed);
        $this->get($followed['Contact'])->assertOk()->assertSee('Aperçu — modifications pas encore publiées')
            ->assertSee(LanguageMemory::SCRIPT, false);
        $this->travel(11)->minutes();
        $this->get($followed['Contact'])->assertForbidden();
    }

    public function test_the_admin_button_is_not_added_to_the_preview(): void
    {
        $this->signIn();

        $this->assertStringNotContainsString(AdminButton::script('Accueil'), $this->preview('Accueil'));
    }
}
