<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * Une version de l'historique : l'état complet d'un écran de l'admin à un moment donné (lignes telles qu'elles sont
 * en base, version publiée et brouillons). Voir App\Support\Admin\ContentHistory.
 *
 * `payload` : les lignes, en JSON compressé (« gz: » puis gzip en base64 ; « json: » puis le JSON si l'hébergement n'a
 * pas zlib). `files` : les images envoyées que ces lignes utilisent, gardées sur le disque tant que la version existe.
 */
#[Fillable(['section', 'kind', 'label', 'pinned', 'author', 'summary', 'payload', 'files'])]
class ContentVersion extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'pinned' => 'boolean',
            'summary' => 'array',
        ];
    }

    /**
     * @param  array<class-string<Model>, list<array<string, mixed>>>  $rows
     */
    public static function encodeRows(array $rows): string
    {
        $json = (string) json_encode($rows, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);

        return function_exists('gzencode') ? 'gz:'.base64_encode((string) gzencode($json, 6)) : 'json:'.$json;
    }

    /**
     * Les lignes mises de côté, modèle par modèle.
     *
     * @return array<class-string<Model>, list<array<string, mixed>>>
     */
    public function rows(): array
    {
        $payload = (string) $this->payload;
        $json = str_starts_with($payload, 'gz:') ? (string) gzdecode((string) base64_decode(substr($payload, 3))) : substr($payload, 5);

        return json_decode($json, true) ?: [];
    }

    /**
     * Les images envoyées que cette version utilise.
     *
     * @return list<string>
     */
    public function filePaths(): array
    {
        return json_decode((string) $this->files, true) ?: [];
    }
}
