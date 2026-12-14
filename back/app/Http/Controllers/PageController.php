<?php

namespace App\Http\Controllers;

use Illuminate\Contracts\View\View;

/**
 * Affiche les pages du site public, écrites en HTML dans front/ (voir AppServiceProvider).
 * Les adresses restent celles du site d'origine : /Accueil.html, /Contact.html, etc.
 */
class PageController extends Controller
{
    /** Les pages du site : adresse (sans .html) => fichier dans front/ (sans .html). */
    public const PAGES = [
        'index' => 'index',
        'Accueil' => 'Accueil',
        'Nous' => 'Nous',
        'Circuits' => 'Circuits',
        'Produits' => 'Produits',
        'Capitaine' => 'Capitaine',
        'Contact' => 'Contact',
    ];

    public function home(): View
    {
        return view(self::PAGES['index']);
    }

    public function show(string $page): View
    {
        abort_unless(isset(self::PAGES[$page]), 404);

        return view(self::PAGES[$page]);
    }
}
