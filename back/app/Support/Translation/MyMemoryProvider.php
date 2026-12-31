<?php

namespace App\Support\Translation;

use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * MyMemory (https://mymemory.translated.net) : gratuit, sans inscription, un simple appel HTTP ; fonctionne sur un
 * hébergement mutualisé. Il garde les balises HTML du texte (<span class="highlight">, <br>...).
 *
 * Sa réponse mélange la traduction automatique et une mémoire publique de phrases déjà traduites par d'autres (sous-titres
 * de films...), qu'il met en avant même quand elles sont fausses : « Le coucher de soleil est magnifique. » donnait en
 * italien « E' uno splendido tramonto, Kenny. ». Seule la traduction automatique est gardée. Quand la phrase est déjà dans
 * la mémoire, le service ne la calcule pas : elle est redemandée avec un repère devant, qui la rend unique.
 *
 * Limites : 500 octets par appel (Translator découpe les textes longs) ; 5 000 mots par jour sans adresse e-mail,
 * 50 000 avec MYMEMORY_EMAIL. La traduction n'a lieu qu'à l'enregistrement depuis l'admin, jamais pour un visiteur.
 */
final class MyMemoryProvider implements TranslationProvider
{
    public const string ENDPOINT = 'https://api.mymemory.translated.net/get';

    /** Appels envoyés en même temps. */
    private const int CONCURRENCY = 6;

    /** L'auteur donné par le service à une traduction automatique (les autres viennent de la mémoire publique). */
    private const string MACHINE = 'MT!';

    /**
     * Le repère mis devant une phrase déjà présente dans la mémoire publique ; il est retiré de la traduction. Assez long
     * pour qu'une phrase courte (« Envoyer le message ») ne ressemble plus à celle de la mémoire.
     */
    private const string MARK = '{repere_1}';

    public function __construct(private readonly ?string $email = null) {}

    public function translate(array $requests): array
    {
        $results = $this->send($requests);

        $known = array_intersect_key($requests, array_filter($results, fn (string|false|null $result): bool => $result === false));
        if ($known !== []) {
            $marked = $this->send(array_map(fn (array $request): array => [...$request, 'text' => self::MARK.' '.$request['text']], $known));
            $results = [...$results, ...array_map(self::withoutMark(...), $marked)];
        }

        return $results;
    }

    /**
     * @param  array<string, array{text: string, target: string}>  $requests
     * @return array<string, string|false|null> la traduction automatique ; false si le service n'a proposé que sa mémoire
     *                                          publique ; null s'il a échoué
     */
    private function send(array $requests): array
    {
        $responses = Http::pool(function (Pool $pool) use ($requests): void {
            foreach ($requests as $key => $request) {
                $pool->as($key)->timeout(20)->get(self::ENDPOINT, array_filter([
                    'q' => $request['text'],
                    'langpair' => Translator::SOURCE.'|'.$request['target'],
                    'de' => $this->email,
                ]));
            }
        }, concurrency: self::CONCURRENCY);

        $results = [];
        foreach (array_keys($requests) as $key) {
            $results[$key] = $this->read($responses[$key] ?? null);
        }

        return $results;
    }

    private function read(mixed $response): string|false|null
    {
        if (! $response instanceof Response) {
            Log::warning('Traduction automatique (MyMemory) : le service ne répond pas.');

            return null;
        }

        $text = $response->json('responseData.translatedText');

        if ($response->failed() || (int) $response->json('responseStatus') !== 200 || $response->json('quotaFinished') === true
            || ! is_string($text) || $text === '' || str_starts_with($text, 'MYMEMORY WARNING')) {
            Log::warning('Traduction automatique (MyMemory) refusée.', [
                'status' => $response->status(),
                'details' => $response->json('responseDetails'),
            ]);

            return null;
        }

        foreach ((array) $response->json('matches') as $match) {
            if (is_array($match) && ($match['created-by'] ?? null) === self::MACHINE && is_string($match['translation'] ?? null) && $match['translation'] !== '') {
                return $match['translation'];
            }
        }

        return false;
    }

    /** La traduction d'une phrase envoyée avec le repère, ou null si elle manque ou si le repère a été perdu. */
    private static function withoutMark(string|false|null $translation): ?string
    {
        if (! is_string($translation) || ! str_contains($translation, self::MARK)) {
            Log::warning('Traduction automatique (MyMemory) : pas de traduction automatique pour cette phrase.');

            return null;
        }

        // Avec l'espace qui le suit ou, si le service l'a déplacé avant une ponctuation, celui qui le précède.
        return trim(preg_replace('/\s*\{repere_1\}(?=[.,;:!?…])|\{repere_1\}\s*/u', '', $translation) ?? '');
    }
}
