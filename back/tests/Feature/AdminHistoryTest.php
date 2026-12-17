<?php

namespace Tests\Feature;

use App\Models\ContactMessage;
use App\Models\ContentVersion;
use App\Models\GalleryImage;
use App\Models\PageText;
use App\Support\Admin\ContentHistory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\ActsAsAdmin;
use Tests\TestCase;

/**
 * « Historique et sauvegarde » : revenir en arrière après une publication ou une annulation, points de restauration,
 * et la sauvegarde à télécharger.
 */
class AdminHistoryTest extends TestCase
{
    use ActsAsAdmin, RefreshDatabase;

    private const array LABEL = ['fr' => 'Écrivez-nous', 'en' => 'Write to us', 'pl' => '', 'it' => '', 'de' => ''];

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
    }

    public function test_the_history_and_the_backup_require_a_session(): void
    {
        $this->getJson('/api/admin/history')->assertUnauthorized();
        $this->postJson('/api/admin/history/points', ['section' => 'all', 'label' => 'x'])->assertUnauthorized();
        $this->postJson('/api/admin/history/1/restore')->assertUnauthorized();
        $this->getJson('/api/admin/backup/info')->assertUnauthorized();
        $this->postJson('/api/admin/backup/link')->assertUnauthorized();
        $this->get('/api/admin/backup/download?photos=1')->assertForbidden();
    }

    public function test_a_publication_can_be_undone_and_the_undo_too(): void
    {
        $admin = $this->signIn();
        $original = PageText::query()->where(['page' => 'contact', 'key' => 'contact_label'])->value('value');

        $this->putJson('/api/admin/sections/contact/texts', ['texts' => ['contact_label' => self::LABEL]])->assertOk();
        $this->postJson('/api/admin/drafts/publish')->assertOk();
        $this->get('/Contact.html')->assertSee('data-i18n="contact_label">Écrivez-nous', false);

        $publication = $this->getJson('/api/admin/history')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.kind', 'publish')
            ->assertJsonPath('data.0.section', 'contact')
            ->assertJsonPath('data.0.section_label', 'Contact')
            ->assertJsonPath('data.0.undo_label', 'Revenir à avant cette publication')
            ->assertJsonPath('data.0.author', $admin->name)
            ->assertJsonPath('data.0.summary.0', 'Modifié — Haut de page : « Écrivez-nous »')
            ->json('data.0.id');

        // Un point de restauration ne change rien : il ne compte pas parmi les changements faits ensuite.
        $this->postJson('/api/admin/history/points', ['section' => 'contact', 'label' => 'Après la publication'])->assertCreated();
        $this->getJson('/api/admin/history')->assertJsonPath('data.1.id', $publication)->assertJsonPath('data.1.later_count', 0);

        $this->postJson("/api/admin/history/{$publication}/restore")
            ->assertOk()
            ->assertJsonPath('message', 'C\'est fait : « Contact » est revenu à cet état.')
            ->assertJsonPath('data.kind', 'restore');

        // Le site redevient comme avant ; la modification publiée revient en attente.
        $this->get('/Contact.html')->assertSee('data-i18n="contact_label">'.$original, false)->assertDontSee('data-i18n="contact_label">Écrivez-nous', false);
        $this->getJson('/api/admin/drafts')->assertJsonPath('total', 1);

        $undo = $this->getJson('/api/admin/history')->assertJsonPath('data.0.kind', 'restore')->assertJsonPath('data.2.later_count', 1)->json('data.0.id');
        $this->postJson("/api/admin/history/{$undo}/restore")->assertOk();

        $this->get('/Contact.html')->assertSee('data-i18n="contact_label">Écrivez-nous', false);
        $this->getJson('/api/admin/drafts')->assertJsonPath('total', 0);
    }

    public function test_cancelled_changes_can_be_recovered(): void
    {
        $this->signIn();

        $this->putJson('/api/admin/sections/contact/texts', ['texts' => ['contact_label' => self::LABEL]])->assertOk();
        $this->postJson('/api/admin/drafts/discard', ['section' => 'contact'])->assertOk();
        $this->getJson('/api/admin/drafts')->assertJsonPath('total', 0);

        $discard = $this->getJson('/api/admin/history')
            ->assertJsonPath('data.0.kind', 'discard')
            ->assertJsonPath('data.0.undo_label', 'Récupérer ces modifications')
            ->json('data.0.id');
        $this->postJson("/api/admin/history/{$discard}/restore")->assertOk();

        $this->getJson('/api/admin/drafts')->assertJsonPath('total', 1);
        $this->assertSame('Écrivez-nous', PageText::query()->where(['page' => 'contact', 'key' => 'contact_label'])->firstOrFail()->draft['value']);
        $this->get('/Contact.html')->assertDontSee('data-i18n="contact_label">Écrivez-nous', false);
    }

    public function test_a_deleted_list_item_comes_back_with_its_image(): void
    {
        $this->signIn();

        $item = $this->send('/api/admin/lists/gallery', ['image_path' => null, 'alt' => 'Baobab'], ['image_path' => $this->jpeg()])->assertCreated()->json('item');
        $this->postJson('/api/admin/drafts/publish')->assertOk();
        $this->deleteJson("/api/admin/lists/gallery/{$item['id']}")->assertOk();
        $this->postJson('/api/admin/drafts/publish')->assertOk();

        $this->assertNull(GalleryImage::query()->find($item['id']));
        Storage::disk('public')->assertExists($item['values']['image_path']);

        $publication = $this->getJson('/api/admin/history?section=accueil')->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.summary.0', 'Supprimé — Galerie photos : Baobab')
            ->json('data.0.id');
        $this->postJson("/api/admin/history/{$publication}/restore")->assertOk()->assertJsonPath('missing_files', 0);

        $restored = GalleryImage::query()->findOrFail($item['id']);
        $this->assertSame($item['values']['image_path'], $restored->image_path);
        $this->get('/Accueil.html')->assertSee(Storage::disk('public')->url($item['values']['image_path']), false);
    }

    public function test_restore_points_are_created_for_one_screen_or_all_and_kept(): void
    {
        $this->signIn();

        $this->postJson('/api/admin/history/points', ['section' => 'all', 'label' => ''])
            ->assertUnprocessable()
            ->assertJsonPath('errors.label.0', 'Donnez un nom à ce point (par exemple « Avant les changements de janvier »).');
        $this->postJson('/api/admin/history/points', ['section' => 'inconnue', 'label' => 'x'])->assertUnprocessable();

        $this->postJson('/api/admin/history/points', ['section' => 'all', 'label' => 'Avant janvier'])
            ->assertCreated()->assertJsonCount(8, 'data')->assertJsonPath('data.0.pinned', true)->assertJsonPath('data.0.label', 'Avant janvier');
        $this->postJson('/api/admin/history/points', ['section' => 'nous', 'label' => 'Équipe de 2026'])
            ->assertCreated()->assertJsonCount(1, 'data')->assertJsonPath('data.0.kind', 'manual');

        // Les plus vieilles actions d'un écran sont effacées, jamais les points protégés.
        for ($i = 0; $i < ContentHistory::KEEP + 3; $i++) {
            ContentHistory::capture('nous', 'publish');
        }
        ContentHistory::prune('nous');

        $this->assertSame(ContentHistory::KEEP, ContentVersion::query()->where(['section' => 'nous', 'pinned' => false])->count());
        $this->assertSame(2, ContentVersion::query()->where(['section' => 'nous', 'pinned' => true])->count());
    }

    public function test_a_version_can_be_protected_and_deleted(): void
    {
        $this->signIn();
        $id = $this->postJson('/api/admin/history/points', ['section' => 'contact', 'label' => 'Avant'])->json('data.0.id');

        $this->patchJson("/api/admin/history/{$id}", ['pinned' => false])->assertOk()->assertJsonPath('data.pinned', false);
        $this->patchJson("/api/admin/history/{$id}", ['pinned' => true])->assertOk()->assertJsonPath('data.pinned', true);
        $this->deleteJson("/api/admin/history/{$id}")->assertOk();

        $this->assertSame(0, ContentVersion::query()->count());
        $this->postJson("/api/admin/history/{$id}/restore")->assertNotFound();
    }

    public function test_the_history_is_listed_page_by_page(): void
    {
        $this->signIn();

        for ($i = 0; $i < 25; $i++) {
            ContentHistory::capture('contact', 'publish');
        }

        $first = $this->getJson('/api/admin/history')->assertJsonCount(20, 'data')->assertJsonPath('has_more', true);
        $this->getJson('/api/admin/history?before='.$first->json('data.19.id'))->assertJsonCount(5, 'data')->assertJsonPath('has_more', false);
        $this->getJson('/api/admin/history?section=nous')->assertJsonCount(0, 'data');
        $this->getJson('/api/admin/history?section=inconnue')->assertUnprocessable();
    }

    public function test_the_backup_is_a_zip_with_the_content_and_the_uploaded_images(): void
    {
        $this->signIn();
        ContactMessage::factory()->create(['message' => 'Message privé d\'un visiteur']);
        $item = $this->send('/api/admin/lists/gallery', ['image_path' => null, 'alt' => 'Baobab'], ['image_path' => $this->jpeg()])->json('item');

        $info = $this->getJson('/api/admin/backup/info')->assertOk()->assertJsonPath('photos_count', 1);
        $this->assertGreaterThan($info->json('text_bytes'), $info->json('full_bytes'));

        $full = $this->download(true);
        $this->assertSame($info->json('full_bytes'), strlen($full));
        $this->assertStringStartsWith("PK\x03\x04", $full);
        $this->assertStringContainsString('LISEZMOI.txt', $full);
        $this->assertStringContainsString('contenu.json', $full);
        $this->assertStringContainsString('images/'.$item['values']['image_path'], $full);
        $this->assertStringContainsString('"alt": "Baobab"', $full);
        $this->assertStringContainsString('"Qui sommes-nous": {', $full);
        $this->assertStringNotContainsString('Message privé', $full);

        $texts = $this->download(false);
        $this->assertSame($info->json('text_bytes'), strlen($texts));
        $this->assertStringNotContainsString('images/', $texts);
    }

    public function test_the_backup_link_expires_and_cannot_be_changed(): void
    {
        $this->signIn();
        $path = $this->postJson('/api/admin/backup/link', ['photos' => false])->assertOk()->json('path');

        $this->get(str_replace('photos=0', 'photos=1', $path))->assertForbidden();
        $this->travel(16)->minutes();
        $this->get($path)->assertForbidden();
    }

    private function download(bool $photos): string
    {
        $path = $this->postJson('/api/admin/backup/link', ['photos' => $photos])->assertOk()->json('path');
        $response = $this->get($path)->assertOk()->assertHeader('Content-Type', 'application/zip');

        return $response->streamedContent();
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
