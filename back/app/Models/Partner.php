<?php

namespace App\Models;

use App\Models\Concerns\HasDraft;
use App\Models\Concerns\HasPosition;
use App\Support\StoredImage;
use Database\Factories\PartnerFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Un partenaire, affiché par son logo dans le pied de page de toutes les pages, dans l'ordre de `position`.
 * `name` sert de texte alternatif au logo. Sans logo envoyé, le logo d'origine (`original_logo`).
 */
#[Fillable(['name', 'logo_path', 'original_logo', 'position'])]
class Partner extends Model
{
    /** @use HasFactory<PartnerFactory> */
    use HasDraft, HasFactory, HasPosition;

    /** Le dossier des logos envoyés depuis l'admin, sur le disque « public ». */
    public const string DIRECTORY = 'partners';

    public function logoUrl(): string
    {
        return StoredImage::url($this->logo_path, $this->original_logo);
    }

    /**
     * @return list<string>
     */
    public function draftableAttributes(): array
    {
        return ['name', 'logo_path', 'position'];
    }

    /**
     * @return list<string>
     */
    protected function fileColumns(): array
    {
        return ['logo_path'];
    }
}
