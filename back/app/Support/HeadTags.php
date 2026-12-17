<?php

namespace App\Support;

/**
 * Les balises ajoutées sous la ligne du <title> de chaque page (rien ne change à l'affichage) :
 * - l'icône du site (favicon, logo Mont Passot) ;
 * - sur les pages au curseur décoratif, le réglage du curseur (front/Css/Curseur.css) ;
 * - celles lues par Facebook, WhatsApp, LinkedIn ou X quand on partage une page : titre, description,
 *   adresse et image d'aperçu. Le titre et la description sont repris de la page elle-même (<title> et
 *   <meta name="description">) ; l'image est celle du haut de la page, y compris quand l'admin l'a changée.
 */
class HeadTags
{
    /**
     * L'icône du site. Le « ?v= » change l'adresse : à augmenter quand le favicon change, sinon les navigateurs
     * gardent l'ancien en mémoire (les icônes sont gardées un an, voir public/.htaccess).
     */
    public const string ICONS = '<link rel="icon" href="/favicon.ico?v=2" sizes="any">'."\n"
        .'<link rel="apple-touch-icon" href="/apple-touch-icon.png?v=2">'."\n";

    /**
     * Le réglage du curseur (flèche de la souris visible, petit cercle vert sans retard), pour les pages
     * qui ont le curseur décoratif. « ?v= » à augmenter quand le fichier change (les CSS sont gardés un mois).
     */
    public const string CURSOR = '<link rel="stylesheet" href="Css/Curseur.css?v=1">'."\n";

    /**
     * L'image d'aperçu de chaque page : [page des images, clé de l'image], une grande photo (Facebook refuse les
     * images de moins de 200 px). Capitaine prend la vue du Mont Passot (son portrait est trop petit) ;
     * la page carte et Contact (photo du haut trop petite aussi) reprennent celle de l'Accueil.
     *
     * @var array<string, array{0: string, 1: string}>
     */
    public const array IMAGES = [
        'index' => ['accueil', 'hero_1'],
        'accueil' => ['accueil', 'hero_1'],
        'nous' => ['nous', 'mission_1'],
        'circuits' => ['circuits', 'hero'],
        'produits' => ['produits', 'hero_1'],
        'capitaine' => ['capitaine', 'quote'],
        'contact' => ['accueil', 'hero_1'],
    ];

    /**
     * @param  string  $pageUrl  l'adresse complète de la page
     * @param  string  $imageUrl  l'adresse complète de l'image d'aperçu
     */
    public static function insert(string $html, string $pageUrl, string $imageUrl): string
    {
        $titleEnd = strpos($html, '</title>');
        $lineEnd = $titleEnd === false ? false : strpos($html, "\n", $titleEnd);

        if ($lineEnd === false) {
            return $html;
        }

        $cursor = str_contains($html, 'id="cursorDot"') ? self::CURSOR : '';

        return substr_replace($html, self::ICONS.$cursor.self::tags($html, $pageUrl, $imageUrl), $lineEnd + 1, 0);
    }

    /**
     * L'adresse complète d'une image : celles de front/ (« Follio/Img/... ») sont rattachées à l'adresse du site.
     */
    public static function absoluteUrl(string $src): string
    {
        if (preg_match('~^https?://~i', $src) === 1) {
            return $src;
        }

        $path = implode('/', array_map(rawurlencode(...), explode('/', ltrim($src, './'))));

        return rtrim((string) config('app.url'), '/').'/'.$path;
    }

    private static function tags(string $html, string $pageUrl, string $imageUrl): string
    {
        $properties = [
            'og:type' => 'website',
            'og:site_name' => 'Mont Passot',
            'og:locale' => 'fr_FR',
            'og:title' => self::firstMatch('~<title>(.*?)</title>~s', $html),
            'og:description' => self::firstMatch('~<meta name="description" content="([^"]*)"~', $html),
            'og:url' => $pageUrl,
            'og:image' => $imageUrl,
        ];

        $tags = '';
        foreach ($properties as $property => $value) {
            if ($value !== '') {
                $tags .= '<meta property="'.$property.'" content="'.e($value).'">'."\n";
            }
        }

        return $tags.'<meta name="twitter:card" content="summary_large_image">'."\n";
    }

    /** Le texte trouvé dans la page, sans ses entités HTML (il est réencodé à l'écriture). */
    private static function firstMatch(string $pattern, string $html): string
    {
        if (preg_match($pattern, $html, $match) !== 1) {
            return '';
        }

        return trim(html_entity_decode($match[1], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }
}
