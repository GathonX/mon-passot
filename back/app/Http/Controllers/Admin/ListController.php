<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Circuit;
use App\Support\Admin\AutoTranslation;
use App\Support\Admin\ListItemForm;
use App\Support\Admin\ListTypes;
use App\Support\Admin\RichText;
use App\Support\Admin\ValidationMessages;
use App\Support\StoredImage;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Les listes du site (équipe, circuits, produits, galerie, partenaires) : ajouter, modifier, supprimer, réordonner.
 * Tout reste en brouillon jusqu'à la publication : un élément ajouté n'est pas public, un élément supprimé l'est encore.
 */
class ListController extends Controller
{
    /**
     * La liste et ses éléments (supprimés compris, pour pouvoir annuler la suppression), dans l'ordre de l'aperçu.
     */
    public function index(string $type): JsonResponse
    {
        $list = ListTypes::get($type);
        $items = $list['model']::query()->ordered()->get()
            ->sortBy([fn (Model $a, Model $b): int => [$a->withDraft()->position, $a->id] <=> [$b->withDraft()->position, $b->id]])
            ->values();

        return response()->json([
            'type' => $type,
            'label' => $list['label'],
            'item' => $list['item'],
            'item_with_article' => ListTypes::withArticle($list),
            'description' => $list['description'],
            'fields' => ListTypes::withFormats($list['fields']),
            'items' => $items->map(fn (Model $item): array => $this->item($type, $item)),
        ]);
    }

    public function store(Request $request, string $type): JsonResponse
    {
        $list = ListTypes::get($type);
        $translation = AutoTranslation::forListItem($list, ListItemForm::attributes($list, $request, null), null);
        $attributes = $translation['values'];

        $item = new $list['model'];
        $item->forceFill([
            ...$attributes,
            ...($item instanceof Circuit ? ['slug' => $this->uniqueSlug($attributes['title']['fr'] ?? 'circuit')] : []),
            'position' => (int) $list['model']::query()->max('position') + 1,
            'is_published' => false,
        ])->save();

        return response()->json([
            'message' => ucfirst($list['item']).(($list['feminine'] ?? false) ? ' ajoutée : elle' : ' ajouté : il').' apparaîtra sur le site à la publication.'.($translation['translated'] > 0 ? ' Textes traduits automatiquement.' : ''),
            'warning' => AutoTranslation::warning($translation['failed']),
            'item' => $this->item($type, $item),
        ], 201);
    }

    /**
     * Modifie un élément (multipart : « data » en JSON et « files », voir ListItemForm).
     */
    public function update(Request $request, string $type, int $id): JsonResponse
    {
        $list = ListTypes::get($type);
        $item = $list['model']::query()->findOrFail($id);

        $translation = AutoTranslation::forListItem($list, ListItemForm::attributes($list, $request, $item), $item);
        $item->saveChanges($translation['values']);

        return response()->json([
            'message' => 'Modifications enregistrées.'.($translation['translated'] > 0 ? ' Textes traduits automatiquement.' : ''),
            'warning' => AutoTranslation::warning($translation['failed']),
            'item' => $this->item($type, $item->fresh()),
        ]);
    }

    public function destroy(string $type, int $id): JsonResponse
    {
        $list = ListTypes::get($type);
        $item = $list['model']::query()->findOrFail($id);
        $wasPublished = $item->is_published;

        $item->markForDeletion();

        return response()->json([
            'message' => $wasPublished ? 'Supprimé : il disparaîtra du site à la publication.' : 'Supprimé.',
            'item' => $wasPublished ? $this->item($type, $item->fresh()) : null,
        ]);
    }

    /**
     * Annule la suppression d'un élément.
     */
    public function restore(string $type, int $id): JsonResponse
    {
        $list = ListTypes::get($type);
        $item = $list['model']::query()->findOrFail($id);
        $item->forceFill(['pending_delete' => false])->save();

        return response()->json(['message' => 'Suppression annulée.', 'item' => $this->item($type, $item)]);
    }

    /**
     * Le nouvel ordre : { ids: [3, 1, 2] }.
     */
    public function order(Request $request, string $type): JsonResponse
    {
        $list = ListTypes::get($type);
        $ids = $request->validate(['ids' => ['required', 'array', 'list'], 'ids.*' => ['integer', 'distinct']], ValidationMessages::FRENCH)['ids'];
        $items = $list['model']::query()->whereIn('id', $ids)->get()->keyBy('id');
        abort_if($items->count() !== count($ids), 422, 'Un élément de la liste n\'existe plus : rechargez la page.');

        foreach ($ids as $index => $id) {
            $items[$id]->saveChanges(['position' => $index + 1]);
        }

        return response()->json(['message' => 'Ordre enregistré.']);
    }

    /**
     * Un élément pour l'admin : ses valeurs (brouillon appliqué), son état, et l'adresse de ses images.
     *
     * @return array<string, mixed>
     */
    private function item(string $type, Model $item): array
    {
        $list = ListTypes::get($type);
        $current = $item->withDraft();
        $values = [];
        $media = [];

        foreach ($list['fields'] as $field) {
            $values[$field['name']] = $current->getAttribute($field['name']);
            if (isset($field['original'])) {
                $values[$field['original']] = $current->getAttribute($field['original']);
            }
        }

        array_walk_recursive($values, function (mixed $value, int|string $key) use (&$media, $list): void {
            if (! is_string($value) || $value === '') {
                return;
            }
            if (str_starts_with($value, $list['model']::DIRECTORY.'/')) {
                $media[$value] = Storage::disk('public')->url($value);
            } elseif (str_starts_with((string) $key, 'original_')) {
                $media[$value] = StoredImage::originalUrl($value);
            }
        });

        $title = $values[$list['title']] ?? null;

        return [
            'id' => $item->id,
            'status' => $item->pendingStatus(),
            'title' => RichText::plain(is_array($title) ? ($title['fr'] ?? '') : (string) $title),
            'thumbnail' => $this->thumbnail($list, $values, $media),
            'values' => $values,
            'media' => $media,
        ];
    }

    /**
     * @param  array<string, mixed>  $list
     * @param  array<string, mixed>  $values
     * @param  array<string, string>  $media
     */
    private function thumbnail(array $list, array $values, array $media): ?string
    {
        foreach ($list['fields'] as $field) {
            $url = match ($field['type']) {
                'image' => $media[$values[$field['name']] ?? ''] ?? $media[$values[$field['original'] ?? ''] ?? ''] ?? null,
                'repeater' => collect($field['fields'])->where('type', 'image')->isEmpty() ? null : (function () use ($field, $values, $media): ?string {
                    $row = ($values[$field['name']] ?? [])[0] ?? [];

                    return $media[$row['image_path'] ?? ''] ?? $media[$row['original_image'] ?? ''] ?? null;
                })(),
                default => null,
            };

            if ($url !== null) {
                return $url;
            }
        }

        return null;
    }

    private function uniqueSlug(string $title): string
    {
        $base = Str::slug(Str::limit($title, 50, '')) ?: 'circuit';
        $slug = $base;
        for ($suffix = 2; Circuit::query()->where('slug', $slug)->exists(); $suffix++) {
            $slug = "{$base}-{$suffix}";
        }

        return $slug;
    }
}
