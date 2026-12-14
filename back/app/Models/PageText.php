<?php

namespace App\Models;

use App\Models\Concerns\HasDraft;
use Database\Factories\PageTextFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Un texte d'une page du site (un titre, un paragraphe, un bouton...) dans les 5 langues :
 * une ligne par texte, repérée par sa page et sa clé (celle de l'attribut data-i18n du HTML).
 * Les textes et leurs valeurs d'origine sont décrits dans config/page_texts/.
 */
#[Fillable(['page', 'key', 'value', 'value_en', 'value_pl', 'value_it', 'value_de'])]
class PageText extends Model
{
    /** @use HasFactory<PageTextFactory> */
    use HasDraft, HasFactory;

    /** La colonne qui contient le texte dans une langue (le français est dans « value »). */
    public static function column(string $lang): string
    {
        return $lang === 'fr' ? 'value' : 'value_'.$lang;
    }

    /**
     * @return list<string>
     */
    public function draftableAttributes(): array
    {
        return ['value', 'value_en', 'value_pl', 'value_it', 'value_de'];
    }

    /** Un contenu d'une seule ligne : pas d'ajout ni de suppression, seulement des modifications. */
    public function isListItem(): bool
    {
        return false;
    }
}
