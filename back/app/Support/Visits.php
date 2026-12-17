<?php

namespace App\Support;

use DateTimeZone;
use Throwable;

/**
 * Le comptage des visites du site public (écran « Visites du site » de l'admin), sans aucune donnée personnelle : voir
 * Api\VisitController. La page envoie elle-même sa visite avec le petit script SCRIPT (rien ne change à l'affichage).
 */
final class Visits
{
    /** Les jours sont ceux de Madagascar. */
    public const string TIMEZONE = 'Indian/Antananarivo';

    /** Les visites plus anciennes sont effacées. */
    public const int KEEP_DAYS = 730;

    /** Les pages du site, comme l'admin les nomme (clés : PageController::PAGES). */
    public const array PAGES = [
        'index' => 'Page d\'entrée (carte)',
        'Accueil' => 'Accueil',
        'Nous' => 'Nous',
        'Circuits' => 'Circuits',
        'Produits' => 'Produits',
        'Capitaine' => 'Capitaine',
        'Contact' => 'Contact',
    ];

    /** Les langues de l'appareil du visiteur : celles du site, puis « autre ». */
    public const array LANGUAGES = [
        'fr' => 'Français',
        'en' => 'Anglais',
        'pl' => 'Polonais',
        'it' => 'Italien',
        'de' => 'Allemand',
        'other' => 'Autre langue',
    ];

    /** Les noms des pays (code à 2 lettres) ; un pays absent de la liste est montré avec son code. */
    public const array COUNTRIES = [
        'MG' => 'Madagascar', 'RE' => 'La Réunion', 'YT' => 'Mayotte', 'MU' => 'Maurice', 'SC' => 'Seychelles', 'KM' => 'Comores',
        'FR' => 'France', 'BE' => 'Belgique', 'CH' => 'Suisse', 'LU' => 'Luxembourg', 'MC' => 'Monaco', 'IT' => 'Italie',
        'PL' => 'Pologne', 'DE' => 'Allemagne', 'AT' => 'Autriche', 'NL' => 'Pays-Bas', 'ES' => 'Espagne', 'PT' => 'Portugal',
        'GB' => 'Royaume-Uni', 'IE' => 'Irlande', 'CZ' => 'Tchéquie', 'SK' => 'Slovaquie', 'HU' => 'Hongrie', 'RO' => 'Roumanie',
        'BG' => 'Bulgarie', 'GR' => 'Grèce', 'HR' => 'Croatie', 'SI' => 'Slovénie', 'SE' => 'Suède', 'NO' => 'Norvège',
        'DK' => 'Danemark', 'FI' => 'Finlande', 'EE' => 'Estonie', 'LV' => 'Lettonie', 'LT' => 'Lituanie', 'UA' => 'Ukraine',
        'RU' => 'Russie', 'TR' => 'Turquie', 'IL' => 'Israël', 'AE' => 'Émirats arabes unis', 'SA' => 'Arabie saoudite', 'QA' => 'Qatar',
        'ZA' => 'Afrique du Sud', 'KE' => 'Kenya', 'TZ' => 'Tanzanie', 'MZ' => 'Mozambique', 'ET' => 'Éthiopie', 'MA' => 'Maroc',
        'TN' => 'Tunisie', 'DZ' => 'Algérie', 'EG' => 'Égypte', 'SN' => 'Sénégal', 'CI' => 'Côte d\'Ivoire', 'CM' => 'Cameroun',
        'CD' => 'RD Congo', 'NG' => 'Nigeria', 'US' => 'États-Unis', 'CA' => 'Canada', 'MX' => 'Mexique', 'BR' => 'Brésil',
        'AR' => 'Argentine', 'CN' => 'Chine', 'JP' => 'Japon', 'KR' => 'Corée du Sud', 'IN' => 'Inde', 'TH' => 'Thaïlande',
        'SG' => 'Singapour', 'AU' => 'Australie', 'NZ' => 'Nouvelle-Zélande',
    ];

    /**
     * Le petit script ajouté en bas des pages publiées : il envoie la page vue au serveur. Jamais envoyé : l'aperçu (le script
     * n'y est pas), l'administrateur connecté sur cet appareil, un navigateur piloté par un robot.
     */
    public static function script(string $page): string
    {
        $data = json_encode($page, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP);

        return '<script>(function(){try{if(navigator.webdriver||localStorage.getItem("passot-admin-token"))return;'
            .'fetch("/api/visits",{method:"POST",keepalive:true,headers:{"Content-Type":"application/json","Accept":"application/json"},'
            .'body:JSON.stringify({page:'.$data.',referrer:document.referrer,lang:navigator.language||"",'
            .'tz:Intl.DateTimeFormat().resolvedOptions().timeZone||""})}).catch(function(){})}catch(e){}})();</script>';
    }

    /** Le pays d'un fuseau horaire (« Europe/Paris » => « FR »), ou null. */
    public static function countryOf(string $timezone): ?string
    {
        if ($timezone === '' || ! in_array($timezone, DateTimeZone::listIdentifiers(), true)) {
            return null;
        }

        try {
            $code = (new DateTimeZone($timezone))->getLocation()['country_code'] ?? null;
        } catch (Throwable) {
            return null;
        }

        return is_string($code) && preg_match('/^[A-Z]{2}$/', $code) === 1 ? $code : null;
    }

    public static function countryName(?string $code): string
    {
        return $code === null ? 'Pays inconnu' : (self::COUNTRIES[$code] ?? "Autre pays ({$code})");
    }
}
