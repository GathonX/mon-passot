<?php

namespace App\Models;

use Database\Factories\PartnerFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

/**
 * Un partenaire, affiché par son logo dans le pied de page de toutes les pages, dans l'ordre de `position`.
 * `name` sert de texte alternatif au logo. Sans logo envoyé, le logo d'origine (`original_logo`).
 */
#[Fillable(['name', 'logo_path', 'original_logo', 'position'])]
class Partner extends Model
{
    /** @use HasFactory<PartnerFactory> */
    use HasFactory;

    /** Le dossier des logos envoyés depuis l'admin, sur le disque « public ». */
    public const string DIRECTORY = 'partners';

    public function logoUrl(): string
    {
        return $this->logo_path ? Storage::disk('public')->url($this->logo_path) : (string) $this->original_logo;
    }
}
