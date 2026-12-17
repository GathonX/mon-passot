<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\KeptWord;
use App\Support\Admin\ContentSections;
use App\Support\Admin\TranslationEntries;
use App\Support\Admin\ValidationMessages;
use App\Support\Translation\Translator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * L'écran « Traductions » : toutes les traductions du site au même endroit (voir TranslationEntries), pour les relire,
 * les corriger, traduire automatiquement ce qui manque, et la liste des mots jamais traduits.
 */
class TranslationController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json([
            'languages' => TranslationEntries::LANGUAGES,
            'sections' => array_map(fn (array $section): string => $section['label'], ContentSections::SECTIONS),
            'enabled' => Translator::fromConfig()->isEnabled(),
            'kept_words' => $this->keptWords(),
            'entries' => TranslationEntries::all(),
        ]);
    }

    /** Enregistre une langue d'un texte (brouillon). */
    public function update(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'ref' => ['required', 'string', 'max:200'],
            'lang' => ['required', Rule::in(array_keys(TranslationEntries::LANGUAGES))],
            'value' => ['nullable', 'string', 'max:10000'],
        ], ValidationMessages::FRENCH);

        $entry = TranslationEntries::find($validated['ref']);
        if (mb_strlen((string) ($validated['value'] ?? '')) > $entry['max']) {
            throw ValidationException::withMessages(['value' => "{$entry['max']} caractères au maximum."]);
        }

        return response()->json([
            'message' => 'Traduction enregistrée. Elle sera visible sur le site après « Publier ».',
            'entry' => TranslationEntries::save($validated['ref'], $validated['lang'], $validated['value'] ?? null),
        ]);
    }

    /**
     * Traduit un texte automatiquement depuis le français, dans une langue. `save` : enregistre la traduction (brouillon) ;
     * sinon elle est seulement proposée, à relire avant d'enregistrer.
     */
    public function machine(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'ref' => ['required', 'string', 'max:200'],
            'lang' => ['required', Rule::in(array_keys(TranslationEntries::LANGUAGES))],
            'save' => ['boolean'],
        ], ValidationMessages::FRENCH);

        $translator = Translator::fromConfig();
        if (! $translator->isEnabled()) {
            throw ValidationException::withMessages(['lang' => 'La traduction automatique est désactivée sur ce site.']);
        }

        $entry = TranslationEntries::find($validated['ref']);
        $translation = $translator->translate(['text' => ['text' => $entry['fr'], 'languages' => [$validated['lang']]]])['text'][$validated['lang']] ?? null;
        $value = TranslationEntries::cleanValue($entry, $translation);
        if ($value === null) {
            throw ValidationException::withMessages(['lang' => 'Le service de traduction n\'a pas répondu. Réessayez dans un instant.']);
        }

        return response()->json([
            'value' => $value,
            'entry' => $request->boolean('save') ? TranslationEntries::save($validated['ref'], $validated['lang'], $value) : $entry,
        ]);
    }

    public function storeKeptWord(Request $request): JsonResponse
    {
        $request->merge(['word' => trim(preg_replace('/\s+/u', ' ', (string) $request->input('word')) ?? '')]);
        $validated = $request->validate([
            'word' => ['required', 'string', 'max:100', 'regex:/[\p{L}\p{N}]/u', 'unique:kept_words,word'],
        ], [...ValidationMessages::FRENCH, 'word.unique' => 'Ce mot est déjà dans la liste.', 'word.regex' => 'Écrivez un mot ou un nom.']);

        KeptWord::query()->create($validated);

        return response()->json([
            'message' => "« {$validated['word']} » ne sera plus traduit.",
            'kept_words' => $this->keptWords(),
        ], 201);
    }

    public function destroyKeptWord(KeptWord $keptWord): JsonResponse
    {
        $keptWord->delete();

        return response()->json([
            'message' => "« {$keptWord->word} » sera de nouveau traduit.",
            'kept_words' => $this->keptWords(),
        ]);
    }

    /**
     * @return list<array{id: int, word: string}>
     */
    private function keptWords(): array
    {
        return KeptWord::query()->orderBy('word')->get(['id', 'word'])->map(fn (KeptWord $word): array => ['id' => $word->id, 'word' => $word->word])->all();
    }
}
