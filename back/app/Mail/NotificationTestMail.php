<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * E-mail d'essai envoyé depuis l'écran « Notifications » de l'admin, pour vérifier qu'une adresse reçoit bien les
 * e-mails du site.
 */
class NotificationTestMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public string $adminName) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Mont Passot — e-mail d\'essai des notifications');
    }

    public function content(): Content
    {
        return new Content(view: 'emails.notification-test', text: 'emails.notification-test-text');
    }
}
