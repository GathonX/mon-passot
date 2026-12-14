<?php

/*
 * Images de la page « Capitaine », modifiables depuis l'admin.
 *
 * 'src' : l'image d'origine, écrite telle quelle dans la page tant que l'admin n'en a pas envoyé d'autre.
 * 'css' : image de fond définie dans la feuille de style (var(--img-clé, url(d'origine))) ; une image envoyée
 *         la remplace par une variable CSS ajoutée dans <head> (voir App\Support\PageImages).
 * 'alt' : texte alternatif d'origine (null pour une image de fond).
 */

return [
    'label' => 'Capitaine',
    'images' => [
        'hero_1' => [
            'group' => 'Haut de page',
            'label' => 'Haut de page : image 1',
            'src' => 'Follio/Img/Capitaine/Capitaine.jfif',
            'alt' => 'Portrait du Capitaine Passot',
        ],
        'intro_1' => [
            'group' => 'Introduction',
            'label' => 'Introduction : image 1',
            'src' => 'Follio/Img/Capitaine/Reine.jfif',
            'alt' => 'Portrait du Capitaine Passot',
        ],
        'intro_2' => [
            'group' => 'Introduction',
            'label' => 'Introduction : image 2',
            'src' => 'Follio/Img/Capitaine/Sakalava.jfif',
            'alt' => 'Bataille de Verdun',
        ],
        'intro_3' => [
            'group' => 'Introduction',
            'label' => 'Introduction : image 3',
            'src' => 'Follio/Img/Capitaine/Guerre.jfif',
            'alt' => 'Médaille Légion d\'honneur',
        ],
        'quote' => [
            'group' => 'Citation (fond)',
            'label' => 'Citation (fond)',
            'src' => 'Follio/Img/Accueil/Vue Passot.jpg',
            'css' => true,
            'alt' => null,
        ],
    ],
];
