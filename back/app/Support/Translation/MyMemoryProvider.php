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
 * Limites : 500 octets par appel (Translator découpe les textes longs) ; 5 000 mots par jour sans adresse e-mail,
 * 50 000 avec MYMEMORY_EMAIL. La traduction n'a lieu qu'à l'enregistrement depuis l'admin, jamais pour un visiteur.
 */
final class MyMemoryProvider implements TranslationProvider
{
    public const string ENDPOINT = 'https://api.mymemory.translated.net/get';

    /** Appels envoyés en même temps. */
    private const int CONCURRENCY = 6;

    public function __construct(private readonly ?string $email = null) {}

    public function translate(array $requests): array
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

    private function read(mixed $response): ?string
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

        return $text;
    }
}
