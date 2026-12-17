<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ContentVersion;
use App\Support\Admin\ContentFiles;
use App\Support\Admin\ContentHistory;
use App\Support\Admin\ContentSections;
use App\Support\Admin\ValidationMessages;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * « Historique et sauvegarde » : la liste des actions (publier, annuler, revenir en arrière, points de restauration),
 * revenir à l'une d'elles, créer un point de restauration, le protéger, le supprimer. Voir ContentHistory.
 */
class HistoryController extends Controller
{
    private const int PAGE = 20;

    /** Les dernières actions, les plus récentes d'abord. Filtre : `section` ; `before` pour la suite de la liste. */
    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'section' => ['nullable', 'string', Rule::in(array_keys(ContentSections::SECTIONS))],
            'before' => ['nullable', 'integer'],
        ], ValidationMessages::FRENCH);

        $versions = ContentVersion::query()
            ->select(['id', 'section', 'kind', 'label', 'pinned', 'author', 'summary', 'created_at'])
            ->when($request->filled('section'), fn ($query) => $query->where('section', $request->query('section')))
            ->when($request->filled('before'), fn ($query) => $query->where('id', '<', (int) $request->query('before')))
            ->orderByDesc('id')
            ->limit(self::PAGE + 1)
            ->get();

        return response()->json([
            'data' => $versions->take(self::PAGE)->map(fn (ContentVersion $version): array => $this->item($version))->values(),
            'has_more' => $versions->count() > self::PAGE,
            'sections' => array_map(fn (array $section): string => $section['label'], ContentSections::SECTIONS),
            'keep' => ContentHistory::KEEP,
        ]);
    }

    /** Crée un point de restauration : pour un écran, ou pour tous (`all`). */
    public function createPoint(Request $request): JsonResponse
    {
        $data = $request->validate([
            'section' => ['required', 'string', Rule::in(['all', ...array_keys(ContentSections::SECTIONS)])],
            'label' => ['required', 'string', 'max:120'],
        ], [...ValidationMessages::FRENCH, 'label.required' => 'Donnez un nom à ce point (par exemple « Avant les changements de janvier »).']);

        $sections = $data['section'] === 'all' ? array_keys(ContentSections::SECTIONS) : [$data['section']];
        $created = collect($sections)->map(fn (string $section): ContentVersion => ContentHistory::createPoint($section, $data['label']));

        return response()->json([
            'message' => $created->count() === 1 ? 'Point de restauration créé.' : 'Point de restauration créé pour chaque écran.',
            'data' => $created->map(fn (ContentVersion $version): array => $this->item($version))->values(),
        ], 201);
    }

    /** Remet l'écran dans l'état de cette version (l'état du moment est d'abord gardé : on peut annuler). */
    public function restore(int $version): JsonResponse
    {
        $version = ContentVersion::query()->findOrFail($version);
        $result = ContentHistory::restore($version);
        $missing = $result['missing_files'];

        return response()->json([
            'message' => 'C\'est fait : « '.ContentSections::SECTIONS[$version->section]['label'].' » est revenu à cet état.'.match (true) {
                $missing === 0 => '',
                $missing === 1 => ' Une image n\'existait plus sur le serveur : remplacez-la depuis l\'écran.',
                default => " {$missing} images n'existaient plus sur le serveur : remplacez-les depuis l'écran.",
            },
            'missing_files' => $missing,
            'data' => $this->item($result['saved']),
        ]);
    }

    /** Protège une version (elle n'est jamais effacée automatiquement), ou retire la protection. */
    public function update(Request $request, int $version): JsonResponse
    {
        $data = $request->validate(['pinned' => ['required', 'boolean']], ValidationMessages::FRENCH);

        $version = ContentVersion::query()->findOrFail($version);
        $version->update(['pinned' => $data['pinned']]);

        return response()->json([
            'message' => $version->pinned ? 'Version protégée : elle ne sera pas effacée automatiquement.' : 'Protection retirée.',
            'data' => $this->item($version),
        ]);
    }

    /** Supprime une version (on ne pourra plus revenir à cet état) et les images dont plus rien n'a besoin. */
    public function destroy(int $version): JsonResponse
    {
        $version = ContentVersion::query()->findOrFail($version);
        $files = $version->filePaths();
        $version->delete();
        ContentFiles::releaseUnused($files);

        return response()->json(['message' => 'Version supprimée de l\'historique.']);
    }

    /**
     * @return array<string, mixed>
     */
    private function item(ContentVersion $version): array
    {
        $kind = ContentHistory::KINDS[$version->kind];

        return [
            'id' => $version->id,
            'section' => $version->section,
            'section_label' => ContentSections::SECTIONS[$version->section]['label'] ?? $version->section,
            'kind' => $version->kind,
            'kind_label' => $kind['label'],
            'icon' => $kind['icon'],
            'undo_label' => $kind['undo'],
            'result' => $kind['result'],
            'label' => $version->label,
            'pinned' => $version->pinned,
            'author' => $version->author,
            'summary' => $version->summary ?? [],
            'created_at' => $version->created_at?->toIso8601String(),
            // Les changements faits ensuite sur le même écran (pas les points de restauration) : revenir à cette version les défait aussi.
            'later_count' => ContentVersion::query()->where('section', $version->section)->where('id', '>', $version->id)->where('kind', '!=', 'manual')->count(),
        ];
    }
}
