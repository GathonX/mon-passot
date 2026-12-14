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

    public static function forPage(string $page): self
    {
        return new self([
            'partners' => $page === 'index' ? collect() : Partner::query()->ordered()->get(),
            'team' => $page === 'nous' ? TeamMember::query()->ordered()->get() : collect(),
            'circuits' => $page === 'circuits' ? Circuit::query()->ordered()->get() : collect(),
            'products' => $page === 'produits' ? Product::query()->ordered()->get() : collect(),
            'gallery' => $page === 'accueil' ? GalleryImage::query()->ordered()->get() : collect(),
        ]);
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
