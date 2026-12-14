<?php

/*
 * Images de la page « Nous », modifiables depuis l'admin.
 *
 * 'src' : l'image d'origine, écrite telle quelle dans la page tant que l'admin n'en a pas envoyé d'autre.
 * 'css' : image de fond définie dans la feuille de style (var(--img-clé, url(d'origine))) ; une image envoyée
 *         la remplace par une variable CSS ajoutée dans <head> (voir App\Support\PageImages).
 * 'alt' : texte alternatif d'origine (null pour une image de fond).
 */

return [
    'label' => 'Nous',
    'images' => [
        'mission_1' => [
            'group' => 'Mission',
            'label' => 'Mission : image 1',
            'src' => 'Follio/Img/Nous/Teams.jpg',
            'alt' => 'Panorama Mont Passot',
        ],
        'mission_2' => [
            'group' => 'Mission',
            'label' => 'Mission : image 2',
            'src' => 'Follio/Img/Nous/Vue.jpg',
            'alt' => 'Lacs volcaniques',
        ],
        'mission_3' => [
            'group' => 'Mission',
            'label' => 'Mission : image 3',
            'src' => 'Follio/Img/Nous/Site.jpg',
            'alt' => 'Coucher de soleil',
        ],
        'site_1' => [
            'group' => 'Le site',
            'label' => 'Le site : image 1',
            'src' => 'Follio/Img/Nous/Lac.jpg',
            'alt' => 'Panorama 360°',
        ],
        'site_2' => [
            'group' => 'Le site',
            'label' => 'Le site : image 2',
            'src' => 'Follio/Img/Nous/Coline.jpg',
            'alt' => 'Lacs volcaniques',
        ],
        'site_3' => [
            'group' => 'Le site',
            'label' => 'Le site : image 3',
            'src' => 'Follio/Img/Nous/Biodiversite.jpg',
            'alt' => 'Biodiversité',
        ],
        'hero_1' => [
            'group' => 'Haut de page (diaporama)',
            'label' => 'Haut de page (diaporama) : image 1',
            'src' => 'Follio/Img/Nous/Vue.jpg',
            'css' => true,
            'alt' => null,
        ],
        'hero_2' => [
            'group' => 'Haut de page (diaporama)',
            'label' => 'Haut de page (diaporama) : image 2',
            'src' => 'Follio/Img/Nous/Teams.jpg',
            'css' => true,
            'alt' => null,
        ],
        'hero_3' => [
            'group' => 'Haut de page (diaporama)',
            'label' => 'Haut de page (diaporama) : image 3',
            'src' => 'Follio/Img/Nous/Biodiversite.jpg',
            'css' => true,
            'alt' => null,
        ],
        'cta' => [
            'group' => 'Appel à l\'action (fond)',
            'label' => 'Appel à l\'action (fond)',
            'src' => 'Follio/Img/Nous/Lac.jpg',
            'css' => true,
            'alt' => null,
        ],
    ],
];
