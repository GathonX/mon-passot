<?php

namespace App\Support\Translation;

/**
 * Un service de traduction automatique (MyMemory, LibreTranslate). Il reçoit des morceaux de texte français déjà
 * préparés par Translator (courts, balises HTML comprises) et renvoie leur traduction, ou null en cas d'échec.
 */
interface TranslationProvider
{
    /**
     * @param  array<string, array{text: string, target: string}>  $requests  morceaux à traduire depuis le français
     * @return array<string, string|null> la traduction de chaque morceau (même clé), null si elle a échoué
     */
    public function translate(array $requests): array;
}
