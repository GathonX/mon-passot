<?php

/*
 * Images de la page « Circuits », modifiables depuis l'admin.
 *
 * 'src' : l'image d'origine, écrite telle quelle dans la page tant que l'admin n'en a pas envoyé d'autre.
 * 'css' : image de fond définie dans la feuille de style (var(--img-clé, url(d'origine))) ; une image envoyée
 *         la remplace par une variable CSS ajoutée dans <head> (voir App\Support\PageImages).
 * 'alt' : texte alternatif d'origine (null pour une image de fond).
 */

return [
    'label' => 'Circuits',
    'images' => [
        'antsamanavaka_1' => [
            'group' => 'Circuit Antsamanavaka',
            'label' => 'Circuit Antsamanavaka : image 1',
            'src' => './Follio/Img/Circuits/Crocodile.jpg',
            'alt' => null,
        ],
        'antsamanavaka_2' => [
            'group' => 'Circuit Antsamanavaka',
            'label' => 'Circuit Antsamanavaka : image 2',
            'src' => './Follio/Img/Circuits/Traditionnel.jpg',
            'alt' => null,
        ],
        'antsamanavaka_3' => [
            'group' => 'Circuit Antsamanavaka',
            'label' => 'Circuit Antsamanavaka : image 3',
            'src' => './Follio/Img/Circuits/Vanille.jpg',
            'alt' => null,
        ],
        'antsidihy_1' => [
            'group' => 'Circuit Antsidihy',
            'label' => 'Circuit Antsidihy : image 1',
            'src' => './Follio/Img/Circuits/Vue\\ Antsidihy.jpg',
            'alt' => null,
        ],
        'antsidihy_2' => [
            'group' => 'Circuit Antsidihy',
            'label' => 'Circuit Antsidihy : image 2',
            'src' => './Follio/Img/Circuits/Pont\\ Atsidihy.jpg',
            'alt' => null,
        ],
        'antsidihy_3' => [
            'group' => 'Circuit Antsidihy',
            'label' => 'Circuit Antsidihy : image 3',
            'src' => './Follio/Img/Circuits/Cascade\\ hero.jpg',
            'alt' => null,
        ],
        'amparihibe_1' => [
            'group' => 'Circuit Amparihibe',
            'label' => 'Circuit Amparihibe : image 1',
            'src' => './Follio/Img/Circuits/Amparihibe.jpg',
            'alt' => null,
        ],
        'amparihibe_2' => [
            'group' => 'Circuit Amparihibe',
            'label' => 'Circuit Amparihibe : image 2',
            'src' => './Follio/Img/Circuits/Amparihibe\\ espece.jpg',
            'alt' => null,
        ],
        'amparihibe_3' => [
            'group' => 'Circuit Amparihibe',
            'label' => 'Circuit Amparihibe : image 3',
            'src' => './Follio/Img/Circuits/Visite.jpg',
            'alt' => null,
        ],
        'hero' => [
            'group' => 'Haut de page (fond)',
            'label' => 'Haut de page (fond)',
            'src' => 'Follio/Img/Circuits/Hero.jpg',
            'css' => true,
            'alt' => null,
        ],
    ],
];
