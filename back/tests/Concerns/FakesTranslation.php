<?php

namespace Tests\Concerns;

use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

/**
 * Pour les tests de la traduction automatique : un faux service MyMemory.
 */
trait FakesTranslation
{
    /**
     * Simule MyMemory. Par défaut, la traduction est « [langue] texte » ; un traducteur qui renvoie null échoue.
     * Les phrases de `$memory` sont dans sa mémoire publique : comme le vrai service, il renvoie alors cette phrase-là
     * sans calculer de traduction automatique.
     *
     * @param  (callable(string, string): ?string)|null  $translate
     * @param  array<string, string>  $memory  phrase française => phrase enregistrée par quelqu'un d'autre
     */
    protected function fakeTranslator(?callable $translate = null, array $memory = []): void
    {
        $translate ??= fn (string $text, string $lang): string => "[{$lang}] {$text}";

        Http::fake(['api.mymemory.translated.net/*' => function (Request $request) use ($translate, $memory) {
            $query = $this->queryOf($request);
            if (isset($memory[$query['q']])) {
                return $this->myMemoryAnswer($memory[$query['q']], 'Public_Corpora');
            }

            $text = $translate($query['q'], explode('|', $query['langpair'])[1]);

            return $text === null
                ? Http::response(['responseStatus' => 429, 'responseDetails' => 'MYMEMORY WARNING: YOU USED ALL AVAILABLE FREE TRANSLATIONS FOR TODAY', 'quotaFinished' => true], 429)
                : $this->myMemoryAnswer($text, 'MT!');
        }]);
    }

    private function myMemoryAnswer(string $text, string $author): PromiseInterface
    {
        return Http::response([
            'responseStatus' => 200,
            'responseData' => ['translatedText' => $text],
            'matches' => [['translation' => $text, 'created-by' => $author]],
        ]);
    }

    /**
     * @return array<string, string>
     */
    protected function queryOf(Request $request): array
    {
        parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);

        return $query;
    }
}
