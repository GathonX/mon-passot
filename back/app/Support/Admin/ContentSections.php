<?php

namespace App\Support\Admin;

use App\Models\PageImage;
use App\Models\PageText;
use App\Models\Setting;
use App\Support\PageImages;
use App\Support\PageTexts;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Les écrans de l'admin qui modifient le site (une page chacun, plus « Tout le site » : menu, pied de page,
 * coordonnées, logo, partenaires), et ce qui y attend la publication.
 */
final class ContentSections
{
    /** @var array<string, array{label: string, icon: string, page: string}> */
    public const array SECTIONS = [
        'commun' => ['label' => 'Tout le site', 'icon' => 'fa-globe', 'page' => 'Accueil'],
        'index' => ['label' => 'Carte (page d\'entrée)', 'icon' => 'fa-map-location-dot', 'page' => 'index'],
        'accueil' => ['label' => 'Accueil', 'icon' => 'fa-house', 'page' => 'Accueil'],
        'nous' => ['label' => 'Qui sommes-nous', 'icon' => 'fa-people-group', 'page' => 'Nous'],
        'circuits' => ['label' => 'Circuits', 'icon' => 'fa-route', 'page' => 'Circuits'],
        'produits' => ['label' => 'Produits', 'icon' => 'fa-basket-shopping', 'page' => 'Produits'],
        'capitaine' => ['label' => 'Histoire (Capitaine Passot)', 'icon' => 'fa-landmark', 'page' => 'Capitaine'],
        'contact' => ['label' => 'Contact', 'icon' => 'fa-envelope', 'page' => 'Contact'],
    ];

    /**
     * @return array{label: string, icon: string, page: string}
     */
    public static function get(string $section): array
    {
        return self::SECTIONS[$section] ?? abort(404, 'Écran inconnu.');
    }

    /**
     * Ce qui attend la publication dans un écran (ou dans tous).
     *
     * @return Collection<int, Model>
     */
    public static function pendingItems(?string $section = null): Collection
    {
        if ($section !== null) {
            self::get($section);
        }

        $sections = $section === null ? array_keys(self::SECTIONS) : [$section];
        $items = collect();

        foreach ([PageText::class, PageImage::class] as $model) {
            $items->push(...$model::query()->whereIn('page', $sections)->pending()->orderBy('id')->get());
        }

        if (in_array('commun', $sections, true)) {
            $items->push(...Setting::query()->pending()->get());
        }

        foreach (ListTypes::all() as $list) {
            if (in_array($list['section'], $sections, true)) {
                $items->push(...$list['model']::query()->pending()->ordered()->get());
            }
        }

        return $items;
    }

    /**
     * Le résumé des modifications en attente, écran par écran.
     *
     * @return list<array{section: string, label: string, page: string, count: int, changes: list<array{label: string, status: string}>}>
     */
    public static function summary(): array
    {
        $summary = [];

        foreach (self::pendingItems()->groupBy(fn (Model $item): string => self::sectionOf($item)) as $section => $items) {
            $summary[] = [
                'section' => $section,
                'label' => self::SECTIONS[$section]['label'],
                'page' => self::SECTIONS[$section]['page'],
                'count' => $items->count(),
                'changes' => $items->map(fn (Model $item): array => ['label' => self::describe($item), 'status' => $item->pendingStatus()])->values()->all(),
            ];
        }

        usort($summary, fn (array $a, array $b): int => array_search($a['section'], array_keys(self::SECTIONS)) <=> array_search($b['section'], array_keys(self::SECTIONS)));

        return $summary;
    }

    /** Publie les modifications d'un écran (ou de tous). L'état d'avant est gardé dans l'historique. */
    public static function publish(?string $section = null): int
    {
        return self::apply($section, 'publish', fn (Model $item) => $item->publishDraft());
    }

    /** Annule les modifications d'un écran (ou de tous). L'état d'avant est gardé dans l'historique. */
    public static function discard(?string $section = null): int
    {
        return self::apply($section, 'discard', fn (Model $item) => $item->discardDraft());
    }

    /**
     * Publie ou annule ce qui attend sur un écran (ou sur tous), après avoir mis de côté l'état de chaque écran touché.
     *
     * @param  callable(Model): void  $action
     */
    private static function apply(?string $section, string $kind, callable $action): int
    {
        $touched = [];

        $count = DB::transaction(function () use ($section, $kind, $action, &$touched): int {
            $items = self::pendingItems($section);
            $touched = $items->map(fn (Model $item): string => self::sectionOf($item))->unique()->values()->all();

            foreach ($touched as $key) {
                ContentHistory::capture($key, $kind);
            }

            return $items->each($action)->count();
        });

        foreach ($touched as $key) {
            ContentHistory::prune($key);
        }

        return $count;
    }

    /** L'écran d'un contenu. */
    public static function sectionOf(Model $item): string
    {
        return match (true) {
            $item instanceof PageText, $item instanceof PageImage => $item->page,
            $item instanceof Setting => 'commun',
            default => ListTypes::get(ListTypes::typeOf($item))['section'],
        };
    }

    /** Une phrase qui dit ce qui a changé. */
    public static function describe(Model $item): string
    {
        $current = $item->withDraft();

        if ($item instanceof PageText) {
            $group = PageTexts::defaults($item->page)[$item->key]['group'] ?? 'Texte';

            return "{$group} : « ".Str::limit(trim(strip_tags((string) $current->value)), 60).' »';
        }

        if ($item instanceof PageImage) {
            return 'Image : '.(PageImages::defaults($item->page)[$item->key]['label'] ?? $item->key);
        }

        if ($item instanceof Setting) {
            return 'Coordonnées (téléphone, e-mail, réseaux sociaux)';
        }

        $list = ListTypes::get(ListTypes::typeOf($item));
        $title = $current->getAttribute($list['title']);
        $title = is_array($title) ? ($title['fr'] ?? '') : (string) $title;

        return $list['label'].' : '.Str::limit(strip_tags($title) ?: ucfirst($list['item']), 60);
    }
}
