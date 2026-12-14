<?php

/*
 * Images de la page « Contact », modifiables depuis l'admin.
 *
 * 'src' : l'image d'origine, écrite telle quelle dans la page tant que l'admin n'en a pas envoyé d'autre.
 * 'css' : image de fond définie dans la feuille de style (var(--img-clé, url(d'origine))) ; une image envoyée
 *         la remplace par une variable CSS ajoutée dans <head> (voir App\Support\PageImages).
 * 'alt' : texte alternatif d'origine (null pour une image de fond).
 */

return [
    'label' => 'Contact',
    'images' => [
        'hero' => [
            'group' => 'Haut de page (fond)',
            'label' => 'Haut de page (fond)',
            'src' => 'Follio/Img/Accueil/Capture.jpg',
            'css' => true,
            'alt' => null,
        ],
    ],
];
