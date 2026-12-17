<?php

namespace App\Support\Admin;

use App\Models\PageText;
use App\Support\PageTexts;
use Illuminate\Database\Eloquent\Model;

/**
 * Tous les textes traduits du site, au même endroit (écran « Traductions ») : les textes des pages et ceux des listes
 * (circuits, produits). Chaque texte a une référence :
 *
 *  - « text:{écran}:{clé} » pour un texte de page ;
 *  - « list:{liste}:{id}:{chemin} » pour un texte d'élément de liste (chemin : « title », « points.2.text »...).
 *
 * Une langue modifiée ici va dans le brouillon, comme depuis les autres écrans (« Publier » la met en ligne).
 */
final class TranslationEntries
{
    /** Les langues traduites depuis le français. */
    public const array LANGUAGES = ['en' => 'Anglais', 'pl' => 'Polonais', 'it' => 'Italien', 'de' => 'Allemand'];

    /**
     * @return list<array{ref: string, section: string, place: string, format: string, highlight: bool, max: int, fr: string, values: array<string, string|null>}>
     */
    public static function all(): array
    {
        $entries = [];

        foreach (array_keys(ContentSections::SECTIONS) as $section) {
            $rows = PageText::query()->where('page', $section)->get()->keyBy('key');
            foreach (PageTexts::defaults($section) as $key => $definition) {
                if (! self::isTranslatedText($definition)) {
                    continue;
                }
                $entry = self::textEntry($section, $key, $definition, $rows->get($key));
                if ($entry !== null) {
                    $entries[] = $entry;
                }
            }

            foreach (ListTypes::forSection($section) as $type => $list) {
                $items = $list['model']::query()->where('pending_delete', false)->get()
                    ->sortBy([fn (Model $a, Model $b): int => [$a->withDraft()->position, $a->id] <=> [$b->withDraft()->position, $b->id]]);
                foreach ($items as $item) {
                    array_push($entries, ...self::listEntries($type, $list, $item));
                }
            }
        }

        return $entries;
    }

    /**
     * @return array{ref: string, section: string, place: string, format: string, highlight: bool, max: int, fr: string, values: array<string, string|null>}
     */
    public static function find(string $ref): array
    {
        $parts = explode(':', $ref);

        if ($parts[0] === 'text' && count($parts) === 3) {
            [, $section, $key] = $parts;
            $definition = isset(ContentSections::SECTIONS[$section]) ? (PageTexts::defaults($section)[$key] ?? null) : null;
            $entry = $definition !== null && self::isTranslatedText($definition)
                ? self::textEntry($section, $key, $definition, PageText::query()->where(['page' => $section, 'key' => $key])->first())
                : null;

            return $entry ?? abort(404, 'Texte introuvable.');
        }

        if ($parts[0] === 'list' && count($parts) === 4 && isset(ListTypes::all()[$parts[1]]) && ctype_digit($parts[2])) {
            [, $type, $id, $path] = $parts;
            $list = ListTypes::get($type);
            $item = $list['model']::query()->where('pending_delete', false)->find((int) $id) ?? abort(404, 'Élément introuvable.');

            return collect(self::listEntries($type, $list, $item))->firstWhere('ref', $ref) ?? abort(404, 'Texte introuvable.');
        }

        abort(404, 'Texte introuvable.');
    }

    /**
     * Enregistre une langue d'un texte (brouillon), avec seulement la mise en forme permise à cet endroit et l'alignement
     * du français. Un texte qui ne change pas (même contenu, même mise en forme) reste écrit comme avant.
     *
     * @return array{ref: string, section: string, place: string, format: string, highlight: bool, max: int, fr: string, values: array<string, string|null>}
     */
    public static function save(string $ref, string $lang, ?string $value): array
    {
        $entry = self::find($ref);
        $value = self::cleanValue($entry, $value);

        if (RichText::sameContent($value, $entry['values'][$lang]) && ($entry['format'] !== TextContexts::PLAIN || $value === $entry['values'][$lang])) {
            return $entry;
        }

        $parts = explode(':', $ref);
        if ($parts[0] === 'text') {
            self::textRow($parts[1], $parts[2])->saveChanges([PageText::column($lang) => $value]);
        } else {
            [, $type, $id, $path] = $parts;
            $item = ListTypes::get($type)['model']::query()->findOrFail((int) $id);
            $attribute = strtok($path, '.');
            $data = $item->withDraft()->getAttribute($attribute);
            data_set($data, $path === $attribute ? $lang : substr($path, strlen($attribute) + 1).'.'.$lang, $value);
            $item->saveChanges([$attribute => $data]);
        }

        return self::find($ref);
    }

    /**
     * La valeur telle qu'elle sera rangée : texte simple tel quel, texte mis en forme nettoyé, avec l'alignement du français.
     *
     * @param  array{format: string, fr: string}  $entry
     */
    public static function cleanValue(array $entry, ?string $value): ?string
    {
        $value = $value === null ? null : trim(str_replace("\r\n", "\n", $value));
        if ($value === null || $value === '') {
            return null;
        }

        if ($entry['format'] === TextContexts::PLAIN) {
            return $value;
        }

        return RichText::withAlignment(RichText::clean($value, $entry['format'] === TextContexts::RICH) ?: null, RichText::alignment($entry['fr']));
    }

    /**
     * @param  array<string, mixed>  $definition
     */
    private static function isTranslatedText(array $definition): bool
    {
        return PageTexts::isTranslatable($definition) && ($definition['type'] ?? 'text') === 'text';
    }

    /**
     * @param  array<string, mixed>  $definition
     * @return array{ref: string, section: string, place: string, format: string, highlight: bool, max: int, fr: string, values: array<string, string|null>}|null
     */
    private static function textEntry(string $section, string $key, array $definition, ?PageText $row): ?array
    {
        $current = $row?->withDraft();
        $value = fn (string $lang): ?string => $current ? $current->{PageText::column($lang)} : ($definition[$lang] ?? null);

        if (blank($value('fr'))) {
            return null;
        }

        return [
            'ref' => "text:{$section}:{$key}",
            'section' => $section,
            'place' => implode(' · ', array_filter([$definition['group'] ?? null, $definition['label'] ?? null])),
            'format' => TextContexts::format($key),
            'highlight' => str_contains((string) ($definition['fr'] ?? ''), 'highlight'),
            'max' => 10000,
            'fr' => (string) $value('fr'),
            'values' => array_combine(array_keys(self::LANGUAGES), array_map($value, array_keys(self::LANGUAGES))),
        ];
    }

    /**
     * Les textes traduits d'un élément de liste (champs « translated », y compris dans les sous-listes).
     *
     * @param  array<string, mixed>  $list
     * @return list<array{ref: string, section: string, place: string, format: string, highlight: bool, max: int, fr: string, values: array<string, string|null>}>
     */
    private static function listEntries(string $type, array $list, Model $item): array
    {
        $current = $item->withDraft();
        $title = $current->getAttribute($list['title']);
        $name = RichText::plain(is_array($title) ? ($title['fr'] ?? '') : (string) $title) ?: ucfirst($list['item']);
        $entries = [];

        $add = function (string $path, array $field, mixed $value, string $label) use (&$entries, $type, $list, $item, $name): void {
            if (! is_array($value) || blank($value['fr'] ?? null)) {
                return;
            }
            $entries[] = [
                'ref' => "list:{$type}:{$item->getKey()}:{$path}",
                'section' => $list['section'],
                'place' => "{$list['label']} · {$name} · {$label}",
                'format' => isset($field['text_key']) ? TextContexts::format($field['text_key']) : TextContexts::PLAIN,
                'highlight' => false,
                'max' => (int) ($field['max'] ?? 10000),
                'fr' => (string) $value['fr'],
                'values' => array_map(fn (string $lang): ?string => $value[$lang] ?? null, array_combine(array_keys(self::LANGUAGES), array_keys(self::LANGUAGES))),
            ];
        };

        foreach ($list['fields'] as $field) {
            if ($field['type'] === 'translated') {
                $add($field['name'], $field, $current->getAttribute($field['name']), $field['label']);
            }
            if ($field['type'] === 'repeater') {
                foreach (array_values((array) $current->getAttribute($field['name'])) as $index => $row) {
                    foreach ($field['fields'] as $subfield) {
                        if ($subfield['type'] === 'translated') {
                            $add("{$field['name']}.{$index}.{$subfield['name']}", $subfield, $row[$subfield['name']] ?? null, "{$field['label']} n° ".($index + 1));
                        }
                    }
                }
            }
        }

        return $entries;
    }

    private static function textRow(string $section, string $key): PageText
    {
        $default = PageTexts::defaults($section)[$key];
        $values = [];
        foreach (PageTexts::LANGUAGES as $lang) {
            $values[PageText::column($lang)] = $default[$lang] ?? null;
        }

        return PageText::query()->firstOrCreate(['page' => $section, 'key' => $key], $values);
    }
}
