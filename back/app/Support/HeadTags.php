<?php

namespace App\Support;

/**
 * Les balises ajoutées sous la ligne du <title> de chaque page (rien ne change à l'affichage) :
 * - l'icône du site (favicon, logo Mont Passot) ;
 * - sur les pages au curseur décoratif, le réglage du curseur (front/Css/Curseur.css) ;
 * - sur l'Accueil, le réglage pour téléphone (front/Css/Telephone.css) ;
 * - de quoi ouvrir la page plus vite : les polices demandées tout de suite (FONTS) et, sur les pages à écran de
 *   chargement, ce qui est encore invisible demandé après l'ouverture (LATER) ;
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
     * Le réglage de l'Accueil sur téléphone et tablette (la page ne dépasse plus de l'écran).
     * « ?v= » à augmenter quand le fichier change, comme pour le curseur.
     */
    public const string PHONE = '<link rel="stylesheet" href="Css/Telephone.css?v=1">'."\n";

    /** Les polices du site : la même adresse que le @import en tête de chaque feuille de style de front/Css. */
    public const string FONTS_URL = 'https://fonts.googleapis.com/css2?family=Bebas+Neue&family=Bitcount+Prop+Single:wght@100..900&family=Google+Sans:ital,opsz,wght@0,17..18,400..700;1,17..18,400..700&family=IBM+Plex+Mono:ital,wght@0,100;0,200;0,300;0,400;0,500;0,600;0,700;1,100;1,200;1,300;1,400;1,500;1,600;1,700&family=MonteCarlo&family=Mystery+Quest&family=Playwrite+DE+SAS:wght@100..400&family=Quicksand:wght@300..700&family=Roboto+Condensed:ital,wght@0,100..900;1,100..900&family=Saira+Stencil:ital,wght@0,100..900;1,100..900&display=swap';

    /**
     * Ce qu'on ne voit pas à l'arrivée attend que la page soit ouverte : les photos de fond (diapositives suivantes,
     * bandeaux du bas de page), la vidéo YouTube et la carte Google. Une <iframe loading="lazy"> cachée n'est pas
     * demandée ; visible, elle retarderait l'écran de chargement. Cet écran couvre la page pendant ce temps : rien ne
     * change à l'œil.
     */
    public const string LATER = '<style>html:not(.page-ouverte) :is(.hero-slide:not(.active),.cta,.cta-about,.cta-products,.quote-section)'
        .'{background-image:none!important}html:not(.page-ouverte) iframe[loading=lazy]{display:none!important}</style>'."\n"
        .'<script>addEventListener("load",function(){document.documentElement.classList.add("page-ouverte")})</script>'."\n";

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

        $phone = str_contains($html, 'href="Css/Accueil.css"') ? self::PHONE : '';

        $later = str_contains($html, 'id="loader"') ? self::LATER : '';

        return substr_replace($html, self::ICONS.self::fonts().$cursor.$phone.$later.self::tags($html, $pageUrl, $imageUrl), $lineEnd + 1, 0);
    }

    /**
     * Demande les polices dès l'ouverture : sinon le navigateur ne les découvre qu'après avoir lu la feuille de style.
     */
    public static function fonts(): string
    {
        return '<link rel="preload" as="style" href="'.e(self::FONTS_URL).'">'."\n";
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
