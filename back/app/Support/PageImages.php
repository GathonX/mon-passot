<?php

namespace App\Support;

use App\Models\PageImage;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Les images d'une page du site : celles de la page et celles communes à toutes les pages (le logo).
 *
 * La page HTML les affiche de trois façons :
 *  - {{ $img('clé') }} et {{ $alt('clé') }} : l'adresse et le texte alternatif d'une image (<img> ou fond en ligne) ;
 *  - {!! $imageStyles !!} juste avant </head> : les images de fond définies dans la feuille de style. La feuille
 *    écrit var(--img-clé, url(d'origine)) ; une image envoyée définit la variable, sinon rien n'est ajouté.
 *
 * Image envoyée depuis l'admin (table page_images), sinon image d'origine (config/page_images/).
 */
final class PageImages
{
    /**
     * @param  array<string, array{src: string, alt: string|null, css: bool, url: string|null}>  $images
     */
    private function __construct(private readonly array $images) {}

    /**
     * @param  bool  $preview  aperçu : les brouillons de l'admin appliqués
     */
    public static function forPage(string $page, bool $preview = false): self
    {
        $pages = [PageTexts::SHARED_PAGE, $page];
        $images = [];

        foreach ($pages as $source) {
            foreach (self::defaults($source) as $key => $default) {
                $images[$key] = [
                    'src' => $default['src'],
                    'alt' => $default['alt'] ?? null,
                    'css' => $default['css'] ?? false,
                    'url' => null,
                ];
            }
        }

        $rows = PageImage::query()
            ->whereIn('page', $pages)
            ->get()
            ->map(fn (PageImage $row): PageImage => $preview ? $row->withDraft() : $row)
            ->sortBy(fn (PageImage $row): int => $row->page === PageTexts::SHARED_PAGE ? 0 : 1);

        foreach ($rows as $row) {
            if (isset($images[$row->key])) {
                $images[$row->key]['url'] = $row->url();
                $images[$row->key]['alt'] = $row->alt;
            }
        }

        return new self($images);
    }

    /** L'adresse d'une image : celle envoyée depuis l'admin, sinon celle d'origine. */
    public function src(string $key): string
    {
        return $this->images[$key]['url'] ?? $this->images[$key]['src'] ?? '';
    }

    /** Le texte alternatif d'une image. */
    public function alt(string $key): string
    {
        return (string) ($this->images[$key]['alt'] ?? '');
    }

    /**
     * Les variables CSS des images de fond envoyées depuis l'admin, à placer avant </head>.
     * Rien si aucune n'a changé : la page reste alors exactement celle d'origine.
     */
    public function styles(): string
    {
        $variables = '';

        foreach ($this->images as $key => $image) {
            if ($image['css'] && $image['url'] !== null) {
                $variables .= self::variable($key).':url('.self::cssString($image['url']).');';
            }
        }

        return $variables === '' ? '' : '<style>:root{'.$variables.'}</style>';
    }

    /** Le nom de la variable CSS d'une image de fond : hero_1 => --img-hero-1. */
    public static function variable(string $key): string
    {
        return '--img-'.str_replace('_', '-', $key);
    }

    /**
     * Les images d'origine d'une page (config/page_images/{page}.php).
     *
     * @return array<string, array{group: string, label: string, src: string, css?: bool, alt: string|null}>
     */
    public static function defaults(string $page): array
    {
        return config("page_images.{$page}.images", []);
    }

    /**
     * Ajoute en base les images qui n'y sont pas encore, sans image envoyée (la page garde celle d'origine)
     * et avec leur texte alternatif d'origine. Les définitions sont relues dans les fichiers : le cache
     * de configuration peut dater d'avant une mise à jour.
     *
     * @return int Le nombre d'images ajoutées.
     */
    public static function insertMissingDefaults(): int
    {
        $now = Carbon::now();
        $rows = [];

        foreach (glob(config_path('page_images/*.php')) as $file) {
            $page = basename($file, '.php');

            foreach ((require $file)['images'] as $key => $default) {
                $rows[] = [
                    'page' => $page,
                    'key' => $key,
                    'path' => null,
                    'alt' => $default['alt'] ?? null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
        }

        $inserted = 0;
        foreach (array_chunk($rows, 100) as $chunk) {
            $inserted += DB::table('page_images')->insertOrIgnore($chunk);
        }

        return $inserted;
    }

    /** Une chaîne CSS entre guillemets, sans rien qui puisse sortir de la balise <style>. */
    private static function cssString(string $value): string
    {
        return '"'.strtr($value, ['\\' => '\\\\', '"' => '\\"', "\n" => '\\a ', "\r" => '', '<' => '\\3c ']).'"';
    }
}
