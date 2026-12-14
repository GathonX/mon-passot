<?php

namespace App\Models;

use App\Support\PageTexts;
use Database\Factories\ContactMessageFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Message envoyé depuis le formulaire de la page Contact.
 * Enregistré pour la messagerie de l'admin (étape 5) et envoyé par e-mail.
 */
#[Fillable(['name', 'email', 'subject', 'message', 'lang'])]
class ContactMessage extends Model
{
    /** @use HasFactory<ContactMessageFactory> */
    use HasFactory;

    /** Langues du site, telles que le visiteur les choisit dans le menu des langues. */
    public const LANGUAGES = PageTexts::LANGUAGES;

    protected function casts(): array
    {
        return [
            'read_at' => 'datetime',
        ];
    }
}
