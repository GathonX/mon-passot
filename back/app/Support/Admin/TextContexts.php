<?php

namespace App\Support\Admin;

use Dom\Element;
use Dom\HTMLDocument;
use Dom\Node;
use Dom\Text;

/**
 * Où chaque texte est placé dans les pages (front/*.html), pour savoir quelle mise en forme il peut recevoir :
 *
 *  - RICH : affiché comme du HTML ({!! $t('clé') !!}) : toute la barre de style ;
 *  - NO_LINK : affiché dans un lien ou un bouton : tout sauf les liens (un lien ne peut pas en contenir un autre) ;
 *  - PLAIN : affiché comme du texte ({{ $t('clé') }}), dans un attribut, ou animé lettre par lettre (.shimmer) : pas de
 *    mise en forme. Un texte qu'aucune page n'affiche ainsi (utilisé seulement par le JavaScript) est aussi PLAIN.
 *
 * Les clés écrites avec une variable ($t("circuit{$n}_title")) valent pour tous les numéros.
 */
final class TextContexts
{
    public const string RICH = 'rich';

    public const string NO_LINK = 'nolink';

    public const string PLAIN = 'plain';

    private const array ORDER = [self::RICH => 0, self::NO_LINK => 1, self::PLAIN => 2];

    private const string RAW = '/\{!!\s*\$t\(([\'"])(.+?)\1\)\s*!!\}/';

    private const string ESCAPED = '/\{\{\s*\$t\(([\'"])(.+?)\1\)\s*\}\}/';

    /** @var array<string, string>|null  motif de clé => format */
    private static ?array $patterns = null;

    public static function format(string $key): string
    {
        $format = null;

        foreach (self::patterns() as $pattern => $found) {
            if (preg_match($pattern, $key) === 1 && ($format === null || self::ORDER[$found] > self::ORDER[$format])) {
                $format = $found;
            }
        }

        return $format ?? self::PLAIN;
    }

    /**
     * @return array<string, string>
     */
    private static function patterns(): array
    {
        if (self::$patterns !== null) {
            return self::$patterns;
        }

        $patterns = [];
        $add = function (string $key, string $format) use (&$patterns): void {
            $pattern = '/^'.preg_replace('/\\\\\{\\\\\$[^}]+\\\\\}/', '\d+', preg_quote($key, '/')).'$/';
            if (! isset($patterns[$pattern]) || self::ORDER[$format] > self::ORDER[$patterns[$pattern]]) {
                $patterns[$pattern] = $format;
            }
        };

        foreach (glob(base_path('../front/*.html')) ?: [] as $file) {
            $document = HTMLDocument::createFromString((string) file_get_contents($file), LIBXML_NOERROR);
            self::walk($document->documentElement, $add);
        }

        return self::$patterns = $patterns;
    }

    /**
     * @param  callable(string, string): void  $add
     */
    private static function walk(Node $node, callable $add): void
    {
        foreach ($node->childNodes as $child) {
            if ($child instanceof Text) {
                $text = $child->textContent;
                preg_match_all(self::ESCAPED, $text, $escaped);
                foreach ($escaped[2] as $key) {
                    $add($key, self::PLAIN);
                }
                preg_match_all(self::RAW, $text, $raw);
                foreach ($raw[2] as $key) {
                    $add($key, self::contextOf($child));
                }
            } elseif ($child instanceof Element) {
                foreach ($child->attributes as $attribute) {
                    preg_match_all('/\$t\(([\'"])(.+?)\1\)/', $attribute->value, $inAttribute);
                    foreach ($inAttribute[2] as $key) {
                        $add($key, self::PLAIN);
                    }
                }
                self::walk($child, $add);
            }
        }
    }

    /** Le format permis à cet endroit de la page. */
    private static function contextOf(Node $node): string
    {
        $format = self::RICH;

        for ($parent = $node->parentNode; $parent instanceof Element; $parent = $parent->parentNode) {
            $tag = strtolower($parent->localName);
            $classes = preg_split('/\s+/', (string) $parent->getAttribute('class')) ?: [];

            if (in_array($tag, ['title', 'option', 'textarea', 'script', 'style'], true) || in_array('shimmer', $classes, true)) {
                return self::PLAIN;
            }

            if (in_array($tag, ['a', 'button'], true)) {
                $format = self::NO_LINK;
            }
        }

        return $format;
    }
}
