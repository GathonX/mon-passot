<?php

namespace App\Models;

use App\Models\Concerns\HasDraft;
use App\Models\Concerns\HasPosition;
use App\Support\StoredImage;
use Database\Factories\TeamMemberFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Un membre de l'équipe (page « Nous »), dans l'ordre de `position`.
 * Sans photo envoyée (`photo_path` vide), la carte garde la photo d'origine (`original_photo`).
 */
#[Fillable(['name', 'role', 'photo_path', 'original_photo', 'facebook_url', 'linkedin_url', 'email', 'reveal_delay', 'position'])]
class TeamMember extends Model
{
    /** @use HasFactory<TeamMemberFactory> */
    use HasDraft, HasFactory, HasPosition;

    /** Le dossier des photos envoyées depuis l'admin, sur le disque « public ». */
    public const string DIRECTORY = 'team-members';

    public function photoUrl(): string
    {
        return StoredImage::url($this->photo_path, $this->original_photo);
    }

    /**
     * Le délai d'apparition de la carte (classe reveal-delay-1 à 3). Les membres d'origine gardent le leur ;
     * les nouveaux suivent la grille de 3 colonnes.
     */
    public function revealDelay(int $index): int
    {
        return $this->reveal_delay ?? $index % 3 + 1;
    }

    /**
     * @return list<string>
     */
    public function draftableAttributes(): array
    {
        return ['name', 'role', 'photo_path', 'facebook_url', 'linkedin_url', 'email', 'position'];
    }

    /**
     * @return list<string>
     */
    protected function fileColumns(): array
    {
        return ['photo_path'];
    }
}
