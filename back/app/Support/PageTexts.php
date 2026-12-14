<?php

namespace App\Support;

use App\Models\PageText;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Les textes d'une page du site, dans les 5 langues : ceux de la page et ceux du menu et du
 * pied de page (« commun », partagés par toutes les pages).
 *
 * La page HTML les affiche de deux façons :
 *  - {!! $t('clé') !!} : le texte français, écrit dans le HTML (ce que voit le visiteur à l'ouverture) ;
 *  - @json($translations) : le dictionnaire des 5 langues, utilisé par le menu des langues de la page.
 *
 * Valeurs de la base (table page_texts), sinon texte d'origine (config/page_texts/).
 *
 * Certains textes ne sont pas traduits sur le site d'origine (chiffres, années, adresse de la vidéo,
 * mentions du bas de page) : 'translatable' => false dans leur définition. Ils n'ont qu'une valeur,
 * en français, et restent hors du dictionnaire pour que le menu des langues ne les touche pas.
 *
 * Un texte peut citer les coordonnées du site avec un repère : {email} est remplacé par l'e-mail
 * des coordonnées (table settings), pour rester juste quand l'admin les modifie.
 */
final class PageTexts
{
    /** Langues du site, dans l'ordre du menu des langues. */
    public const array LANGUAGES = ['fr', 'en', 'pl', 'it', 'de'];

    /** Textes partagés par toutes les pages (menu et pied de page). */
    public const string SHARED_PAGE = 'commun';

    /**
     * @param  array<string, array<string, string|null>>  $texts  clé => [langue => texte]
     * @param  array<string, true>  $untranslatable  les clés des textes non traduits
     * @param  array<string, string>  $placeholders  repère => valeur
     */
    private function __construct(
        private readonly array $texts,
        private readonly array $untranslatable,
        private readonly array $placeholders,
    ) {}

    /**
     * @param  array<string, string>  $placeholders  repère => valeur, par exemple ['{email}' => 'montpassot@gmail.com']
     * @param  bool  $preview  aperçu : les brouillons de l'admin appliqués
     */
    public static function forPage(string $page, array $placeholders = [], bool $preview = false): self
    {
        $pages = [self::SHARED_PAGE, $page];
        $texts = [];
        $untranslatable = [];

        foreach ($pages as $source) {
            foreach (self::defaults($source) as $key => $default) {
                $texts[$key] = array_intersect_key($default, array_flip(self::LANGUAGES));

                if (! self::isTranslatable($default)) {
                    $untranslatable[$key] = true;
                }
            }
        }

        $rows = PageText::query()
            ->whereIn('page', $pages)
            ->get()
            ->map(fn (PageText $row): PageText => $preview ? $row->withDraft() : $row)
            ->sortBy(fn (PageText $row): int => $row->page === self::SHARED_PAGE ? 0 : 1);

        foreach ($rows as $row) {
            foreach (self::LANGUAGES as $lang) {
                $texts[$row->key][$lang] = $row->{PageText::column($lang)};
            }
        }

        return new self($texts, $untranslatable, $placeholders);
    }

    /**
     * Ajoute des textes venus d'ailleurs (les éléments des listes : circuits, produits...), sous leur clé de la page.
     *
     * @param  array<string, array<string, string|null>>  $texts  clé => [langue => texte]
     */
    public function with(array $texts): self
    {
        $merged = $this->texts;

        foreach ($texts as $key => $values) {
            $merged[$key] = array_intersect_key($values, array_flip(self::LANGUAGES));
        }

        return new self($merged, $this->untranslatable, $this->placeholders);
    }

    /** Le texte français d'une clé, tel qu'il est écrit dans le HTML de la page. */
    public function html(string $key): string
    {
        return strtr((string) ($this->texts[$key]['fr'] ?? ''), $this->placeholders);
    }

    /**
     * Le dictionnaire des traductions de la page, au format qu'attend son menu des langues :
     * langue => [clé => texte]. Une traduction vide n'y figure pas : le menu garde alors le texte affiché.
     *
     * @return array<string, array<string, string>>
     */
    public function dictionary(): array
    {
        $dictionary = array_fill_keys(self::LANGUAGES, []);

        foreach ($this->texts as $key => $values) {
            if (isset($this->untranslatable[$key])) {
                continue;
            }

            foreach (self::LANGUAGES as $lang) {
                $value = $values[$lang] ?? null;

                if ($value !== null && $value !== '') {
                    $dictionary[$lang][$key] = strtr($value, $this->placeholders);
                }
            }
        }

        return $dictionary;
    }

    /**
     * Les textes d'origine d'une page (config/page_texts/{page}.php).
     *
     * @return array<string, array{group: string, label?: string, translatable?: bool, fr: string|null, en?: string|null, pl?: string|null, it?: string|null, de?: string|null}>
     */
    public static function defaults(string $page): array
    {
        return config("page_texts.{$page}.texts", []);
    }

    /**
     * Un texte est traduit dans les 5 langues, sauf si sa définition dit 'translatable' => false.
     *
     * @param  array{translatable?: bool}  $definition
     */
    public static function isTranslatable(array $definition): bool
    {
        return $definition['translatable'] ?? true;
    }

    /**
     * Ajoute en base les textes d'origine qui n'y sont pas encore (sans toucher aux textes existants,
     * qui ont pu être modifiés depuis l'admin). Les définitions sont relues dans les fichiers :
     * le cache de configuration peut dater d'avant une mise à jour.
     *
     * @return int Le nombre de textes ajoutés.
     */
    public static function insertMissingDefaults(): int
    {
        $now = Carbon::now();
        $rows = [];

        foreach (glob(config_path('page_texts/*.php')) as $file) {
            $page = basename($file, '.php');

            foreach ((require $file)['texts'] as $key => $default) {
                $row = ['page' => $page, 'key' => $key, 'created_at' => $now, 'updated_at' => $now];

                foreach (self::LANGUAGES as $lang) {
                    $row[PageText::column($lang)] = $default[$lang] ?? null;
                }

                $rows[] = $row;
            }
        }

        $inserted = 0;
        foreach (array_chunk($rows, 100) as $chunk) {
            $inserted += DB::table('page_texts')->insertOrIgnore($chunk);
        }

        return $inserted;
    }
}
