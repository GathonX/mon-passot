<?php

namespace Tests\Feature;

use App\Models\Circuit;
use App\Models\GalleryImage;
use App\Models\TeamMember;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\ActsAsAdmin;
use Tests\TestCase;

/**
 * Les listes modifiées depuis l'admin : ajout, modification, suppression, ordre ; brouillon jusqu'à la publication.
 */
class AdminListsTest extends TestCase
{
    use ActsAsAdmin, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        $this->signIn();
    }

    public function test_a_list_shows_its_fields_and_items_with_their_images(): void
    {
        $this->getJson('/api/admin/lists/team')
            ->assertOk()
            ->assertJsonPath('fields.0.name', 'name')
            ->assertJsonCount(10, 'items')
            ->assertJsonPath('items.0.title', 'BOTRALAHY Caril Stipemitchite')
            ->assertJsonPath('items.0.status', null)
            ->assertJsonPath('items.0.thumbnail', '/Follio/Img/Nous/BOTRALAHY%20Caril%20Stipemitchite%20%20Directeur%20Ex%C3%A9cutif.jpeg');

        $this->getJson('/api/admin/lists/circuits')->assertOk()->assertJsonPath('items.0.thumbnail', '/Follio/Img/Circuits/Crocodile.jpg');
        $this->getJson('/api/admin/lists/inconnue')->assertNotFound();
    }

    public function test_a_new_member_appears_on_the_site_only_once_published(): void
    {
        $response = $this->send('/api/admin/lists/team', ['name' => 'RAKOTO Jean', 'role' => 'Guide', 'photo_path' => null], ['photo_path' => $this->jpeg()])
            ->assertCreated()
            ->assertJsonPath('item.status', 'new');
        $photo = $response->json('item.values.photo_path');
        Storage::disk('public')->assertExists($photo);

        $this->get('/Nous.html')->assertDontSee('RAKOTO Jean');
        $this->assertStringContainsString('<span class="team-num">11</span>', $this->preview('Nous'));

        $this->postJson('/api/admin/drafts/publish', ['section' => 'nous'])->assertOk()->assertJsonPath('count', 1);

        $this->get('/Nous.html')->assertSee('<h4>RAKOTO Jean</h4>', false)->assertSee(Storage::disk('public')->url($photo), false);
    }

    public function test_changes_to_a_published_member_wait_for_publication(): void
    {
        $member = TeamMember::query()->where('name', 'ARISTIDE')->firstOrFail();

        $this->send("/api/admin/lists/team/{$member->id}", ['name' => 'ARISTIDE', 'role' => 'Chef gardien', 'photo_path' => null, 'facebook_url' => 'https://www.facebook.com/aristide'])
            ->assertOk()
            ->assertJsonPath('item.status', 'modified');

        $this->get('/Nous.html')->assertSee('<span class="team-role">Gardien</span>', false);
        $this->assertStringContainsString('<span class="team-role">Chef gardien</span>', $this->preview('Nous'));

        $this->postJson('/api/admin/drafts/discard', ['section' => 'nous'])->assertOk();
        $this->assertSame('Gardien', $member->fresh()->withDraft()->role);
        $this->assertStringNotContainsString('Chef gardien', $this->preview('Nous'));
    }

    public function test_a_deleted_member_stays_public_until_publication_and_can_be_restored(): void
    {
        $member = TeamMember::query()->where('name', 'ARISTIDE')->firstOrFail();

        $this->deleteJson("/api/admin/lists/team/{$member->id}")->assertOk()->assertJsonPath('item.status', 'deleted');
        $this->get('/Nous.html')->assertSee('ARISTIDE');
        $this->assertStringNotContainsString('ARISTIDE', $this->preview('Nous'));

        $this->postJson("/api/admin/lists/team/{$member->id}/restore")->assertOk()->assertJsonPath('item.status', null);
        $this->assertStringContainsString('ARISTIDE', $this->preview('Nous'));

        $this->deleteJson("/api/admin/lists/team/{$member->id}")->assertOk();
        $this->postJson('/api/admin/drafts/publish')->assertOk();
        $this->get('/Nous.html')->assertDontSee('ARISTIDE');
        $this->assertNull(TeamMember::query()->find($member->id));
    }

    public function test_an_unpublished_item_is_deleted_right_away_with_its_image(): void
    {
        $item = $this->send('/api/admin/lists/gallery', ['image_path' => null, 'alt' => 'Baobab'], ['image_path' => $this->jpeg()])->assertCreated()->json('item');

        $this->deleteJson("/api/admin/lists/gallery/{$item['id']}")->assertOk()->assertJsonPath('item', null);

        $this->assertNull(GalleryImage::query()->find($item['id']));
        Storage::disk('public')->assertMissing($item['values']['image_path']);
    }

    public function test_a_replaced_image_is_deleted_with_its_history_after_publication(): void
    {
        $item = $this->send('/api/admin/lists/gallery', ['image_path' => null, 'alt' => 'Baobab'], ['image_path' => $this->jpeg()])->json('item');
        $this->postJson('/api/admin/drafts/publish')->assertOk();

        $this->send("/api/admin/lists/gallery/{$item['id']}", ['image_path' => null, 'alt' => 'Baobab'], ['image_path' => $this->jpeg()])->assertOk();
        Storage::disk('public')->assertExists($item['values']['image_path']);
        $this->postJson('/api/admin/drafts/publish')->assertOk();

        Storage::disk('public')->assertExists($item['values']['image_path']);
        $this->forgetHistory();
        Storage::disk('public')->assertMissing($item['values']['image_path']);
    }

    public function test_the_order_is_published_with_the_rest(): void
    {
        $ids = GalleryImage::query()->ordered()->pluck('id')->all();

        $this->putJson('/api/admin/lists/gallery/order', ['ids' => array_reverse($ids)])->assertOk();
        $this->get('/Accueil.html')->assertSeeInOrder(['alt="Panorama"', 'alt="Sentier"'], false);
        $this->assertMatchesRegularExpression('/alt="Sentier".*alt="Panorama"/s', $this->preview('Accueil'));

        $this->postJson('/api/admin/drafts/publish')->assertOk();
        $this->get('/Accueil.html')->assertSeeInOrder(['alt="Sentier"', 'alt="Panorama"'], false);

        $this->putJson('/api/admin/lists/gallery/order', ['ids' => [...$ids, 9999]])->assertUnprocessable();
    }

    public function test_items_are_checked_before_being_saved(): void
    {
        $this->send('/api/admin/lists/gallery', ['image_path' => null, 'alt' => 'Sans image'])
            ->assertUnprocessable()->assertJsonValidationErrors(['image_path' => 'Ajoutez une image.']);

        $other = GalleryImage::factory()->create();
        $this->send('/api/admin/lists/gallery', ['image_path' => $other->image_path, 'alt' => 'Image d\'un autre'])
            ->assertUnprocessable()->assertJsonValidationErrors(['image_path' => 'Ajoutez une image.']);

        $this->send('/api/admin/lists/team', ['name' => '', 'photo_path' => null, 'facebook_url' => 'facebook'], ['photo_path' => $this->jpeg()])
            ->assertUnprocessable()->assertJsonValidationErrors(['name' => 'obligatoire', 'facebook_url' => 'https://']);

        $this->send('/api/admin/lists/circuits', ['title' => ['fr' => ''], 'icon' => 'fas fa-x"><script>', 'subtitle' => [], 'description' => [], 'points' => [], 'slides' => []])
            ->assertUnprocessable()->assertJsonValidationErrors(['title.fr', 'icon', 'slides']);

        $this->assertSame(0, GalleryImage::query()->where('is_published', false)->count());
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_a_new_circuit_has_its_points_slideshow_and_footer_link(): void
    {
        $translated = fn (string $text): array => ['fr' => $text, 'en' => "{$text} (en)", 'pl' => null, 'it' => null, 'de' => null];

        $item = $this->send('/api/admin/lists/circuits', [
            'title' => $translated('Antsamanavaka'),
            'icon' => 'fas fa-water',
            'subtitle' => $translated('Au bord du lac'),
            'description' => $translated('Une belle balade.'),
            'points' => [['icon' => 'fas fa-clock', 'text' => $translated('Durée : 1 h')]],
            'slides' => [
                ['image_path' => null, 'original_image' => null, 'caption' => $translated('Le lac')],
                ['image_path' => null, 'original_image' => './Follio/Img/Circuits/Crocodile.jpg', 'caption' => $translated('Image volée')],
            ],
        ], ['slides' => [0 => ['image_path' => $this->jpeg()], 1 => ['image_path' => $this->jpeg()]]])->assertCreated()->json('item');

        $circuit = Circuit::query()->findOrFail($item['id']);
        $this->assertSame('antsamanavaka-2', $circuit->slug);
        $this->assertNull($circuit->slides[1]['original_image']);

        $this->postJson('/api/admin/drafts/publish')->assertOk();
        $html = $this->get('/Circuits.html')->getContent();

        $this->assertStringContainsString('<div class="circuit-card reveal" id="antsamanavaka-2-card">', $html);
        $this->assertStringContainsString('<span data-i18n="circuit4_li1">Durée : 1 h</span>', $html);
        $this->assertStringContainsString('<li><a href="#antsamanavaka-2-card" data-cursor data-i18n="circuit4_title">Antsamanavaka</a></li>', $html);
        $this->assertSame(2, substr_count(substr($html, strpos($html, 'id="antsamanavaka-2-card"')), '<div class="dot'));
    }

    public function test_an_original_circuit_keeps_its_original_images_when_edited(): void
    {
        $item = collect($this->getJson('/api/admin/lists/circuits')->json('items'))->firstWhere('title', 'Circuit Antsidihy');
        $values = $item['values'];
        $values['slides'][1]['caption']['fr'] = 'Le pont, au petit matin';
        $values['slides'][2]['original_image'] = './Follio/Img/Hero/Couche.jpg';

        $this->send("/api/admin/lists/circuits/{$item['id']}", $values)->assertOk()->assertJsonPath('item.status', 'modified');

        $slides = Circuit::query()->findOrFail($item['id'])->withDraft()->slides;
        $this->assertSame('./Follio/Img/Circuits/Vue\ Antsidihy.jpg', $slides[0]['original_image']);
        $this->assertSame('Le pont, au petit matin', $slides[1]['caption']['fr']);
        $this->assertNull($slides[2]['original_image']);
    }

    /**
     * Envoie un élément comme l'admin : « data » en JSON, et les images à part.
     *
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $files
     */
    private function send(string $url, array $data, array $files = []): TestResponse
    {
        return $this->post($url, ['data' => json_encode($data), 'files' => $files], ['Accept' => 'application/json']);
    }
}
