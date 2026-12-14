<?php

namespace App\Models;

use App\Models\Concerns\HasDraft;
use App\Models\Concerns\HasPosition;
use App\Support\StoredImage;
use Database\Factories\ProductFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Un produit de l'artisanat (page « Produits ») : une image, un titre et un texte en 5 langues.
 * Dans la page, les textes du n-ième produit portent les clés art{n}_title et art{n}_text (celles du site d'origine).
 *
 * @property array<string, string|null> $title
 * @property array<string, string|null> $text
 */
#[Fillable(['image_path', 'original_image', 'alt', 'title', 'text', 'position'])]
class Product extends Model
{
    /** @use HasFactory<ProductFactory> */
    use HasDraft, HasFactory, HasPosition;

    /** Le dossier des images envoyées depuis l'admin, sur le disque « public ». */
    public const string DIRECTORY = 'products';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'title' => 'array',
            'text' => 'array',
        ];
    }

    public function imageUrl(): string
    {
        return StoredImage::url($this->image_path, $this->original_image);
    }

    /**
     * Les textes du produit sous les clés de la page, pour le n-ième produit.
     *
     * @return array<string, array<string, string|null>>
     */
    public function pageTexts(int $number): array
    {
        return [
            "art{$number}_title" => $this->title,
            "art{$number}_text" => $this->text,
        ];
    }

    /**
     * @return list<string>
     */
    public function draftableAttributes(): array
    {
        return ['image_path', 'alt', 'title', 'text', 'position'];
    }

    /**
     * @return list<string>
     */
    protected function fileColumns(): array
    {
        return ['image_path'];
    }
}
