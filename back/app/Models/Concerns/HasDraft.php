<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Storage;

/**
 * Brouillon → aperçu → publication, pour le contenu modifié depuis l'admin.
 *
 * Ce que voit le public, ce sont les colonnes de la ligne. Une modification faite dans l'admin ne les touche pas :
 * elle est rangée dans la colonne JSON `draft` et n'est appliquée qu'à la publication. L'aperçu affiche la même page
 * avec le brouillon appliqué en mémoire (withDraft).
 *
 * Deux sortes de modèles :
 *  - les éléments de liste (équipe, circuits...) : colonnes `is_published` et `pending_delete` en plus. Un élément
 *    ajouté n'est pas public avant la publication ; un élément supprimé reste public jusqu'à la publication ;
 *  - les contenus d'une ligne (textes, images, coordonnées) : seulement `draft` (isListItem() renvoie false).
 *
 * Les images envoyées (disque « public ») suivent : un fichier remplacé n'est supprimé qu'à la publication, et
 * celui d'un brouillon annulé est supprimé aussitôt.
 */
trait HasDraft
{
    public function initializeHasDraft(): void
    {
        $this->mergeCasts(['draft' => 'array']);

        if ($this->isListItem()) {
            $this->mergeCasts(['is_published' => 'boolean', 'pending_delete' => 'boolean']);
        }
    }

    /**
     * Les colonnes que l'admin modifie.
     *
     * @return list<string>
     */
    abstract public function draftableAttributes(): array;

    /** Élément d'une liste (true) ou contenu d'une seule ligne (false). */
    public function isListItem(): bool
    {
        return true;
    }

    /**
     * Les colonnes qui contiennent des images envoyées : un chemin, ou du JSON dont les « image_path » en sont.
     *
     * @return list<string>
     */
    protected function fileColumns(): array
    {
        return [];
    }

    /** Une copie avec le brouillon appliqué : ce que montrera le site après la publication. */
    public function withDraft(): static
    {
        $copy = clone $this;

        foreach ($this->draft ?? [] as $attribute => $value) {
            $copy->setAttribute($attribute, $value);
        }

        return $copy;
    }

    public function hasPendingChanges(): bool
    {
        return $this->draft !== null || ($this->isListItem() && (! $this->is_published || $this->pending_delete));
    }

    /**
     * Ce qui attend la publication : « new » (ajouté), « deleted » (supprimé), « modified », ou null.
     */
    public function pendingStatus(): ?string
    {
        return match (true) {
            $this->isListItem() && ! $this->is_published => 'new',
            $this->isListItem() && $this->pending_delete => 'deleted',
            $this->draft !== null => 'modified',
            default => null,
        };
    }

    /**
     * Enregistre des modifications. Un élément pas encore publié est modifié directement ; sinon elles vont dans le
     * brouillon (seulement ce qui diffère de la version publique : un brouillon revenu à l'identique disparaît).
     *
     * @param  array<string, mixed>  $changes
     */
    public function saveChanges(array $changes): void
    {
        $changes = Arr::only($changes, $this->draftableAttributes());

        if ($this->isListItem() && ! $this->is_published && $this->exists) {
            $before = $this->publishedFiles();
            $this->forceFill($changes)->save();
            $this->deleteFiles(array_diff($before, $this->publishedFiles()));

            return;
        }

        $draftFilesBefore = $this->draftOnlyFiles();
        $draft = $this->draft ?? [];

        foreach ($changes as $attribute => $value) {
            if ($this->isSameValue($this->getAttribute($attribute), $value)) {
                unset($draft[$attribute]);
            } else {
                $draft[$attribute] = $value;
            }
        }

        $this->draft = $draft === [] ? null : $draft;
        $this->save();
        $this->deleteFiles(array_diff($draftFilesBefore, $this->draftOnlyFiles()));
    }

    /** Publie le brouillon : l'élément devient ce que montrait l'aperçu. */
    public function publishDraft(): void
    {
        if ($this->isListItem() && $this->pending_delete) {
            $this->deleteFiles([...$this->publishedFiles(), ...$this->draftOnlyFiles()]);
            $this->delete();

            return;
        }

        $before = $this->publishedFiles();

        foreach ($this->draft ?? [] as $attribute => $value) {
            $this->setAttribute($attribute, $value);
        }
        $this->draft = null;
        if ($this->isListItem()) {
            $this->is_published = true;
        }
        $this->save();

        $this->deleteFiles(array_diff($before, $this->publishedFiles()));
    }

    /** Annule le brouillon : l'élément redevient ce que voit le public (un élément ajouté disparaît). */
    public function discardDraft(): void
    {
        if ($this->isListItem() && ! $this->is_published) {
            $this->deleteFiles($this->publishedFiles());
            $this->delete();

            return;
        }

        $this->deleteFiles($this->draftOnlyFiles());
        $this->draft = null;
        if ($this->isListItem()) {
            $this->pending_delete = false;
        }
        $this->save();
    }

    /** Supprime l'élément : tout de suite s'il n'a jamais été publié, sinon à la publication. */
    public function markForDeletion(): void
    {
        if (! $this->is_published) {
            $this->discardDraft();

            return;
        }

        $this->pending_delete = true;
        $this->save();
    }

    /**
     * Ce qui attend la publication.
     *
     * @param  Builder<static>  $query
     */
    #[Scope]
    protected function pending(Builder $query): void
    {
        $query->where(function (Builder $query): void {
            $query->whereNotNull('draft');

            if ($this->isListItem()) {
                $query->orWhere('is_published', false)->orWhere('pending_delete', true);
            }
        });
    }

    /**
     * Les éléments d'une liste à afficher : ceux que voit le public, ou ceux de l'aperçu.
     *
     * @param  Builder<static>  $query
     */
    #[Scope]
    protected function visible(Builder $query, bool $preview = false): void
    {
        $preview ? $query->where('pending_delete', false) : $query->where('is_published', true);
    }

    /**
     * Les images envoyées de la version publique.
     *
     * @return list<string>
     */
    public function publishedFiles(): array
    {
        return $this->filesOf($this);
    }

    /**
     * Les images envoyées que seul le brouillon utilise.
     *
     * @return list<string>
     */
    public function draftOnlyFiles(): array
    {
        return $this->draft === null ? [] : array_values(array_diff($this->filesOf($this->withDraft()), $this->publishedFiles()));
    }

    /**
     * @return list<string>
     */
    private function filesOf(self $model): array
    {
        $files = [];

        foreach ($this->fileColumns() as $column) {
            $value = $model->getAttribute($column);

            if (is_string($value) && $value !== '') {
                $files[] = $value;
            } elseif (is_array($value)) {
                array_walk_recursive($value, function (mixed $item, int|string $key) use (&$files): void {
                    if ($key === 'image_path' && is_string($item) && $item !== '') {
                        $files[] = $item;
                    }
                });
            }
        }

        return array_values(array_unique($files));
    }

    /**
     * @param  array<int, string>  $files
     */
    private function deleteFiles(array $files): void
    {
        if ($files !== []) {
            Storage::disk('public')->delete(array_values($files));
        }
    }

    /** Deux valeurs identiques pour le public (une chaîne vide vaut « rien »). */
    private function isSameValue(mixed $published, mixed $value): bool
    {
        $normalize = fn (mixed $item): mixed => $item === '' ? null : $item;

        return is_array($published) || is_array($value)
            ? $published == $value
            : $normalize($published) === $normalize($value);
    }
}
