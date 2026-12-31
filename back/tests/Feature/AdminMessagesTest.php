<?php

namespace Tests\Feature;

use App\Models\AdminNotification;
use App\Models\ContactMessage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\ActsAsAdmin;
use Tests\TestCase;

/**
 * La messagerie de l'admin : les messages du formulaire de contact.
 */
class AdminMessagesTest extends TestCase
{
    use ActsAsAdmin, RefreshDatabase;

    public function test_the_inbox_requires_a_session(): void
    {
        $message = ContactMessage::factory()->create();

        $this->getJson('/api/admin/messages')->assertUnauthorized();
        $this->getJson("/api/admin/messages/{$message->id}")->assertUnauthorized();
        $this->deleteJson("/api/admin/messages/{$message->id}")->assertUnauthorized();
        $this->deleteJson('/api/admin/messages/indesirables')->assertUnauthorized();
        $this->assertNull($message->fresh()->read_at);
    }

    public function test_the_inbox_lists_the_newest_messages_first_with_the_unread_count(): void
    {
        $this->signIn();
        ContactMessage::factory()->read()->create(['subject' => 'Ancien', 'created_at' => now()->subDays(2)]);
        ContactMessage::factory()->create(['subject' => 'Récent', 'message' => str_repeat('Bonjour, je voudrais réserver une visite. ', 10)]);

        $this->getJson('/api/admin/messages')
            ->assertOk()
            ->assertJsonPath('total', 2)
            ->assertJsonPath('unread', 1)
            ->assertJsonPath('messages.0.subject', 'Récent')
            ->assertJsonPath('messages.0.read', false)
            ->assertJsonPath('messages.1.subject', 'Ancien')
            ->assertJsonPath('messages.1.read', true)
            ->assertJsonMissingPath('messages.0.body');

        $this->assertLessThanOrEqual(143, mb_strlen($this->getJson('/api/admin/messages')->json('messages.0.excerpt')));
        $this->getJson('/api/admin/messages/non-lus')->assertOk()->assertExactJson(['unread' => 1, 'notifications' => 0]);
    }

    public function test_the_inbox_can_show_only_unread_messages_or_search(): void
    {
        $this->signIn();
        ContactMessage::factory()->read()->create(['name' => 'Hery Rabe', 'subject' => 'Groupe scolaire']);
        ContactMessage::factory()->create(['name' => 'Anna Kowalska', 'subject' => 'Wizyta']);

        $this->getJson('/api/admin/messages?filtre=non-lus')->assertOk()->assertJsonPath('total', 1)->assertJsonPath('messages.0.name', 'Anna Kowalska');
        $this->getJson('/api/admin/messages?recherche=scolaire')->assertOk()->assertJsonPath('total', 1)->assertJsonPath('messages.0.name', 'Hery Rabe');
        $this->getJson('/api/admin/messages?filtre=autre')->assertUnprocessable();
    }

    public function test_opening_a_message_marks_it_read_and_it_can_be_marked_unread_again(): void
    {
        $this->signIn();
        $message = ContactMessage::factory()->create(['message' => "Bonjour,\nnous sommes 6.", 'lang' => 'pl']);

        $this->getJson("/api/admin/messages/{$message->id}")
            ->assertOk()
            ->assertJsonPath('message.body', "Bonjour,\nnous sommes 6.")
            ->assertJsonPath('message.lang', 'pl')
            ->assertJsonPath('message.read', true)
            ->assertJsonPath('unread', 0);
        $this->assertNotNull($message->fresh()->read_at);

        $this->patchJson("/api/admin/messages/{$message->id}", ['read' => false])
            ->assertOk()
            ->assertJsonPath('notice', 'Message marqué comme non lu.')
            ->assertJsonPath('unread', 1);
        $this->assertNull($message->fresh()->read_at);
    }

    public function test_a_message_can_be_deleted(): void
    {
        $this->signIn();
        $message = ContactMessage::factory()->create();

        $this->deleteJson("/api/admin/messages/{$message->id}")->assertOk()->assertJsonPath('unread', 0);

        $this->assertModelMissing($message);
        $this->getJson("/api/admin/messages/{$message->id}")
            ->assertNotFound()
            ->assertJsonPath('message', 'Ce message n\'existe plus : il a peut-être été supprimé.');
    }

    public function test_the_spam_folder_is_apart_and_never_counts_as_unread(): void
    {
        $this->signIn();
        ContactMessage::factory()->create(['subject' => 'Vraie demande']);
        $spam = ContactMessage::factory()->spam('links')->create(['subject' => 'Publicité']);

        foreach (['', '?filtre=tous', '?filtre=non-lus'] as $query) {
            $this->getJson("/api/admin/messages{$query}")
                ->assertOk()
                ->assertJsonPath('total', 1)
                ->assertJsonPath('messages.0.subject', 'Vraie demande')
                ->assertJsonPath('messages.0.spam', null)
                ->assertJsonPath('unread', 1)
                ->assertJsonPath('spam_unread', 1);
        }
        $this->getJson('/api/admin/messages?filtre=indesirables')
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('messages.0.subject', 'Publicité')
            ->assertJsonPath('messages.0.spam', 'Il contient beaucoup de liens, ou des liens cachés dans du code.');
        $this->getJson('/api/admin/messages/non-lus')->assertExactJson(['unread' => 1, 'notifications' => 0]);

        $this->getJson("/api/admin/messages/{$spam->id}")->assertOk()->assertJsonPath('unread', 1)->assertJsonPath('spam_unread', 0);
    }

    public function test_a_message_can_be_put_in_the_spam_folder_and_back(): void
    {
        $this->signIn();
        $message = ContactMessage::factory()->create();
        AdminNotification::notifyNewMessage($message);

        $this->patchJson("/api/admin/messages/{$message->id}", ['spam' => true])
            ->assertOk()
            ->assertJsonPath('notice', 'Message rangé dans « Indésirables ».')
            ->assertJsonPath('message.spam', 'Vous l\'avez rangé ici.')
            ->assertJsonPath('unread', 0);
        $this->getJson('/api/admin/messages/non-lus')->assertExactJson(['unread' => 0, 'notifications' => 0]);

        $this->patchJson("/api/admin/messages/{$message->id}", ['spam' => false])
            ->assertOk()
            ->assertJsonPath('notice', 'Message remis avec les autres.')
            ->assertJsonPath('message.spam', null)
            ->assertJsonPath('unread', 1);

        $this->patchJson("/api/admin/messages/{$message->id}", [])->assertUnprocessable();
    }

    public function test_emptying_the_spam_folder_keeps_the_other_messages(): void
    {
        $this->signIn();
        $message = ContactMessage::factory()->create();
        ContactMessage::factory()->spam()->count(2)->create();

        $this->deleteJson('/api/admin/messages/indesirables')
            ->assertOk()
            ->assertJsonPath('notice', '2 messages supprimés.')
            ->assertJsonPath('spam_unread', 0);

        $this->assertSame([$message->id], ContactMessage::query()->pluck('id')->all());
    }
}
