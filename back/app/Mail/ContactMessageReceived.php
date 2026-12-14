<?php

namespace App\Mail;

use App\Models\ContactMessage;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * E-mail reçu par l'équipe du Mont Passot quand un visiteur écrit depuis la page Contact.
 */
class ContactMessageReceived extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public ContactMessage $contactMessage) {}

    public function envelope(): Envelope
    {
        // L'adresse d'envoi reste celle du site (sinon les serveurs mail la rejettent) ;
        // seul le nom affiché est celui du visiteur, et « Répondre » lui écrit directement.
        return new Envelope(
            from: new Address(config('mail.from.address'), $this->contactMessage->name),
            replyTo: [new Address($this->contactMessage->email, $this->contactMessage->name)],
            subject: 'Contact site web — '.$this->contactMessage->subject.' ('.$this->contactMessage->name.')',
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.contact-message',
            text: 'emails.contact-message-text',
            with: [
                'receivedAt' => $this->contactMessage->created_at->timezone('Indian/Antananarivo'),
                'languageName' => self::languageName($this->contactMessage->lang),
            ],
        );
    }

    private static function languageName(?string $lang): ?string
    {
        return [
            'fr' => 'Français',
            'en' => 'Anglais',
            'pl' => 'Polonais',
            'it' => 'Italien',
            'de' => 'Allemand',
        ][$lang] ?? null;
    }
}
