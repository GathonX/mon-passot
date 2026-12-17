<?php

namespace App\Support\Translation;

use App\Models\KeptWord;
use App\Support\Admin\RichText;

/**
 * Traduit les textes français du site vers les autres langues, avec le service choisi dans TRANSLATION_PROVIDER
 * (« mymemory » par défaut, « libretranslate », ou « none » pour ne rien traduire).
 *
 * Les textes peuvent contenir du HTML (<span class="highlight">, <strong>, <br>) et des repères ({email}) :
 * - chaque ligne (séparée par <br> ou un retour à la ligne) est traduite à part, puis les séparateurs sont remis ;
 * - une ligne dont le service a perdu une balise est retraduite sans ses balises (le texte reste juste, seule la
 *   mise en valeur manque) ;
 * - une traduction qui perd un repère ({email}) est refusée.
 * Un texte dont une partie n'a pas pu être traduite renvoie null : l'appelant garde alors le texte existant.
 *
 * La mise en forme de la barre de style (voir App\Support\Admin\RichText) suit : l'alignement de tout le texte est
 * retiré avant l'envoi et remis après, et un passage « ne pas traduire » (<span translate="no">) est remplacé par un
 * repère ({np_a}) que le service garde tel quel, puis remis à sa place. Les mots jamais traduits (écran « Traductions »,
 * voir KeptWord) sont gardés de la même façon, partout.
 */
final class Translator
{
    public const string SOURCE = 'fr';

    /** Taille maximale d'un appel (MyMemory refuse au-delà de 500 octets). */
    private const int MAX_BYTES = 450;

    private const string TAG = '/<\/?[a-z][^>]*>/i';

    private const string PLACEHOLDER = '/\{[a-z_0-9]+\}/';

    /**
     * @param  list<string>  $keptWords  les mots gardés tels quels, les plus longs d'abord
     */
    public function __construct(private readonly ?TranslationProvider $provider, private readonly array $keptWords = []) {}

    public static function fromConfig(): self
    {
        $provider = match (config('services.translation.provider')) {
            'mymemory' => new MyMemoryProvider(config('services.mymemory.email') ?: null),
            'libretranslate' => filled(config('services.libretranslate.url'))
                ? new LibreTranslateProvider(config('services.libretranslate.url'), config('services.libretranslate.key') ?: null)
                : null,
            default => null,
        };

        return new self($provider, $provider === null ? [] : KeptWord::words());
    }

    public function isEnabled(): bool
    {
        return $this->provider !== null;
    }

    /**
     * @param  array<string, array{text: string, languages: list<string>}>  $texts  identifiant => texte français et langues voulues
     * @return array<string, array<string, string|null>> identifiant => [langue => traduction, ou null si elle a échoué]
     */
    public function translate(array $texts): array
    {
        if ($this->provider === null || $texts === []) {
            return array_map(fn (array $text): array => array_fill_keys($text['languages'], null), $texts);
        }

        if (function_exists('set_time_limit')) {
            @set_time_limit(180);
        }

        // Ce qui ne passe pas par le service : l'alignement de tout le texte, les passages et les mots à ne pas traduire.
        $kept = [];
        foreach ($texts as $id => $text) {
            $kept[$id] = ['alignment' => RichText::alignment($text['text']), 'passages' => []];
            $protected = self::protect((string) RichText::withoutAlignment($text['text']), $kept[$id]['passages']);
            $texts[$id]['text'] = self::protectWords($protected, $this->keptWords, $kept[$id]['passages']);
        }

        $parts = array_map(fn (array $text): array => self::parts($text['text']), $texts);

        // 1. Chaque ligne, découpée en morceaux sous la limite du service.
        $requests = [];
        foreach ($texts as $id => $text) {
            foreach ($text['languages'] as $lang) {
                foreach ($parts[$id] as $index => $part) {
                    foreach ($part['translate'] ? self::chunks($part['text']) : [] as $chunk => $piece) {
                        $requests["{$id}|{$lang}|{$index}|{$chunk}"] = ['text' => $piece, 'target' => $lang];
                    }
                }
            }
        }
        $results = $this->provider->translate($requests);

        // 2. Les lignes dont une balise s'est perdue sont retraduites sans balises.
        $lines = [];
        $retry = [];
        foreach ($texts as $id => $text) {
            foreach ($text['languages'] as $lang) {
                foreach ($parts[$id] as $index => $part) {
                    if (! $part['translate']) {
                        continue;
                    }
                    $line = self::assemble($results, "{$id}|{$lang}|{$index}", count(self::chunks($part['text'])), $part['text']);
                    $line = $line === null ? null : self::withSourceTags($part['text'], $line);
                    $lines[$id][$lang][$index] = $line;

                    if ($line === false) {
                        $plain = trim(preg_replace('/\s+/u', ' ', strip_tags($part['text'])) ?? '');
                        foreach (self::chunks($plain) as $chunk => $piece) {
                            $retry["{$id}|{$lang}|{$index}|{$chunk}"] = ['text' => $piece, 'target' => $lang];
                        }
                        $lines[$id][$lang][$index] = ['plain' => $plain];
                    }
                }
            }
        }
        $retried = $retry === [] ? [] : $this->provider->translate($retry);

        // 3. Le texte de chaque langue, lignes et séparateurs remis dans l'ordre.
        $translations = [];
        foreach ($texts as $id => $text) {
            foreach ($text['languages'] as $lang) {
                $result = '';
                foreach ($parts[$id] as $index => $part) {
                    $line = $part['translate'] ? $lines[$id][$lang][$index] : $part['text'];
                    if (is_array($line)) {
                        $line = self::assemble($retried, "{$id}|{$lang}|{$index}", count(self::chunks($line['plain'])), $line['plain']);
                        // Retraduite sans balises : le service ne doit pas en ajouter (il en invente parfois : <a>, </p>).
                        $line = $line === null ? null : trim(strip_tags($line));
                    }
                    if (! is_string($line)) {
                        $result = null;
                        break;
                    }
                    $result .= $line;
                }

                $translations[$id][$lang] = $result !== null && self::keepsPlaceholders($text['text'], $result)
                    ? RichText::withAlignment(strtr(trim($result), $kept[$id]['passages']), $kept[$id]['alignment'])
                    : null;
            }
        }

        return $translations;
    }

    /**
     * Remplace chaque passage « ne pas traduire » par un repère ({np_a}, {np_b}...), noté dans `$passages`.
     *
     * @param  array<string, string>  $passages  repère => passage d'origine
     */
    private static function protect(string $text, array &$passages): string
    {
        $open = '<span translate="no">';
        $result = '';
        $offset = 0;

        while (($start = strpos($text, $open, $offset)) !== false) {
            // La fin du passage : le </span> qui ferme ce <span>, même s'il en contient d'autres (une couleur).
            $depth = 0;
            $end = null;
            preg_match_all('#<span\b[^>]*>|</span>#', $text, $tags, PREG_OFFSET_CAPTURE, $start);
            foreach ($tags[0] as [$tag, $position]) {
                $depth += $tag === '</span>' ? -1 : 1;
                if ($depth === 0) {
                    $end = $position + strlen($tag);
                    break;
                }
            }
            if ($end === null) {
                break;
            }

            $token = self::token(count($passages));
            $passages[$token] = substr($text, $start, $end - $start);
            $result .= substr($text, $offset, $start - $offset).$token;
            $offset = $end;
        }

        return $result.substr($text, $offset);
    }

    /**
     * Remplace chaque mot jamais traduit (mot entier, avec ses majuscules) par un repère, hors des balises et des repères.
     *
     * @param  list<string>  $words
     * @param  array<string, string>  $passages  repère => mot d'origine
     */
    private static function protectWords(string $text, array $words, array &$passages): string
    {
        if ($words === []) {
            return $text;
        }

        $pattern = '/(?<![\p{L}\p{N}_{])(?:'.implode('|', array_map(fn (string $word): string => preg_quote($word, '/'), $words)).')(?![\p{L}\p{N}_}])/u';
        $pieces = preg_split('/(<[^>]*>|\{[a-z_0-9]+\})/', $text, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [$text];

        foreach ($pieces as $index => $piece) {
            if ($index % 2 === 0) {
                $pieces[$index] = preg_replace_callback($pattern, function (array $match) use (&$passages): string {
                    $token = self::token(count($passages));
                    $passages[$token] = $match[0];

                    return $token;
                }, $piece) ?? $piece;
            }
        }

        return implode('', $pieces);
    }

    /** Le repère n° `$number` : {np_a}, {np_b}... {np_z}, {np_a1}... */
    private static function token(int $number): string
    {
        return '{np_'.chr(97 + $number % 26).($number >= 26 ? intdiv($number, 26) : '').'}';
    }

    /**
     * Les lignes du texte et leurs séparateurs (<br>, retours à la ligne, espaces autour), dans l'ordre.
     *
     * @return list<array{text: string, translate: bool}>
     */
    private static function parts(string $text): array
    {
        $parts = [];

        foreach (preg_split('/(\s*(?:<br\s*\/?>|\R)\s*)/iu', $text, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY) ?: [] as $piece) {
            preg_match('/^(\s*)(.*?)(\s*)$/su', $piece, $match);
            if ($match[1] !== '') {
                $parts[] = ['text' => $match[1], 'translate' => false];
            }
            if ($match[2] !== '') {
                $parts[] = ['text' => $match[2], 'translate' => preg_match('/\p{L}/u', strip_tags($match[2])) === 1];
            }
            if ($match[3] !== '') {
                $parts[] = ['text' => $match[3], 'translate' => false];
            }
        }

        return $parts;
    }

    /**
     * Une ligne découpée en morceaux sous la limite du service : par phrases, et une phrase trop longue par mots
     * (jamais à l'intérieur d'une balise).
     *
     * @return list<string>
     */
    private static function chunks(string $line): array
    {
        if (strlen($line) <= self::MAX_BYTES) {
            return [$line];
        }

        $pieces = [];
        foreach (preg_split('/(?<=[.!?…])\s+(?![^<]*>)/u', $line) ?: [$line] as $sentence) {
            array_push($pieces, ...(strlen($sentence) > self::MAX_BYTES ? preg_split('/\s+(?![^<]*>)/u', $sentence) ?: [$sentence] : [$sentence]));
        }

        $chunks = [];
        $current = '';
        foreach ($pieces as $piece) {
            $candidate = $current === '' ? $piece : "{$current} {$piece}";
            if ($current !== '' && strlen($candidate) > self::MAX_BYTES) {
                $chunks[] = $current;
                $current = $piece;
            } else {
                $current = $candidate;
            }
        }

        return [...$chunks, $current];
    }

    /**
     * Les morceaux traduits d'une ligne remis bout à bout, ou null s'il en manque un.
     *
     * @param  array<string, string|null>  $results
     */
    private static function assemble(array $results, string $prefix, int $count, string $source): ?string
    {
        $pieces = [];
        for ($chunk = 0; $chunk < $count; $chunk++) {
            $piece = $results["{$prefix}|{$chunk}"] ?? null;
            if ($piece === null) {
                return null;
            }
            $pieces[] = self::clean(trim($piece), $source);
        }

        return implode(' ', $pieces);
    }

    /**
     * Les entités ajoutées par le service (&nbsp;, &#39;...) deviennent des caractères, sauf si le français en contient.
     */
    private static function clean(string $text, string $source): string
    {
        $text = str_replace(['&nbsp;', '&#160;'], "\u{00A0}", $text);

        return str_contains($source, '&') ? $text : html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    /**
     * La traduction avec les balises exactes du français (le service peut les réécrire : espaces, guillemets), ou
     * false si elle n'a pas les mêmes balises.
     */
    private static function withSourceTags(string $source, string $translation): string|false
    {
        $normalize = fn (string $tag): string => strtolower(preg_replace('/[\s"\']+/', '', $tag) ?? $tag);
        preg_match_all(self::TAG, $source, $sourceTags);
        preg_match_all(self::TAG, $translation, $translatedTags);

        $expected = array_map($normalize, $sourceTags[0]);
        $found = array_map($normalize, $translatedTags[0]);
        sort($expected);
        sort($found);
        if ($expected !== $found) {
            return false;
        }

        $originals = array_combine(array_map($normalize, $sourceTags[0]), $sourceTags[0]);

        return preg_replace_callback(self::TAG, fn (array $tag): string => $originals[$normalize($tag[0])], $translation) ?? $translation;
    }

    private static function keepsPlaceholders(string $source, string $translation): bool
    {
        preg_match_all(self::PLACEHOLDER, $source, $expected);
        preg_match_all(self::PLACEHOLDER, $translation, $found);
        sort($expected[0]);
        sort($found[0]);

        return $expected[0] === $found[0];
    }
}
