<?php

namespace App\Support\Admin;

use App\Support\PageTexts;
use App\Support\Translation\Translator;
use Illuminate\Database\Eloquent\Model;

/**
 * La traduction automatique à l'enregistrement d'un texte en 5 langues, depuis le français :
 * - le français a changé : les autres langues sont retraduites, sauf celles que l'admin a modifiées lui-même ;
 * - le français n'a pas changé : seules les langues vides (et qui l'étaient déjà) sont traduites.
 * Une langue est « modifiée par l'admin » quand sa valeur envoyée n'est ni vide ni l'ancienne valeur.
 * Si le service ne répond pas, la langue garde sa valeur et l'admin est prévenu.
 */
final class AutoTranslation
{
    /**
     * Pour chaque texte : la valeur envoyée, et ses anciennes valeurs possibles (une seule pour un texte de page ;
     * toutes les lignes pour une sous-liste, qui a pu être réordonnée).
     *
     * @param  array<string, array{value: array<string, string|null>, previous: list<array<string, string|null>>}>  $fields
     * @return array{values: array<string, array<string, string|null>>, translated: int, failed: list<string>}
     */
    public static function fill(array $fields): array
    {
        $values = array_map(fn (array $field): array => $field['value'], $fields);
        $translator = Translator::fromConfig();
        if (! $translator->isEnabled()) {
            return ['values' => $values, 'translated' => 0, 'failed' => []];
        }

        $jobs = [];
        foreach ($fields as $id => ['value' => $value, 'previous' => $previous]) {
            $french = $value[Translator::SOURCE] ?? null;
            if (blank($french)) {
                continue;
            }

            $unchanged = collect($previous)->first(fn (array $old): bool => ($old[Translator::SOURCE] ?? null) === $french);
            $languages = array_values(array_filter(
                array_slice(PageTexts::LANGUAGES, 1),
                fn (string $lang): bool => $unchanged !== null
                    ? blank($value[$lang] ?? null) && blank($unchanged[$lang] ?? null)
                    : blank($value[$lang] ?? null) || collect($previous)->contains(fn (array $old): bool => ($old[$lang] ?? null) === $value[$lang]),
            ));

            if ($languages !== []) {
                $jobs[(string) $id] = ['text' => $french, 'languages' => $languages];
            }
        }

        $translated = 0;
        $failed = [];
        foreach ($translator->translate($jobs) as $id => $languages) {
            foreach ($languages as $lang => $translation) {
                if ($translation === null) {
                    $failed[] = $lang;
                } else {
                    $values[$id][$lang] = $translation;
                    $translated++;
                }
            }
        }

        return ['values' => $values, 'translated' => $translated, 'failed' => array_values(array_unique($failed))];
    }

    /**
     * Les textes traduits d'un élément de liste (champs « translated », y compris dans les sous-listes).
     *
     * @param  array{fields: list<array<string, mixed>>}  $list
     * @param  array<string, mixed>  $attributes  les valeurs envoyées (voir ListItemForm)
     * @return array{values: array<string, mixed>, translated: int, failed: list<string>}
     */
    public static function forListItem(array $list, array $attributes, ?Model $item): array
    {
        $current = $item?->withDraft();
        $fields = [];

        foreach ($list['fields'] as $field) {
            $name = $field['name'];
            if ($field['type'] === 'translated') {
                $fields[$name] = ['value' => $attributes[$name], 'previous' => array_filter([$current?->getAttribute($name)])];
            }
            if ($field['type'] === 'repeater') {
                foreach ($field['fields'] as $subfield) {
                    if ($subfield['type'] !== 'translated') {
                        continue;
                    }
                    $previous = array_values(array_filter(array_column((array) $current?->getAttribute($name), $subfield['name']), 'is_array'));
                    foreach ($attributes[$name] as $index => $row) {
                        $fields["{$name}.{$index}.{$subfield['name']}"] = ['value' => $row[$subfield['name']], 'previous' => $previous];
                    }
                }
            }
        }

        $result = self::fill($fields);
        foreach ($result['values'] as $path => $value) {
            data_set($attributes, $path, $value);
        }

        return [...$result, 'values' => $attributes];
    }

    /**
     * Le message à ajouter quand une traduction n'a pas pu se faire.
     *
     * @param  list<string>  $failed
     */
    public static function warning(array $failed): ?string
    {
        if ($failed === []) {
            return null;
        }

        return 'La traduction automatique n\'a pas répondu ('.strtoupper(implode(', ', $failed)).') : ces langues gardent leur texte précédent. '
            .'Réessayez plus tard en enregistrant à nouveau, ou traduisez-les vous-même.';
    }
}
