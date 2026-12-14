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
}
