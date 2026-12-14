<?php

namespace App\Http\Controllers;

use App\Models\Setting;
use App\Support\PageTexts;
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
        return $this->render(self::PAGES['index']);
    }

    public function show(string $page): View
    {
        abort_unless(isset(self::PAGES[$page]), 404);

        return $this->render(self::PAGES[$page]);
    }

    /**
     * La page avec ses textes : $t('clé') pour le HTML, $translations pour son menu des langues,
     * et $site pour les coordonnées (téléphone, e-mail, réseaux sociaux).
     * Les textes d'une page sont rangés sous le nom de son fichier en minuscules (config/page_texts/accueil.php...).
     */
    private function render(string $file): View
    {
        $site = Setting::current();
        $texts = PageTexts::forPage(strtolower($file), ['{email}' => (string) $site->email]);

        return view($file, [
            't' => $texts->html(...),
            'translations' => $texts->dictionary(),
            'site' => $site,
        ]);
    }
}
