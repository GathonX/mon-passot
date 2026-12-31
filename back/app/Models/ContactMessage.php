<?php

namespace App\Models;

use App\Support\PageTexts;
use Database\Factories\ContactMessageFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Message envoyé depuis le formulaire de la page Contact.
 * Enregistré pour la messagerie de l'admin (étape 5) et envoyé par e-mail, sauf s'il est suspect : `spam_reason` dit alors
 * pourquoi il est dans le dossier « Indésirables » (voir SpamFilter).
 */
#[Fillable(['name', 'email', 'subject', 'message', 'lang', 'spam_reason'])]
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

    public function isSpam(): bool
    {
        return $this->spam_reason !== null;
    }

    /**
     * Les messages normaux.
     *
     * @param  Builder<static>  $query
     */
    #[Scope]
    protected function inbox(Builder $query): void
    {
        $query->whereNull('spam_reason');
    }

    /**
     * Le dossier « Indésirables ».
     *
     * @param  Builder<static>  $query
     */
    #[Scope]
    protected function spam(Builder $query): void
    {
        $query->whereNotNull('spam_reason');
    }
}
