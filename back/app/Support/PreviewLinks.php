<?php

namespace App\Support;

use App\Http\Controllers\PageController;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\URL;

/**
 * Les liens d'aperçu : chaque page du site avec les brouillons appliqués (voir PageController), par une adresse signée
 * valable un temps limité.
 */
class PreviewLinks
{
    /** Durée de validité d'un lien d'aperçu, en minutes. */
    public const int MINUTES = 30;

    /**
     * @param  int|null  $expires  la fin de validité (horodatage) ; par défaut dans MINUTES minutes
     * @return array<string, string> page (« Accueil ») => adresse de son aperçu
     */
    public static function all(?int $expires = null): array
    {
        $end = $expires === null ? now()->addMinutes(self::MINUTES) : Date::createFromTimestamp($expires);

        $links = [];
        foreach (array_keys(PageController::PAGES) as $page) {
            $links[$page] = URL::temporarySignedRoute('page', $end, ['page' => $page, 'apercu' => 1], absolute: false);
        }

        return $links;
    }

    /**
     * Le script des pages d'aperçu : un lien vers une autre page du site (menu, pied de page, texte) ouvre aussi son
     * aperçu. Sans lui, un clic faisait sortir de l'aperçu sans prévenir, et on revoyait l'ancien contenu.
     *
     * @param  int  $expires  la fin de validité de l'aperçu ouvert : suivre un lien ne la repousse pas
     */
    public static function script(int $expires): string
    {
        $links = json_encode(self::all($expires), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_UNESCAPED_SLASHES);

        return '<script>(function(){var links='.$links.';function follow(event){'
            .'var a=event.target.closest&&event.target.closest("a[href]");if(!a||a.origin!==location.origin||a.search)return;'
            .'var page=a.pathname==="/"?"index":(a.pathname.match(/^\\/([A-Za-z]+)\\.html$/)||[])[1];'
            .'if(!links[page]||(a.pathname===location.pathname&&a.hash))return;a.href=links[page]+a.hash}'
            .'["pointerdown","click"].forEach(function(type){document.addEventListener(type,follow,true)})})();</script>';
    }
}
