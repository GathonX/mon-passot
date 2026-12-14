<?php

namespace App\Models;

use Database\Factories\PageImageFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

/**
 * Une image d'une page du site, repérée par sa page et sa clé (voir config/page_images/).
 * Sans image envoyée (`path` vide), la page garde son image d'origine.
 */
#[Fillable(['page', 'key', 'path', 'alt'])]
class PageImage extends Model
{
    /** @use HasFactory<PageImageFactory> */
    use HasFactory;

    /** Le dossier des images envoyées depuis l'admin, sur le disque « public ». */
    public const string DIRECTORY = 'page-images';

    /** L'adresse de l'image envoyée, ou null si la page garde son image d'origine. */
    public function url(): ?string
    {
        return $this->path ? Storage::disk('public')->url($this->path) : null;
    }
}
