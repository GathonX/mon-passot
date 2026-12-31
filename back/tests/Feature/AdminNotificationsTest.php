<?php

namespace Tests\Feature;

use App\Mail\ContactMessageReceived;
use App\Mail\NotificationTestMail;
use App\Models\AdminNotification;
use App\Models\ContactMessage;
use App\Models\NotificationRecipient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use RuntimeException;
use Tests\Concerns\ActsAsAdmin;
use Tests\TestCase;

/**
 * La cloche de l'admin (nouveau message, e-mail qui n'a pas pu partir) et les adresses qui reçoivent les e-mails.
 */
class AdminNotificationsTest extends TestCase
{
    use ActsAsAdmin, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['mail.to.address' => 'officiel@montpassot.test']);
        Mail::fake();
    }

    public function test_the_notifications_need_a_session(): void
    {
        $this->getJson('/api/admin/notifications')->assertUnauthorized();
        $this->getJson('/api/admin/notifications/recipients')->assertUnauthorized();
        $this->putJson('/api/admin/notifications/recipients', ['emails' => ['a@exemple.mg']])->assertUnauthorized();
        $this->postJson('/api/admin/notifications/recipients/test')->assertUnauthorized();
    }

    public function test_a_new_message_rings_the_bell_and_is_emailed_to_each_chosen_address(): void
    {
        NotificationRecipient::query()->create(['email' => 'equipe@montpassot.test']);
        NotificationRecipient::query()->create(['email' => 'guide@montpassot.test']);

        $this->sendMessage()->assertCreated();

        $message = ContactMessage::query()->sole();
        $notification = AdminNotification::query()->sole();
        $this->assertSame('new_message', $notification->type);
        $this->assertSame('Nouveau message de Giulia Rossi', $notification->title);
        $this->assertSame('Visite en famille', $notification->body);
        $this->assertSame("/messages/{$message->id}", $notification->link);
        Mail::assertSent(ContactMessageReceived::class, 2);
        Mail::assertSent(ContactMessageReceived::class, fn (ContactMessageReceived $mail): bool => $mail->hasTo('guide@montpassot.test'));
        Mail::assertNotSent(ContactMessageReceived::class, fn (ContactMessageReceived $mail): bool => $mail->hasTo('officiel@montpassot.test'));

        $this->signIn();
        $this->getJson('/api/admin/messages/non-lus')->assertExactJson(['unread' => 1, 'notifications' => 1]);
    }

    public function test_without_chosen_addresses_the_official_address_gets_the_email(): void
    {
        $this->sendMessage()->assertCreated();

        Mail::assertSent(ContactMessageReceived::class, fn (ContactMessageReceived $mail): bool => $mail->hasTo('officiel@montpassot.test'));
    }

    public function test_an_address_that_refuses_the_email_is_reported_and_the_others_still_receive_it(): void
    {
        NotificationRecipient::query()->create(['email' => 'refuse@montpassot.test']);
        NotificationRecipient::query()->create(['email' => 'equipe@montpassot.test']);
        $received = [];
        Mail::shouldReceive('to')->andReturnUsing(function (string $address) use (&$received): object {
            if ($address === 'refuse@montpassot.test') {
                throw new RuntimeException('Adresse refusée');
            }
            $received[] = $address;

            return new class
            {
                public function send(): void {}
            };
        });

        $this->sendMessage()->assertCreated();

        $this->assertSame(['equipe@montpassot.test'], $received);
        $failed = AdminNotification::query()->where('type', 'mail_failed')->sole();
        $this->assertStringContainsString('refuse@montpassot.test', $failed->body);
        $this->assertSame(2, AdminNotification::query()->count());
    }

    public function test_opening_the_message_marks_its_notifications_as_read(): void
    {
        $this->sendMessage();
        $message = ContactMessage::query()->sole();
        $this->signIn();

        $this->getJson("/api/admin/messages/{$message->id}")->assertOk();

        $this->assertNotNull(AdminNotification::query()->sole()->read_at);
    }

    public function test_notifications_are_listed_read_and_deleted(): void
    {
        $this->sendMessage();
        $this->sendMessage(['name' => 'Anna Kowalska', 'email' => 'anna@example.com']);
        [$older, $newer] = AdminNotification::query()->orderBy('id')->get()->all();
        $this->signIn();

        $this->getJson('/api/admin/notifications')->assertOk()
            ->assertJsonPath('unread', 2)
            ->assertJsonPath('items.0.title', 'Nouveau message de Anna Kowalska')
            ->assertJsonPath('items.0.read', false);

        $this->postJson("/api/admin/notifications/{$older->id}/read")->assertOk()->assertJsonPath('unread', 1);
        $this->postJson('/api/admin/notifications/read-all')->assertOk()->assertJsonPath('unread', 0);
        $this->assertSame(2, ContactMessage::query()->whereNull('read_at')->count(), 'Les messages restent non lus dans « Messages ».');

        $this->deleteJson("/api/admin/notifications/{$newer->id}")->assertOk()->assertJsonPath('total', 1);
        $this->deleteJson('/api/admin/notifications')->assertOk()->assertJsonPath('total', 0);
        $this->assertSame(2, ContactMessage::query()->count(), 'Les messages restent dans « Messages ».');
    }

    public function test_deleting_a_message_deletes_its_notifications(): void
    {
        $this->sendMessage();
        $this->signIn();

        $this->deleteJson('/api/admin/messages/'.ContactMessage::query()->sole()->id)->assertOk();

        $this->assertSame(0, AdminNotification::query()->count());
    }

    public function test_only_the_latest_notifications_are_kept(): void
    {
        $message = ContactMessage::factory()->create();
        foreach (range(1, AdminNotification::KEEP + 3) as $ignored) {
            AdminNotification::notifyNewMessage($message);
        }

        $this->assertSame(AdminNotification::KEEP, AdminNotification::query()->count());
    }

    public function test_the_addresses_are_chosen_checked_and_can_go_back_to_the_official_address(): void
    {
        $this->signIn();

        $this->getJson('/api/admin/notifications/recipients')->assertOk()
            ->assertExactJson(['emails' => [], 'default_address' => 'officiel@montpassot.test', 'max' => 5]);

        $this->putJson('/api/admin/notifications/recipients', ['emails' => [' Equipe@MontPassot.test ', '', 'guide@montpassot.test']])
            ->assertOk()
            ->assertJsonPath('emails', ['equipe@montpassot.test', 'guide@montpassot.test']);

        $this->putJson('/api/admin/notifications/recipients', ['emails' => ['pas-une-adresse']])->assertJsonValidationErrors(['emails.0' => 'Cette adresse e-mail n\'est pas valide.']);
        $this->putJson('/api/admin/notifications/recipients', ['emails' => ['a@b.mg', 'A@b.mg']])->assertJsonValidationErrors('emails.1');
        $this->putJson('/api/admin/notifications/recipients', ['emails' => array_map(fn (int $n): string => "a{$n}@b.mg", range(1, 6))])->assertJsonValidationErrors(['emails' => '5 adresses au maximum.']);
        $this->assertSame(2, NotificationRecipient::query()->count(), 'Une liste refusée ne change rien.');

        $this->putJson('/api/admin/notifications/recipients', ['emails' => []])->assertOk()->assertJsonPath('emails', []);
        $this->assertSame(['officiel@montpassot.test'], NotificationRecipient::addresses());
    }

    public function test_a_test_email_goes_to_every_address(): void
    {
        $this->signIn();
        NotificationRecipient::query()->create(['email' => 'equipe@montpassot.test']);
        NotificationRecipient::query()->create(['email' => 'guide@montpassot.test']);

        $this->postJson('/api/admin/notifications/recipients/test')->assertOk()->assertJsonPath('message', fn (string $message): bool => str_contains($message, '2 adresses'));

        Mail::assertSent(NotificationTestMail::class, 2);
    }

    public function test_the_technical_sending_address_is_never_shown_in_the_admin(): void
    {
        config(['mail.from.address' => 'technique@montpassot.test', 'mail.mailers.smtp.username' => 'technique@montpassot.test']);
        Mail::shouldReceive('to')->andThrow(new RuntimeException('Refusé pour technique@montpassot.test'));
        $this->signIn();
        $this->sendMessage()->assertCreated()->assertDontSee('technique@');

        $this->postJson('/api/admin/notifications/recipients/test')->assertStatus(422)->assertDontSee('technique@');
        foreach (['notifications', 'notifications/recipients', 'messages', 'help', 'search?q=technique'] as $screen) {
            $this->getJson("/api/admin/{$screen}")->assertOk()->assertDontSee('technique@');
        }
    }

    public function test_without_any_address_no_test_email_can_be_sent(): void
    {
        config(['mail.to.address' => null]);
        $this->signIn();

        $this->postJson('/api/admin/notifications/recipients/test')->assertStatus(422)->assertJsonPath('message', 'Aucune adresse ne reçoit les notifications.');
        Mail::assertNothingSent();
    }

    /**
     * @param  array<string, string>  $overrides
     */
    private function sendMessage(array $overrides = []): TestResponse
    {
        return $this->postJson('/api/contact', [
            'form_type' => 'contact',
            'lang' => 'it',
            'name' => 'Giulia Rossi',
            'email' => 'giulia@example.com',
            'subject' => 'Visite en famille',
            'message' => 'Bonjour, nous voudrions visiter le Mont Passot.',
            'website' => '',
            ...$overrides,
        ]);
    }
}
