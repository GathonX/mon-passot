<?php

namespace App\Support\Admin;

use App\Support\PageTexts;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Ce que l'admin envoie pour un élément de liste : « data » (JSON des champs) et « files » (les images choisies,
 * rangées comme les champs : files[photo_path], files[slides][0][image_path]).
 *
 * Une image déjà en place est désignée par son chemin, accepté seulement s'il appartient à l'élément (version
 * publique ou brouillon) : on ne peut pas viser un autre fichier. Les erreurs sont renvoyées sous le nom du champ
 * (« title.fr », « slides.0.image_path »).
 */
final class ListItemForm
{
    /**
     * @param  array{model: class-string<Model>, fields: list<array<string, mixed>>}  $list
     * @return array<string, mixed> les colonnes à enregistrer
     *
     * @throws ValidationException
     */
    public static function attributes(array $list, Request $request, ?Model $item): array
    {
        $data = json_decode((string) $request->input('data'), true);
        if (! is_array($data)) {
            throw ValidationException::withMessages(['data' => 'Données illisibles : rechargez la page et réessayez.']);
        }

        $rules = [];
        foreach ($list['fields'] as $field) {
            self::addRules($field, $field['name'], $rules);
        }

        $validator = Validator::make(['data' => $data, 'files' => $request->file('files', [])], $rules, ValidationMessages::FRENCH);
        if ($validator->fails()) {
            throw ValidationException::withMessages(self::fieldErrors($validator->errors()->toArray()));
        }

        $context = [
            'files' => $item ? [...$item->publishedFiles(), ...$item->draftOnlyFiles()] : [],
            'originals' => $item ? self::originals($item) : [],
            'uploads' => (array) $request->file('files', []),
            'errors' => [],
        ];

        $values = [];
        foreach ($list['fields'] as $field) {
            $values[$field['name']] = self::value($field, $data[$field['name']] ?? null, $field['name'], $item, $context);
        }

        if ($context['errors'] !== []) {
            throw ValidationException::withMessages($context['errors']);
        }

        $directory = $list['model']::DIRECTORY;
        array_walk_recursive($values, function (mixed &$value) use ($directory): void {
            if ($value instanceof UploadedFile) {
                $value = $value->store($directory, 'public');
            }
        });

        return $values;
    }

    /**
     * @param  array<string, mixed>  $field
     * @param  array<string, mixed>  $rules
     */
    private static function addRules(array $field, string $path, array &$rules): void
    {
        $required = ($field['required'] ?? false) ? 'required' : 'nullable';
        $key = "data.{$path}";

        match ($field['type']) {
            'text' => $rules[$key] = [$required, 'string', 'max:'.($field['max'] ?? 255)],
            'textarea' => $rules[$key] = [$required, 'string', 'max:'.($field['max'] ?? 3000)],
            'url' => $rules[$key] = ['nullable', 'string', 'url:http,https', 'max:255'],
            'email' => $rules[$key] = ['nullable', 'string', 'email', 'max:150'],
            'icon' => $rules[$key] = [$required, 'string', 'regex:/^(fas|far|fab|fa-solid|fa-regular|fa-brands) fa-[a-z0-9-]+$/'],
            'image' => [$rules[$key] = ['nullable', 'string', 'max:255'], $rules["files.{$path}"] = ['nullable', ...ValidationMessages::IMAGE_RULES]],
            'translated' => self::addTranslatedRules($field, $key, $required, $rules),
            'repeater' => self::addRepeaterRules($field, $path, $rules),
        };
    }

    /**
     * @param  array<string, mixed>  $field
     * @param  array<string, mixed>  $rules
     */
    private static function addTranslatedRules(array $field, string $key, string $required, array &$rules): void
    {
        $max = 'max:'.($field['max'] ?? 3000);
        $rules[$key] = [$required, 'array'];
        $rules["{$key}.fr"] = [$required, 'string', $max];

        foreach (array_slice(PageTexts::LANGUAGES, 1) as $lang) {
            $rules["{$key}.{$lang}"] = ['nullable', 'string', $max];
        }
    }

    /**
     * @param  array<string, mixed>  $field
     * @param  array<string, mixed>  $rules
     */
    private static function addRepeaterRules(array $field, string $path, array &$rules): void
    {
        $rules["data.{$path}"] = ['present', 'array', 'list', 'max:50', ...(isset($field['min']) ? ['min:'.$field['min']] : [])];
        $rules["data.{$path}.*"] = ['array'];

        foreach ($field['fields'] as $subfield) {
            self::addRules($subfield, "{$path}.*.{$subfield['name']}", $rules);
        }
    }

    /**
     * La valeur à enregistrer pour un champ (une image envoyée reste un UploadedFile jusqu'au bout de la vérification).
     *
     * @param  array<string, mixed>  $field
     * @param  array{files: list<string>, originals: list<string>, uploads: array<string, mixed>, errors: array<string, string>}  $context
     */
    private static function value(array $field, mixed $value, string $path, ?Model $item, array &$context): mixed
    {
        return match ($field['type']) {
            'translated' => self::translations($value, $field),
            'image' => self::image($field, $value, $path, $item?->getAttribute($field['original'] ?? ''), $context),
            'repeater' => array_map(fn (int $index): array => self::repeaterItem($field, $value[$index], "{$path}.{$index}", $context), array_keys($value ?? [])),
            default => self::text($value),
        };
    }

    /**
     * @param  array<string, mixed>  $field
     * @param  array<string, mixed>  $row
     * @param  array{files: list<string>, originals: list<string>, uploads: array<string, mixed>, errors: array<string, string>}  $context
     * @return array<string, mixed>
     */
    private static function repeaterItem(array $field, array $row, string $path, array &$context): array
    {
        $item = [];

        foreach ($field['fields'] as $subfield) {
            $name = $subfield['name'];

            if ($subfield['type'] === 'image' && isset($subfield['original'])) {
                $original = in_array($row[$subfield['original']] ?? null, $context['originals'], true) ? $row[$subfield['original']] : null;
                $item[$name] = self::image($subfield, $row[$name] ?? null, "{$path}.{$name}", $original, $context);
                $item[$subfield['original']] = $original;
            } else {
                $item[$name] = self::value($subfield, $row[$name] ?? null, "{$path}.{$name}", null, $context);
            }
        }

        return $item;
    }

    /**
     * L'image d'un champ : celle envoyée, sinon celle déjà en place (si elle appartient bien à l'élément), sinon rien
     * (la page montre alors l'image d'origine, s'il y en a une).
     *
     * @param  array<string, mixed>  $field
     * @param  array{files: list<string>, originals: list<string>, uploads: array<string, mixed>, errors: array<string, string>}  $context
     */
    private static function image(array $field, mixed $value, string $path, ?string $original, array &$context): UploadedFile|string|null
    {
        $upload = Arr::get($context['uploads'], $path);
        $image = match (true) {
            $upload instanceof UploadedFile => $upload,
            is_string($value) && in_array($value, $context['files'], true) => $value,
            default => null,
        };

        if (($field['required'] ?? false) && $image === null && blank($original)) {
            $context['errors'][$path] = 'Ajoutez une image.';
        }

        return $image;
    }

    /**
     * @return array<string, string|null>
     */
    /**
     * Les 5 langues d'un texte traduit ; un texte mis en forme ne garde que la mise en forme permise (voir RichText).
     *
     * @param  array<string, mixed>  $field
     * @return array<string, string|null>
     */
    private static function translations(mixed $value, array $field): array
    {
        $format = isset($field['text_key']) ? TextContexts::format($field['text_key']) : TextContexts::PLAIN;

        return collect(PageTexts::LANGUAGES)
            ->mapWithKeys(function (string $lang) use ($value, $format): array {
                $text = self::text(is_array($value) ? ($value[$lang] ?? null) : null);

                return [$lang => $text === null || $format === TextContexts::PLAIN ? $text : (RichText::clean($text, $format === TextContexts::RICH) ?: null)];
            })
            ->all();
    }

    private static function text(mixed $value): ?string
    {
        $text = is_string($value) ? trim(str_replace("\r\n", "\n", $value)) : null;

        return $text === '' ? null : $text;
    }

    /**
     * Les images d'origine des sous-listes de l'élément (version publique et brouillon).
     *
     * @return list<string>
     */
    private static function originals(Model $item): array
    {
        $originals = [];

        foreach ([$item, $item->withDraft()] as $version) {
            foreach ($version->getAttributes() as $attribute => $raw) {
                $value = $version->getAttribute($attribute);
                if (is_array($value)) {
                    array_walk_recursive($value, function (mixed $entry, int|string $key) use (&$originals): void {
                        if (str_starts_with((string) $key, 'original_') && is_string($entry)) {
                            $originals[] = $entry;
                        }
                    });
                }
            }
        }

        return array_values(array_unique($originals));
    }

    /**
     * Les erreurs sous le nom des champs : « data.title.fr » => « title.fr », « files.photo_path » => « photo_path ».
     *
     * @param  array<string, list<string>>  $errors
     * @return array<string, list<string>>
     */
    private static function fieldErrors(array $errors): array
    {
        $fields = [];

        foreach ($errors as $key => $messages) {
            $fields[preg_replace('/^(data|files)\./', '', $key)] = $messages;
        }

        return $fields;
    }
}
