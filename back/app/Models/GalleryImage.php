<?php

namespace App\Models;

use App\Models\Concerns\HasDraft;
use App\Models\Concerns\HasPosition;
use App\Support\StoredImage;
use Database\Factories\GalleryImageFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Une image de la galerie de l'Accueil, avec son texte alternatif.
 */
#[Fillable(['image_path', 'original_image', 'alt', 'position'])]
class GalleryImage extends Model
{
    /** @use HasFactory<GalleryImageFactory> */
    use HasDraft, HasFactory, HasPosition;

    /** Le dossier des images envoyées depuis l'admin, sur le disque « public ». */
    public const string DIRECTORY = 'gallery';

    public function imageUrl(): string
    {
        return StoredImage::url($this->image_path, $this->original_image);
    }

    /**
     * @return list<string>
     */
    public function draftableAttributes(): array
    {
        return ['image_path', 'alt', 'position'];
    }

    /**
     * @return list<string>
     */
    protected function fileColumns(): array
    {
        return ['image_path'];
    }
}
