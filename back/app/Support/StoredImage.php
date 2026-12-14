<?php

namespace App\Support;

use Illuminate\Support\Facades\Storage;

/**
 * L'adresse d'une image d'une liste : celle envoyée depuis l'admin (disque « public »), sinon l'image d'origine
 * du site, écrite telle quelle dans la page.
 */
final class StoredImage
{
    public static function url(?string $uploadedPath, ?string $original): string
    {
        return $uploadedPath ? Storage::disk('public')->url($uploadedPath) : (string) $original;
    }

    /**
     * L'adresse d'une image d'origine telle qu'écrite dans une page ou une feuille de style
     * (« ./Follio/Img/Vue\ Antsidihy.jpg »), utilisable depuis l'admin : « /Follio/Img/Vue%20Antsidihy.jpg ».
     */
    public static function originalUrl(?string $original): ?string
    {
        if (blank($original)) {
            return null;
        }

        $path = preg_replace('#^(\./|\.\./)+#', '', str_replace('\\ ', ' ', $original));

        return '/'.implode('/', array_map(rawurlencode(...), explode('/', $path)));
    }
}
