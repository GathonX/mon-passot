<?php

namespace Tests\Concerns;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

/**
 * Pour les tests de la traduction automatique : un faux service MyMemory.
 */
trait FakesTranslation
{
    /**
     * Simule MyMemory. Par défaut, la traduction est « [langue] texte » ; un traducteur qui renvoie null échoue.
     *
     * @param  (callable(string, string): ?string)|null  $translate
     */
    protected function fakeTranslator(?callable $translate = null): void
    {
        $translate ??= fn (string $text, string $lang): string => "[{$lang}] {$text}";

        Http::fake(['api.mymemory.translated.net/*' => function (Request $request) use ($translate) {
            $query = $this->queryOf($request);
            $text = $translate($query['q'], explode('|', $query['langpair'])[1]);

            return $text === null
                ? Http::response(['responseStatus' => 429, 'responseDetails' => 'MYMEMORY WARNING: YOU USED ALL AVAILABLE FREE TRANSLATIONS FOR TODAY', 'quotaFinished' => true], 429)
                : Http::response(['responseStatus' => 200, 'responseData' => ['translatedText' => $text]]);
        }]);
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
