<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;

/**
 * Un élément d'une liste du site, affiché dans l'ordre de sa colonne `position`.
 */
trait HasPosition
{
    public function initializeHasPosition(): void
    {
        $this->mergeCasts(['position' => 'integer']);
    }

    /**
     * Dans l'ordre d'affichage.
     *
     * @param  Builder<static>  $query
     */
    #[Scope]
    protected function ordered(Builder $query): void
    {
        $query->orderBy('position')->orderBy('id');
    }
}
