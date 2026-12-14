<?php

namespace App\Models;

use App\Models\Concerns\HasDraft;
use Database\Factories\SettingFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Les coordonnées du site (téléphone, e-mail, réseaux sociaux), affichées sur toutes les pages.
 * Elles tiennent dans une seule ligne (id 1).
 */
#[Fillable(['phone', 'email', 'facebook_url', 'instagram_url'])]
class Setting extends Model
{
    /** @use HasFactory<SettingFactory> */
    use HasDraft, HasFactory;

    /** Les coordonnées d'origine du site. */
    public const array ORIGINAL = [
        'phone' => '+261 32 03 316 56',
        'email' => 'montpassot@gmail.com',
        'facebook_url' => 'https://web.facebook.com/profile.php?id=100090406984299',
        'instagram_url' => 'https://www.instagram.com/montpassot12/',
    ];

    /** Les coordonnées du site (créées avec les valeurs d'origine si elles n'existent pas encore). */
    public static function current(): self
    {
        return static::query()->firstOrCreate(['id' => 1], self::ORIGINAL);
    }

    /**
     * @return list<string>
     */
    public function draftableAttributes(): array
    {
        return ['phone', 'email', 'facebook_url', 'instagram_url'];
    }

    /** Un contenu d'une seule ligne : pas d'ajout ni de suppression, seulement des modifications. */
    public function isListItem(): bool
    {
        return false;
    }
}
