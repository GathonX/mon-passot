<?php

namespace App\Support;

use App\Models\Circuit;
use App\Models\GalleryImage;
use App\Models\Partner;
use App\Models\Product;
use App\Models\TeamMember;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * Les listes affichées par une page (chacune vide sur les pages qui ne l'affichent pas) :
 * $partners (pied de page), $team (Nous), $circuits (Circuits), $products (Produits), $gallery (Accueil).
 */
final class PageLists
{
    /**
     * @param  array<string, Collection<int, Model>>  $lists
     */
    private function __construct(private readonly array $lists) {}

    /**
     * @param  bool  $preview  aperçu : éléments ajoutés compris, supprimés exclus, brouillons appliqués
     */
    public static function forPage(string $page, bool $preview = false): self
    {
        $list = fn (string $model, bool $shown): Collection => $shown ? self::items($model, $preview) : collect();

        return new self([
            'partners' => $list(Partner::class, $page !== 'index'),
            'team' => $list(TeamMember::class, $page === 'nous'),
            'circuits' => $list(Circuit::class, $page === 'circuits'),
            'products' => $list(Product::class, $page === 'produits'),
            'gallery' => $list(GalleryImage::class, $page === 'accueil'),
        ]);
    }

    /**
     * Les éléments d'une liste, dans l'ordre d'affichage.
     *
     * @param  class-string<Model>  $model
     * @return Collection<int, Model>
     */
    public static function items(string $model, bool $preview = false): Collection
    {
        $items = $model::query()->visible($preview)->ordered()->get();

        return $preview
            ? $items->map->withDraft()->sortBy([['position', 'asc'], ['id', 'asc']])->values()
            : $items;
    }

    /**
     * Les listes, sous leur nom de variable dans la page.
     *
     * @return array<string, Collection<int, Model>>
     */
    public function variables(): array
    {
        return $this->lists;
    }

    /**
     * Les textes traduits des éléments, sous les clés qu'utilise la page (voir Circuit::pageTexts, Product::pageTexts).
     *
     * @return array<string, array<string, string|null>>
     */
    public function texts(): array
    {
        $texts = [];

        foreach (['circuits', 'products'] as $list) {
            foreach ($this->lists[$list]->values() as $index => $item) {
                $texts += $item->pageTexts($index + 1);
            }
        }

        return $texts;
    }
}
