<?php

namespace App\Models;

use App\Models\Concerns\HasDraft;
use App\Models\Concerns\HasPosition;
use App\Support\StoredImage;
use Database\Factories\CircuitFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Un circuit de la page « Circuits » : titre, sous-titre et description, une liste de points (icône + texte)
 * et un diaporama (image + légende). Chaque texte est en 5 langues : ['fr' => ..., 'en' => ..., 'pl' => ..., 'it' => ..., 'de' => ...].
 *
 * Dans la page, les textes du n-ième circuit portent les clés circuit{n}_title, circuit{n}_sub, circuit{n}_desc,
 * circuit{n}_li{m} et circuit{n}_cap{m} (celles du site d'origine), voir pageTexts().
 *
 * @property array<string, string|null> $title
 * @property array<string, string|null> $subtitle
 * @property array<string, string|null> $description
 * @property array<int, array{icon: string, text: array<string, string|null>}> $points
 * @property array<int, array{image_path: string|null, original_image: string|null, caption: array<string, string|null>}> $slides
 */
#[Fillable(['slug', 'icon', 'title', 'subtitle', 'description', 'points', 'slides', 'position'])]
class Circuit extends Model
{
    /** @use HasFactory<CircuitFactory> */
    use HasDraft, HasFactory, HasPosition;

    /** Le dossier des images envoyées depuis l'admin, sur le disque « public ». */
    public const string DIRECTORY = 'circuits';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'title' => 'array',
            'subtitle' => 'array',
            'description' => 'array',
            'points' => 'array',
            'slides' => 'array',
        ];
    }

    /** Le nom du circuit dans le commentaire HTML qui précède sa carte : antsamanavaka => Antsamanavaka. */
    public function headline(): string
    {
        return Str::headline($this->slug);
    }

    /**
     * @param  array{image_path?: string|null, original_image?: string|null}  $slide
     */
    public function slideUrl(array $slide): string
    {
        return StoredImage::url($slide['image_path'] ?? null, $slide['original_image'] ?? null);
    }

    /**
     * Les textes du circuit sous les clés de la page, pour le n-ième circuit.
     *
     * @return array<string, array<string, string|null>>
     */
    public function pageTexts(int $number): array
    {
        $texts = [
            "circuit{$number}_title" => $this->title,
            "circuit{$number}_sub" => $this->subtitle,
            "circuit{$number}_desc" => $this->description,
        ];

        foreach (array_values($this->points ?? []) as $index => $point) {
            $texts["circuit{$number}_li".($index + 1)] = $point['text'] ?? [];
        }
        foreach (array_values($this->slides ?? []) as $index => $slide) {
            $texts["circuit{$number}_cap".($index + 1)] = $slide['caption'] ?? [];
        }

        return $texts;
    }

    /**
     * @return list<string>
     */
    public function draftableAttributes(): array
    {
        return ['icon', 'title', 'subtitle', 'description', 'points', 'slides', 'position'];
    }

    /**
     * @return list<string>
     */
    protected function fileColumns(): array
    {
        return ['slides'];
    }
}
