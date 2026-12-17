<?php

namespace App\Support\Admin;

use App\Models\ContentVersion;
use Illuminate\Support\Facades\Storage;

/**
 * Les images envoyées depuis l'admin (disque « public ») : une image n'est supprimée du disque que si l'historique n'en a
 * plus besoin. Sinon, « revenir en arrière » retrouverait une page sans son image. Voir ContentHistory.
 */
final class ContentFiles
{
    /**
     * Supprime ces images, sauf celles qu'une version de l'historique utilise encore (elles seront supprimées quand
     * cette version sera effacée).
     *
     * @param  array<int, string>  $paths
     */
    public static function delete(array $paths): void
    {
        $paths = array_values(array_filter(array_unique($paths)));

        if ($paths === []) {
            return;
        }

        $kept = self::keptByHistory();
        $unused = array_values(array_filter($paths, fn (string $path): bool => ! isset($kept[$path])));

        if ($unused !== []) {
            Storage::disk('public')->delete($unused);
        }
    }

    /**
     * Après l'effacement de versions de l'historique : supprime les images que plus rien n'utilise (ni une autre version,
     * ni le site, ni une modification en attente).
     *
     * @param  array<int, string>  $paths
     */
    public static function releaseUnused(array $paths): void
    {
        $paths = array_values(array_filter(array_unique($paths)));

        if ($paths === []) {
            return;
        }

        $used = self::keptByHistory() + self::liveFiles();
        $unused = array_values(array_filter($paths, fn (string $path): bool => ! isset($used[$path])));

        if ($unused !== []) {
            Storage::disk('public')->delete($unused);
        }
    }

    /**
     * Les images utilisées par une version de l'historique.
     *
     * @return array<string, true>
     */
    public static function keptByHistory(): array
    {
        $files = [];

        foreach (ContentVersion::query()->pluck('files') as $list) {
            foreach (json_decode((string) $list, true) ?: [] as $path) {
                $files[$path] = true;
            }
        }

        return $files;
    }

    /**
     * Les images que le site utilise en ce moment : version publique et modifications en attente.
     *
     * @return array<string, true>
     */
    public static function liveFiles(): array
    {
        $files = [];

        foreach (array_keys(ContentSections::SECTIONS) as $section) {
            foreach (ContentHistory::sources($section) as $model => $page) {
                foreach (ContentHistory::query($model, $page)->get() as $row) {
                    foreach (ContentHistory::filesOfRow($model, (array) $row) as $path) {
                        $files[$path] = true;
                    }
                }
            }
        }

        return $files;
    }
}
