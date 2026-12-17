<?php

namespace App\Support\Admin;

use Dom\Element;
use Dom\HTMLDocument;
use Dom\Node;
use Dom\Text;

/**
 * La mise en forme des textes modifiés depuis l'admin (barre de style : gras, italique, couleur, « ne pas traduire »,
 * lien, alignement). Les textes sont rangés en HTML, comme ceux d'origine, mais seules ces balises sont gardées :
 *
 *  - <strong>, <em>, <br> ;
 *  - <span class="highlight"> : l'encadré doré du site (pages Nous et Capitaine) ;
 *  - <span style="color:#…"> : une couleur de la palette COLORS (rien d'autre ne passe) ;
 *  - <span translate="no"> : un passage à ne pas traduire (nom propre...), laissé tel quel par la traduction automatique ;
 *  - <a href="…"> : une page du site, une adresse web (https), une adresse e-mail ou un téléphone ;
 *  - l'alignement de tout le texte : <span style="display:block;text-align:…"> autour du texte.
 *
 * Tout le reste (autres balises, attributs, scripts) est retiré : un texte ne peut pas abîmer la page.
 * La même liste est dans front/admin/js/components/rich.js (l'éditeur).
 */
final class RichText
{
    /**
     * Les couleurs proposées : d'abord celles du site (front/Css), puis d'autres.
     *
     * @var array<string, array{label: string, hex: string, group: string}>
     */
    public const array COLORS = [
        'dore' => ['label' => 'Doré', 'hex' => '#d9a441', 'group' => 'site'],
        'vert' => ['label' => 'Vert', 'hex' => '#4ade80', 'group' => 'site'],
        'vert-clair' => ['label' => 'Vert clair', 'hex' => '#86efac', 'group' => 'site'],
        'turquoise' => ['label' => 'Turquoise', 'hex' => '#34d399', 'group' => 'site'],
        'vert-fonce' => ['label' => 'Vert foncé', 'hex' => '#1f5e4a', 'group' => 'site'],
        'gris' => ['label' => 'Gris', 'hex' => '#6b8d7d', 'group' => 'site'],
        'creme' => ['label' => 'Crème', 'hex' => '#f0f7f3', 'group' => 'site'],
        'blanc' => ['label' => 'Blanc', 'hex' => '#ffffff', 'group' => 'site'],
        'noir' => ['label' => 'Noir', 'hex' => '#0a1a15', 'group' => 'site'],
        'rouge' => ['label' => 'Rouge', 'hex' => '#ef4444', 'group' => 'autre'],
        'orange' => ['label' => 'Orange', 'hex' => '#f97316', 'group' => 'autre'],
        'jaune' => ['label' => 'Jaune', 'hex' => '#facc15', 'group' => 'autre'],
        'rose' => ['label' => 'Rose', 'hex' => '#ec4899', 'group' => 'autre'],
        'violet' => ['label' => 'Violet', 'hex' => '#a78bfa', 'group' => 'autre'],
        'bleu' => ['label' => 'Bleu', 'hex' => '#3b82f6', 'group' => 'autre'],
        'ciel' => ['label' => 'Bleu ciel', 'hex' => '#38bdf8', 'group' => 'autre'],
    ];

    /** Les alignements possibles (sinon : l'alignement habituel de la page). */
    public const array ALIGNMENTS = ['left', 'center', 'right', 'justify'];

    /** Les pages du site vers lesquelles un lien peut mener. */
    public const array PAGES = ['Accueil', 'Nous', 'Circuits', 'Produits', 'Capitaine', 'Contact'];

    /** Les éléments retirés avec tout leur contenu. */
    private const array DROPPED = ['script', 'style', 'template', 'iframe', 'object', 'embed', 'noscript', 'svg', 'math', 'head', 'title', 'meta', 'link', 'textarea', 'select', 'button', 'input'];

    private const string ALIGN_PATTERN = '#^<span style="display:block;text-align:(left|center|right|justify)">(.*)</span>$#s';

    /**
     * Le texte avec seulement la mise en forme permise, écrite toujours de la même façon. `$links` : false pour un texte
     * affiché dans un lien ou un bouton (un lien ne peut pas en contenir un autre) : les liens deviennent du texte.
     */
    public static function clean(?string $html, bool $links = true): ?string
    {
        if ($html === null || trim($html) === '') {
            return $html === null ? null : '';
        }

        $document = HTMLDocument::createFromString('<!DOCTYPE html><html><body>'.$html.'</body></html>', LIBXML_NOERROR);
        $nodes = iterator_to_array($document->body->childNodes);
        $alignment = null;

        $meaningful = array_values(array_filter($nodes, fn (Node $node): bool => ! ($node instanceof Text && trim($node->textContent) === '')));
        if (count($meaningful) === 1 && $meaningful[0] instanceof Element && ($alignment = self::wrapperAlignment($meaningful[0])) !== null) {
            $nodes = iterator_to_array($meaningful[0]->childNodes);
        }

        $inner = trim(self::nodes($nodes, $links));

        return self::withAlignment($inner, $alignment);
    }

    /** Deux textes identiques une fois nettoyés (même texte, même mise en forme) ? */
    public static function sameContent(?string $first, ?string $second): bool
    {
        return (self::clean($first) ?? '') === (self::clean($second) ?? '');
    }

    /** L'alignement choisi pour tout le texte, ou null (alignement habituel de la page). */
    public static function alignment(?string $html): ?string
    {
        return $html !== null && preg_match(self::ALIGN_PATTERN, $html, $match) ? $match[1] : null;
    }

    public static function withoutAlignment(?string $html): ?string
    {
        return $html !== null && preg_match(self::ALIGN_PATTERN, $html, $match) ? $match[2] : $html;
    }

    public static function withAlignment(?string $html, ?string $alignment): ?string
    {
        $html = self::withoutAlignment($html);

        if ($html === null || $html === '' || $alignment === null || ! in_array($alignment, self::ALIGNMENTS, true)) {
            return $html;
        }

        return '<span style="display:block;text-align:'.$alignment.'">'.$html.'</span>';
    }

    /** Le texte sans aucune balise (résumés, recherche). */
    public static function plain(?string $html): string
    {
        return trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags(str_replace(['<br>', '<br/>', '<br />'], ' ', (string) $html)), ENT_QUOTES | ENT_HTML5, 'UTF-8')) ?? '');
    }

    /**
     * @param  iterable<Node>  $nodes
     */
    private static function nodes(iterable $nodes, bool $links): string
    {
        $html = '';

        foreach ($nodes as $node) {
            if ($node instanceof Text) {
                $html .= htmlspecialchars($node->textContent, ENT_NOQUOTES | ENT_SUBSTITUTE, 'UTF-8');
            } elseif ($node instanceof Element) {
                // Un bloc (paragraphe collé depuis ailleurs) commence une nouvelle ligne.
                if (in_array(strtolower($node->localName), ['div', 'p'], true) && $html !== '' && ! str_ends_with($html, '<br>')) {
                    $html .= '<br>';
                }
                $html .= self::element($node, $links);
            }
        }

        return $html;
    }

    private static function element(Element $element, bool $links): string
    {
        $tag = strtolower($element->localName);

        if ($tag === 'br') {
            return '<br>';
        }

        if (in_array($tag, self::DROPPED, true)) {
            return '';
        }

        $inner = self::nodes($element->childNodes, $links);

        if (trim(str_replace('<br>', '', $inner)) === '') {
            return $inner;
        }

        return match ($tag) {
            'strong', 'b' => "<strong>{$inner}</strong>",
            'em', 'i' => "<em>{$inner}</em>",
            'a' => self::link($element, $inner, $links),
            'span', 'font' => self::span($element, $inner),
            default => $inner,
        };
    }

    /** Un <span> (ou <font>) : l'encadré doré, une couleur de la palette, « ne pas traduire » ; le reste est retiré. */
    private static function span(Element $element, string $inner): string
    {
        $style = self::style($element);
        $color = self::paletteColor($element->getAttribute('color') ?? $style['color'] ?? null);

        if ($color !== null) {
            $inner = '<span style="color:'.$color.'">'.$inner.'</span>';
        }

        if (in_array('highlight', preg_split('/\s+/', (string) $element->getAttribute('class')) ?: [], true)) {
            $inner = '<span class="highlight">'.$inner.'</span>';
        }

        if (strtolower((string) $element->getAttribute('translate')) === 'no') {
            $inner = '<span translate="no">'.$inner.'</span>';
        }

        return $inner;
    }

    private static function link(Element $element, string $inner, bool $links): string
    {
        $href = self::safeHref((string) $element->getAttribute('href'));

        if (! $links || $href === null) {
            return $inner;
        }

        $external = str_starts_with($href, 'http');

        return '<a href="'.htmlspecialchars($href, ENT_QUOTES, 'UTF-8').'"'.($external ? ' target="_blank" rel="noopener"' : '').' style="text-decoration:underline">'.$inner.'</a>';
    }

    /** Une adresse de lien permise, écrite proprement, ou null. */
    public static function safeHref(string $href): ?string
    {
        $href = trim($href);
        $pages = implode('|', self::PAGES);

        return match (true) {
            (bool) preg_match('#^('.$pages.')\.html(\#[\w-]+)?$#', $href) => $href,
            (bool) preg_match('#^https?://[^\s<>"\']+$#i', $href) && filter_var($href, FILTER_VALIDATE_URL) !== false => $href,
            (bool) preg_match('#^mailto:[^\s<>"\'@]+@[^\s<>"\'@]+\.[a-z]{2,}$#i', $href) => $href,
            (bool) preg_match('#^tel:\+?[0-9 ().-]{6,20}$#', $href) => $href,
            default => null,
        };
    }

    /** L'alignement d'un <span style="display:block;text-align:…"> qui entoure tout le texte. */
    private static function wrapperAlignment(Element $element): ?string
    {
        if (strtolower($element->localName) !== 'span') {
            return null;
        }

        $style = self::style($element);
        $alignment = $style['text-align'] ?? null;

        return ($style['display'] ?? null) === 'block' && in_array($alignment, self::ALIGNMENTS, true) ? $alignment : null;
    }

    /**
     * @return array<string, string>
     */
    private static function style(Element $element): array
    {
        $style = [];

        foreach (explode(';', (string) $element->getAttribute('style')) as $declaration) {
            [$property, $value] = array_pad(explode(':', $declaration, 2), 2, '');
            if (trim($property) !== '') {
                $style[strtolower(trim($property))] = strtolower(trim($value));
            }
        }

        return $style;
    }

    /** Une couleur (#rrggbb, #rgb ou rgb(r, g, b)) si elle est dans la palette, écrite en #rrggbb ; sinon null. */
    private static function paletteColor(?string $color): ?string
    {
        $color = strtolower(trim((string) $color));

        if (preg_match('/^rgb\(\s*(\d{1,3})\s*,\s*(\d{1,3})\s*,\s*(\d{1,3})\s*\)$/', $color, $rgb)) {
            $color = sprintf('#%02x%02x%02x', min(255, (int) $rgb[1]), min(255, (int) $rgb[2]), min(255, (int) $rgb[3]));
        } elseif (preg_match('/^#([0-9a-f])([0-9a-f])([0-9a-f])$/', $color, $short)) {
            $color = "#{$short[1]}{$short[1]}{$short[2]}{$short[2]}{$short[3]}{$short[3]}";
        }

        return in_array($color, array_column(self::COLORS, 'hex'), true) ? $color : null;
    }
}
