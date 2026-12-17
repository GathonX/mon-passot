<?php

namespace App\Support\Admin;

use App\Models\ContentVersion;
use App\Models\PageImage;
use App\Models\PageText;
use App\Models\Setting;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/**
 * L'historique du contenu : avant chaque publication, annulation ou retour en arrière, l'état complet de l'écran de
 * l'admin concerné est mis de côté (version publiée et modifications en attente). « Revenir en arrière » remet l'écran
 * exactement dans cet état, après avoir mis de côté l'état du moment : un retour en arrière s'annule de la même façon.
 *
 * Les images envoyées d'une version restent sur le disque tant que la version existe (voir ContentFiles). On garde les
 * KEEP dernières actions de chaque écran, plus les points de restauration protégés.
 */
final class ContentHistory
{
    /** Nombre d'actions gardées pour chaque écran (les versions protégées ne comptent pas). */
    public const int KEEP = 50;

    /**
     * Le vocabulaire de l'écran « Historique », pour des non-développeurs : `label` (ce qui s'est passé), `undo` (le bouton)
     * et `result` (ce que donne le bouton).
     *
     * @var array<string, array{label: string, icon: string, undo: string, result: string}>
     */
    public const array KINDS = [
        'publish' => [
            'label' => 'Publié sur le site',
            'icon' => 'fa-cloud-arrow-up',
            'undo' => 'Revenir à avant cette publication',
            'result' => 'Le site redevient comme il était juste avant cette publication. Les modifications publiées ce jour-là reviennent « en attente » : vous pourrez les corriger, les publier de nouveau ou les annuler.',
        ],
        'discard' => [
            'label' => 'Modifications annulées',
            'icon' => 'fa-rotate-left',
            'undo' => 'Récupérer ces modifications',
            'result' => 'Les modifications annulées reviennent « en attente ». Rien ne change pour les visiteurs avant « Publier ».',
        ],
        'restore' => [
            'label' => 'Retour en arrière',
            'icon' => 'fa-clock-rotate-left',
            'undo' => 'Annuler ce retour en arrière',
            'result' => 'L\'écran redevient comme il était juste avant ce retour en arrière.',
        ],
        'manual' => [
            'label' => 'Point de restauration',
            'icon' => 'fa-bookmark',
            'undo' => 'Revenir à ce point',
            'result' => 'L\'écran redevient comme il était quand ce point a été créé : le site public et les modifications en attente.',
        ],
    ];

    /** Mots du résumé, selon ce qui attend la publication. */
    private const array STATUS_WORDS = ['new' => 'Ajouté', 'deleted' => 'Supprimé', 'modified' => 'Modifié'];

    /** Nombre de lignes au plus dans le résumé d'une version. */
    private const int SUMMARY_LINES = 12;

    /**
     * Met de côté l'état d'un écran. `$summary` : null pour décrire ce qui attend la publication.
     *
     * @param  list<string>|null  $summary
     */
    public static function capture(string $section, string $kind, ?array $summary = null, ?string $label = null, bool $pinned = false): ContentVersion
    {
        $rows = [];
        $files = [];

        foreach (self::sources($section) as $model => $scope) {
            $rows[$model] = self::query($model, $scope)->orderBy('id')->get()->map(fn (object $row): array => (array) $row)->all();

            foreach ($rows[$model] as $row) {
                foreach (self::filesOfRow($model, $row) as $path) {
                    $files[$path] = true;
                }
            }
        }

        return ContentVersion::query()->create([
            'section' => $section,
            'kind' => $kind,
            'label' => $label,
            'pinned' => $pinned,
            'author' => auth()->user()?->name,
            'summary' => $summary ?? self::pendingSummary($section),
            'payload' => ContentVersion::encodeRows($rows),
            'files' => json_encode(array_keys($files), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
        ]);
    }

    /** Un point de restauration créé à la main (« Avant les changements de janvier »), protégé de l'effacement automatique. */
    public static function createPoint(string $section, string $label): ContentVersion
    {
        $version = self::capture($section, 'manual', [], trim($label), true);
        self::prune($section);

        return $version;
    }

    /**
     * Remet l'écran de cette version exactement dans l'état mis de côté (site public et modifications en attente), après
     * avoir mis de côté l'état du moment.
     *
     * @return array{saved: ContentVersion, missing_files: int}
     */
    public static function restore(ContentVersion $version): array
    {
        $saved = DB::transaction(function () use ($version): ContentVersion {
            $saved = self::capture($version->section, 'restore', ['Avant le retour à : '.self::title($version)]);
            $snapshot = $version->rows();

            foreach (self::sources($version->section) as $model => $scope) {
                // Un modèle ajouté au site après cette version n'y figure pas : on n'y touche pas.
                if (! array_key_exists($model, $snapshot)) {
                    continue;
                }

                $table = (new $model)->getTable();
                $columns = Schema::getColumnListing($table);

                self::query($model, $scope)->delete();

                foreach (array_chunk($snapshot[$model], 100) as $chunk) {
                    DB::table($table)->insert(array_map(fn (array $row): array => Arr::only($row, $columns), $chunk));
                }
            }

            return $saved;
        });

        self::prune($version->section);

        $disk = Storage::disk('public');

        return [
            'saved' => $saved,
            'missing_files' => collect($version->filePaths())->reject(fn (string $path): bool => $disk->exists($path))->count(),
        ];
    }

    /** Efface les plus vieilles actions de l'écran (au-delà de KEEP, hors versions protégées) et les images dont plus rien n'a besoin. */
    public static function prune(string $section): void
    {
        $old = ContentVersion::query()->where('section', $section)->where('pinned', false)
            ->orderByDesc('id')->skip(self::KEEP)->take(1000)->get(['id', 'files']);

        if ($old->isEmpty()) {
            return;
        }

        $paths = $old->flatMap(fn (ContentVersion $version): array => $version->filePaths())->all();
        ContentVersion::query()->whereKey($old->modelKeys())->delete();
        ContentFiles::releaseUnused($paths);
    }

    /** Une version en quelques mots : « Publié sur le site, le 17/12/2026 à 14:05 ». */
    public static function title(ContentVersion $version): string
    {
        $label = $version->label ?: (self::KINDS[$version->kind]['label'] ?? $version->kind);

        return $label.', le '.$version->created_at?->timezone('Indian/Antananarivo')->format('d/m/Y à H:i');
    }

    /**
     * Les lignes de chaque écran : le modèle et ce qui limite la requête à l'écran (null : toute la table).
     *
     * @return array<class-string<Model>, string|null> modèle => valeur de la colonne `page` (null : toutes les lignes)
     */
    public static function sources(string $section): array
    {
        $sources = [PageText::class => $section, PageImage::class => $section];

        if ($section === 'commun') {
            $sources[Setting::class] = null;
        }

        foreach (ListTypes::forSection($section) as $list) {
            $sources[$list['model']] = null;
        }

        return $sources;
    }

    /**
     * Les lignes d'un modèle pour un écran, telles qu'elles sont en base.
     *
     * @param  class-string<Model>  $model
     */
    public static function query(string $model, ?string $page): Builder
    {
        return DB::table((new $model)->getTable())->when($page !== null, fn (Builder $query) => $query->where('page', $page));
    }

    /**
     * Les images envoyées qu'une ligne utilise : version publique et brouillon.
     *
     * @param  class-string<Model>  $model
     * @param  array<string, mixed>  $row
     * @return list<string>
     */
    public static function filesOfRow(string $model, array $row): array
    {
        $item = (new $model)->newFromBuilder($row);

        return array_values(array_unique([...$item->publishedFiles(), ...$item->draftOnlyFiles()]));
    }

    /**
     * Ce qui attend la publication sur l'écran, en phrases (ce que la publication ou l'annulation va changer).
     *
     * @return list<string>
     */
    private static function pendingSummary(string $section): array
    {
        $lines = ContentSections::pendingItems($section)
            ->map(fn (Model $item): string => (self::STATUS_WORDS[$item->pendingStatus()] ?? 'Modifié').' — '.ContentSections::describe($item))
            ->values();

        if ($lines->count() > self::SUMMARY_LINES) {
            $more = $lines->count() - self::SUMMARY_LINES + 1;

            return [...$lines->take(self::SUMMARY_LINES - 1)->all(), "… et {$more} autres modifications"];
        }

        return $lines->all();
    }
}
