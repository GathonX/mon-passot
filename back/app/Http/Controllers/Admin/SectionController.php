<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\PageImage;
use App\Models\PageText;
use App\Models\Setting;
use App\Support\Admin\AutoTranslation;
use App\Support\Admin\ContentSections;
use App\Support\Admin\ListTypes;
use App\Support\Admin\RichText;
use App\Support\Admin\TextContexts;
use App\Support\Admin\ValidationMessages;
use App\Support\PageImages;
use App\Support\PageTexts;
use App\Support\StoredImage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Les écrans de l'admin qui modifient une page : ses textes, ses images, ses listes ; et pour « Tout le site », les
 * coordonnées. Chaque modification est un brouillon jusqu'à la publication (voir DraftController).
 */
class SectionController extends Controller
{
    /**
     * Les écrans, avec le nombre de modifications en attente de chacun.
     */
    public function index(): JsonResponse
    {
        $pending = collect(ContentSections::summary())->pluck('count', 'section');

        return response()->json([
            'sections' => collect(ContentSections::SECTIONS)
                ->map(fn (array $section, string $key): array => ['key' => $key, ...$section, 'pending' => $pending[$key] ?? 0])
                ->values(),
        ]);
    }

    /**
     * Tout ce que l'écran permet de modifier, brouillons appliqués.
     */
    public function show(string $section): JsonResponse
    {
        $info = ContentSections::get($section);

        return response()->json([
            'key' => $section,
            ...$info,
            'texts' => $this->texts($section),
            'images' => $this->images($section),
            'lists' => collect(ListTypes::forSection($section))
                ->map(fn (array $list, string $type): array => ['type' => $type, 'label' => $list['label'], 'description' => $list['description']])
                ->values(),
            'settings' => $section === 'commun' ? $this->settings() : null,
        ]);
    }

    /**
     * Enregistre des textes (brouillon) : { texts: { clé: { fr: ..., en: ... } } }.
     */
    public function updateTexts(Request $request, string $section): JsonResponse
    {
        ContentSections::get($section);
        $defaults = PageTexts::defaults($section);

        $request->validate(['texts' => ['required', 'array', 'min:1']], ValidationMessages::FRENCH);
        $unknown = array_diff(array_keys($request->input('texts')), array_keys($defaults));
        if ($unknown !== []) {
            throw ValidationException::withMessages(['texts' => 'Texte inconnu : '.implode(', ', $unknown)]);
        }

        $rules = [];
        foreach (array_keys($request->input('texts')) as $key) {
            $definition = $defaults[$key];
            $rules["texts.{$key}"] = ['array'];
            $rules["texts.{$key}.fr"] = match ($definition['type'] ?? 'text') {
                'integer' => ['required', 'integer', 'min:0', 'max:1000000'],
                'url' => ['required', 'string', 'url:https', 'max:500'],
                default => ['nullable', 'string', 'max:10000'],
            };
            foreach (array_slice(PageTexts::LANGUAGES, 1) as $lang) {
                $rules["texts.{$key}.{$lang}"] = ['nullable', 'string', 'max:10000'];
            }
        }
        $validated = $request->validate($rules, ValidationMessages::FRENCH);

        $submitted = [];
        $translatable = [];
        foreach ($validated['texts'] as $key => $values) {
            $languages = PageTexts::isTranslatable($defaults[$key]) ? PageTexts::LANGUAGES : ['fr'];
            $current = $this->currentValues($section, $key);
            $format = $this->format($key, $defaults[$key]);
            foreach ($languages as $lang) {
                $value = isset($values[$lang]) ? trim(str_replace("\r\n", "\n", (string) $values[$lang])) : null;
                $submitted[$key][$lang] = $value === null || $value === '' ? null : $this->cleanText($value, $current[$lang] ?? null, $format);
            }
            if (count($languages) > 1) {
                $translatable[$key] = ['value' => $submitted[$key], 'previous' => [$current], 'format' => $format];
            }
        }

        $translation = AutoTranslation::fill($translatable);
        foreach ([...$submitted, ...$translation['values']] as $key => $values) {
            $this->textRow($section, $key)->saveChanges(collect($values)->mapWithKeys(fn (?string $value, string $lang): array => [PageText::column($lang) => $value])->all());
        }

        return response()->json([
            'message' => $translation['translated'] > 0 ? 'Textes enregistrés et traduits automatiquement dans les autres langues.' : 'Textes enregistrés.',
            'warning' => AutoTranslation::warning($translation['failed']),
            'texts' => $this->texts($section),
        ]);
    }

    /**
     * Remplace une image (fichier « image »), change son texte alternatif (« alt »), ou revient à l'image
     * d'origine (« reset »). Brouillon jusqu'à la publication.
     */
    public function updateImage(Request $request, string $section, string $key): JsonResponse
    {
        ContentSections::get($section);
        $definition = PageImages::defaults($section)[$key] ?? abort(404, 'Image inconnue.');

        $validated = $request->validate([
            'image' => ['nullable', ...ValidationMessages::IMAGE_RULES],
            'alt' => ['nullable', 'string', 'max:200'],
            'reset' => ['nullable', 'boolean'],
        ], ValidationMessages::FRENCH);

        $row = PageImage::query()->firstOrCreate(['page' => $section, 'key' => $key], ['alt' => $definition['alt'] ?? null]);
        $changes = [];
        if ($request->hasFile('image')) {
            $changes['path'] = $request->file('image')->store(PageImage::DIRECTORY, 'public');
        } elseif ($request->boolean('reset')) {
            $changes['path'] = null;
        }
        if ($definition['alt'] !== null && $request->has('alt')) {
            $changes['alt'] = trim((string) ($validated['alt'] ?? '')) ?: null;
        }
        $row->saveChanges($changes);

        return response()->json([
            'message' => $request->hasFile('image') ? 'Image remplacée.' : ($request->boolean('reset') ? 'Image d\'origine rétablie.' : 'Image enregistrée.'),
            'image' => collect($this->images($section))->firstWhere('key', $key),
        ]);
    }

    /**
     * Enregistre les coordonnées (brouillon).
     */
    public function updateSettings(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'phone' => ['required', 'string', 'max:40', 'regex:/^[0-9+() .-]+$/'],
            'email' => ['required', 'string', 'email', 'max:150'],
            'facebook_url' => ['nullable', 'string', 'url:http,https', 'max:255'],
            'instagram_url' => ['nullable', 'string', 'url:http,https', 'max:255'],
        ], [...ValidationMessages::FRENCH, 'phone.regex' => 'Seulement des chiffres, espaces et + ( ) . -']);

        Setting::current()->saveChanges(array_map(fn (?string $value): ?string => $value === null ? null : trim($value), $validated));

        return response()->json(['message' => 'Coordonnées enregistrées.', 'settings' => $this->settings()]);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function texts(string $section): array
    {
        $rows = PageText::query()->where('page', $section)->get()->keyBy('key');
        $texts = [];

        foreach (PageTexts::defaults($section) as $key => $definition) {
            $row = $rows->get($key);
            $current = $row?->withDraft();
            $translatable = PageTexts::isTranslatable($definition);
            $values = [];
            foreach ($translatable ? PageTexts::LANGUAGES : ['fr'] as $lang) {
                $values[$lang] = $current ? $current->{PageText::column($lang)} : ($definition[$lang] ?? null);
            }

            $texts[] = [
                'key' => $key,
                'group' => $definition['group'],
                'label' => $definition['label'] ?? null,
                'hint' => $definition['hint'] ?? null,
                'type' => $definition['type'] ?? 'text',
                'format' => $this->format($key, $definition),
                // L'encadré doré du site n'est proposé que là où le texte d'origine l'utilise (seuls ces endroits ont son style).
                'highlight' => str_contains((string) ($definition['fr'] ?? ''), 'highlight'),
                'translatable' => $translatable,
                'values' => $values,
                'draft' => $row?->draft !== null,
            ];
        }

        return $texts;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function images(string $section): array
    {
        $rows = PageImage::query()->where('page', $section)->get()->keyBy('key');
        $images = [];

        foreach (PageImages::defaults($section) as $key => $definition) {
            $row = $rows->get($key);
            $current = $row?->withDraft();
            $originalUrl = StoredImage::originalUrl($definition['src']);

            $images[] = [
                'key' => $key,
                'group' => $definition['group'],
                'label' => $definition['label'],
                'background' => $definition['css'] ?? false,
                'has_alt' => $definition['alt'] !== null,
                'alt' => $row ? $current->alt : $definition['alt'],
                'url' => $current?->url() ?? $originalUrl,
                'original_url' => $originalUrl,
                'replaced' => $current?->path !== null,
                'draft' => $row?->draft !== null,
            ];
        }

        return $images;
    }

    /**
     * @return array{values: array<string, string|null>, draft: bool}
     */
    private function settings(): array
    {
        $setting = Setting::current();

        return [
            'values' => $setting->withDraft()->only($setting->draftableAttributes()),
            'draft' => $setting->draft !== null,
        ];
    }

    /**
     * Les valeurs actuelles d'un texte (brouillon appliqué), langue => texte.
     *
     * @return array<string, string|null>
     */
    /**
     * La mise en forme permise pour un texte (voir TextContexts) : aucune pour un nombre ou une adresse.
     *
     * @param  array<string, mixed>  $definition
     */
    private function format(string $key, array $definition): string
    {
        return ($definition['type'] ?? 'text') === 'text' ? TextContexts::format($key) : TextContexts::PLAIN;
    }

    /**
     * Un texte mis en forme ne garde que la mise en forme permise (voir RichText). Un texte qui n'a pas changé (même
     * contenu, même mise en forme) reste écrit exactement comme avant.
     */
    private function cleanText(string $value, ?string $current, string $format): ?string
    {
        if ($format === TextContexts::PLAIN) {
            return $value;
        }

        if ($current !== null && RichText::sameContent($value, $current)) {
            return $current;
        }

        return RichText::clean($value, $format === TextContexts::RICH) ?: null;
    }

    private function currentValues(string $section, string $key): array
    {
        $row = PageText::query()->where('page', $section)->where('key', $key)->first()?->withDraft();
        $default = PageTexts::defaults($section)[$key];

        return collect(PageTexts::LANGUAGES)
            ->mapWithKeys(fn (string $lang): array => [$lang => $row ? $row->{PageText::column($lang)} : ($default[$lang] ?? null)])
            ->all();
    }

    private function textRow(string $section, string $key): PageText
    {
        $default = PageTexts::defaults($section)[$key];
        $values = [];
        foreach (PageTexts::LANGUAGES as $lang) {
            $values[PageText::column($lang)] = $default[$lang] ?? null;
        }

        return PageText::query()->firstOrCreate(['page' => $section, 'key' => $key], $values);
    }
}
