<?php

namespace Tests\Feature;

use App\Mail\ContactMessageReceived;
use App\Models\ContactMessage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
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

        $this->assertDatabaseHas('contact_messages', ['email' => 'giulia@example.com', 'lang' => null]);
    }

    public function test_a_robot_filling_the_hidden_field_gets_a_success_but_nothing_is_saved_or_sent(): void
    {
        $response = $this->postJson('/api/contact', [...$this->validMessage(), 'website' => 'http://spam.example']);

        $response->assertCreated()->assertJsonPath('code', 'sent');
        $this->assertDatabaseCount('contact_messages', 0);
        Mail::assertNothingSent();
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
