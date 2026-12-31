<?php

namespace Tests\Feature;

use App\Mail\ContactMessageReceived;
use App\Models\AdminNotification;
use App\Models\ContactMessage;
use App\Support\SpamFilter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ContactMessageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['mail.to.address' => 'equipe@montpassot.test', 'mail.to.name' => 'Mont Passot']);
        Mail::fake();
    }

    /**
     * @return array<string, string>
     */
    private function validMessage(): array
    {
        return [
            'form_type' => 'contact',
            'lang' => 'it',
            'name' => 'Giulia Rossi',
            'email' => 'giulia@example.com',
            'subject' => 'Visite en famille',
            'message' => "Bonjour, nous voudrions visiter le Mont Passot.\nMerci !",
            'website' => '',
        ];
    }

    public function test_a_valid_message_is_saved_and_emailed_to_the_team(): void
    {
        $response = $this->postJson('/api/contact', $this->validMessage());

        $response->assertCreated()->assertExactJson([
            'success' => true,
            'code' => 'sent',
            'message' => 'Message envoyé avec succès.',
        ]);

        $this->assertDatabaseHas('contact_messages', [
            'name' => 'Giulia Rossi',
            'email' => 'giulia@example.com',
            'subject' => 'Visite en famille',
            'lang' => 'it',
            'read_at' => null,
        ]);

        Mail::assertSent(ContactMessageReceived::class, function (ContactMessageReceived $mail): bool {
            return $mail->hasTo('equipe@montpassot.test')
                && $mail->hasReplyTo('giulia@example.com')
                && $mail->hasSubject('Contact site web — Visite en famille (Giulia Rossi)');
        });
    }

    public function test_the_email_shows_the_visitor_message_and_language(): void
    {
        $contactMessage = ContactMessage::factory()->create([
            'name' => "Jean d'Arc",
            'message' => "Ligne 1\nLigne 2",
            'lang' => 'de',
        ]);

        $mail = new ContactMessageReceived($contactMessage);

        $mail->assertSeeInHtml('Jean d&#039;Arc', false);
        $mail->assertSeeInHtml('Ligne 1<br />', false);
        $mail->assertSeeInHtml('Allemand');
        $mail->assertSeeInText("Jean d'Arc");
    }

    public function test_invalid_fields_return_the_error_codes_used_by_the_contact_page(): void
    {
        $response = $this->postJson('/api/contact', [
            ...$this->validMessage(),
            'name' => 'J',
            'email' => 'pas-un-email',
            'subject' => '',
            'message' => 'court',
        ]);

        $response->assertUnprocessable()->assertJson([
            'success' => false,
            'code' => 'validation',
            'errors' => [
                'name' => 'too_short',
                'email' => 'email',
                'subject' => 'required',
                'message' => 'too_short',
            ],
        ]);

        $this->assertDatabaseCount('contact_messages', 0);
        Mail::assertNothingSent();
    }

    public function test_a_too_long_message_is_refused(): void
    {
        $response = $this->postJson('/api/contact', [...$this->validMessage(), 'message' => str_repeat('a', 5001)]);

        $response->assertUnprocessable()->assertJsonPath('errors.message', 'too_long');
    }

    public function test_an_unknown_language_is_not_saved(): void
    {
        $this->postJson('/api/contact', [...$this->validMessage(), 'lang' => 'xx'])->assertCreated();

        $this->assertDatabaseHas('contact_messages', ['email' => 'giulia@example.com', 'lang' => null, 'spam_reason' => null]);
    }

    /**
     * @param  array<string, string|null>  $changes
     */
    #[DataProvider('suspectMessages')]
    public function test_a_suspect_message_is_kept_in_the_spam_folder_without_email_or_notification(array $changes, string $reason): void
    {
        $this->postJson('/api/contact', [...$this->validMessage(), ...$changes])
            ->assertCreated()
            ->assertExactJson(['success' => true, 'code' => 'sent', 'message' => 'Message envoyé avec succès.']);

        $this->assertSame($reason, ContactMessage::query()->sole()->spam_reason);
        $this->assertSame(0, AdminNotification::query()->count());
        Mail::assertNothingSent();
    }

    /**
     * @return array<string, array{array<string, string|null>, string}>
     */
    public static function suspectMessages(): array
    {
        return [
            'champ invisible rempli' => [['website' => 'http://spam.example'], 'hidden_field'],
            'langue absente : pas envoyé par la page' => [['lang' => null], 'no_page'],
            'trois liens' => [['message' => 'Voyez https://a.example, http://b.example et www.c.example !'], 'links'],
            'lien en HTML' => [['message' => 'Cliquez <a href="//a.example">ici</a> maintenant.'], 'links'],
            'lien de forum' => [['message' => 'Cliquez [url=//a.example]ici[/url] maintenant.'], 'links'],
            'lien dans le nom' => [['name' => 'Gagnez www.a.example'], 'links'],
        ];
    }

    /**
     * @param  array<string, string>  $changes
     */
    #[DataProvider('normalMessages')]
    public function test_an_unusual_but_normal_message_is_emailed(array $changes): void
    {
        $this->postJson('/api/contact', [...$this->validMessage(), ...$changes])->assertCreated();

        $this->assertNull(ContactMessage::query()->sole()->spam_reason);
        Mail::assertSentCount(1);
    }

    /**
     * @return array<string, array{array<string, string>}>
     */
    public static function normalMessages(): array
    {
        return [
            'deux liens' => [['message' => 'Notre agence : https://a.example et notre page www.b.example, merci.']],
            'page traduite par le navigateur' => [['lang' => 'zh-Hant']],
            'texte avec des signes' => [['message' => 'Nous sommes < 10 personnes [linkedin possible], prix a > b ?']],
        ];
    }

    public function test_an_address_or_a_text_put_in_the_spam_folder_by_the_admin_goes_there_again(): void
    {
        ContactMessage::factory()->spam(SpamFilter::MANUAL)->create(['email' => 'pub@example.com', 'message' => 'Achetez nos services dès maintenant.']);

        $this->postJson('/api/contact', [...$this->validMessage(), 'email' => 'pub@example.com'])->assertCreated();
        $this->postJson('/api/contact', [...$this->validMessage(), 'email' => 'autre@example.com', 'message' => 'Achetez nos services dès maintenant.'])->assertCreated();
        $this->postJson('/api/contact', $this->validMessage())->assertCreated();

        $this->assertSame(['known', 'known', null], ContactMessage::query()->orderBy('id')->skip(1)->take(3)->pluck('spam_reason')->all());
        Mail::assertSentCount(1);
    }

    public function test_an_address_put_back_with_the_others_is_trusted_again(): void
    {
        ContactMessage::factory()->spam(SpamFilter::MANUAL)->create(['email' => 'giulia@example.com']);
        ContactMessage::factory()->create(['email' => 'giulia@example.com']);

        $this->postJson('/api/contact', $this->validMessage())->assertCreated();

        $this->assertNull(ContactMessage::query()->latest('id')->first()->spam_reason);
        Mail::assertSentCount(1);
    }

    public function test_more_than_five_messages_per_minute_are_refused(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/contact', $this->validMessage())->assertCreated();
        }

        $this->postJson('/api/contact', $this->validMessage())
            ->assertTooManyRequests()
            ->assertJson(['success' => false, 'code' => 'rate_limited']);

        $this->assertDatabaseCount('contact_messages', 5);
    }
}
