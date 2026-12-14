<?php

namespace App\Support\Translation;

use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * LibreTranslate (https://libretranslate.com) : un serveur de traduction qu'on héberge soi-même (Docker) ou un
 * service payant. Le serveur doit avoir les langues du site (fr, en, pl, it, de).
 */
final class LibreTranslateProvider implements TranslationProvider
{
    /** Appels envoyés en même temps. */
    private const int CONCURRENCY = 6;

    public function __construct(private readonly string $url, private readonly ?string $key = null) {}

    public function translate(array $requests): array
    {
        $responses = Http::pool(function (Pool $pool) use ($requests): void {
            foreach ($requests as $key => $request) {
                $pool->as($key)->timeout(30)->asJson()->post(rtrim($this->url, '/').'/translate', array_filter([
                    'q' => $request['text'],
                    'source' => Translator::SOURCE,
                    'target' => $request['target'],
                    'format' => 'html',
                    'api_key' => $this->key,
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
        $text = $response instanceof Response ? $response->json('translatedText') : null;

        if (! $response instanceof Response || $response->failed() || ! is_string($text) || $text === '') {
            Log::warning('Traduction automatique (LibreTranslate) refusée.', [
                'status' => $response instanceof Response ? $response->status() : null,
                'error' => $response instanceof Response ? $response->json('error') : 'pas de réponse',
            ]);

            return null;
        }

        return $text;
    }
}
