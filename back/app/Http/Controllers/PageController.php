<?php

namespace App\Http\Controllers;

use App\Models\Setting;
use App\Support\AdminButton;
use App\Support\HeadTags;
use App\Support\LanguageMemory;
use App\Support\PageImages;
use App\Support\PageLists;
use App\Support\PageTexts;
use App\Support\PreviewLinks;
use App\Support\Visits;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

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

    /** Le texte du bandeau ajouté en bas des pages d'aperçu. */
    private const string PREVIEW_BANNER = '<div style="position:fixed;left:50%;bottom:16px;transform:translateX(-50%);z-index:2147483647;'
        .'padding:8px 18px;border-radius:999px;background:#d9a441;color:#0d1f1a;font:700 13px/1.4 Quicksand,Arial,sans-serif;'
        .'box-shadow:0 8px 24px rgba(0,0,0,.3);pointer-events:none">Aperçu — modifications pas encore publiées</div>';

    public function home(Request $request): Response
    {
        return $this->render($request, self::PAGES['index']);
    }

    public function show(Request $request, string $page): Response
    {
        abort_unless(isset(self::PAGES[$page]), 404);

        return $this->render($request, self::PAGES[$page]);
    }

    /**
     * La page avec ses textes : $t('clé') pour le HTML, $translations pour son menu des langues ;
     * ses images : $img('clé') et $alt('clé'), $imageStyles pour les fonds définis dans sa feuille de style ;
     * $site pour les coordonnées (téléphone, e-mail, réseaux sociaux) ; et ses listes (voir PageLists),
     * dont les textes traduits rejoignent ceux de la page.
     * Les textes d'une page sont rangés sous le nom de son fichier en minuscules (config/page_texts/accueil.php...).
     */
    private function render(Request $request, string $file): Response
    {
        $preview = $this->isPreview($request);
        $page = strtolower($file);
        $site = $preview ? Setting::current()->withDraft() : Setting::current();
        $lists = PageLists::forPage($page, $preview);
        $texts = PageTexts::forPage($page, ['{email}' => (string) $site->email], $preview)->with($lists->texts());
        $images = PageImages::forPage($page, $preview);

        $html = view($file, [
            't' => $texts->html(...),
            'translations' => $texts->dictionary(),
            'img' => $images->src(...),
            'alt' => $images->alt(...),
            'imageStyles' => $images->styles(),
            'site' => $site,
            ...$lists->variables(),
        ])->render();

        [$sharePage, $shareKey] = HeadTags::IMAGES[$page];
        $shareImages = $sharePage === $page ? $images : PageImages::forPage($sharePage, $preview);
        $html = HeadTags::insert($html, $this->pageUrl($file), HeadTags::absoluteUrl($shareImages->src($shareKey)));
        $html = str_replace('</body>', LanguageMemory::SCRIPT.'</body>', $html);

        if (! $preview) {
            $address = (string) array_search($file, self::PAGES, true);

            return response(str_replace('</body>', Visits::script($address).AdminButton::script($address).'</body>', $html));
        }

        return response(str_replace('</body>', self::PREVIEW_BANNER.PreviewLinks::script($request->integer('expires')).'</body>', $html))
            ->header('Cache-Control', 'no-store')
            ->header('X-Robots-Tag', 'noindex, nofollow');
    }

    /**
     * La liste des pages pour les moteurs de recherche (indiquée dans robots.txt).
     */
    public function sitemap(): Response
    {
        $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n"
            .'<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'."\n";

        foreach (self::PAGES as $file) {
            $xml .= '  <url><loc>'.e($this->pageUrl($file)).'</loc></url>'."\n";
        }

        return response($xml.'</urlset>'."\n")->header('Content-Type', 'application/xml; charset=UTF-8');
    }

    /** L'adresse complète d'une page : la page carte (index) est l'accueil du domaine. */
    private function pageUrl(string $file): string
    {
        $address = array_search($file, self::PAGES, true);
        $base = rtrim((string) config('app.url'), '/');

        return $address === 'index' ? $base.'/' : "{$base}/{$address}.html";
    }

    /**
     * Aperçu des brouillons : un lien signé donné par l'admin (voir Admin\PreviewController), valable un temps limité.
     */
    private function isPreview(Request $request): bool
    {
        if (! $request->has('apercu')) {
            return false;
        }

        abort_unless($request->hasValidRelativeSignature(), 403, 'Ce lien d\'aperçu a expiré : rouvrez l\'aperçu depuis l\'administration.');

        return true;
    }
}
