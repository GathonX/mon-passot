<?php

/*
 * Images de la page « Produits », modifiables depuis l'admin.
 *
 * 'src' : l'image d'origine, écrite telle quelle dans la page tant que l'admin n'en a pas envoyé d'autre.
 * 'css' : image de fond définie dans la feuille de style (var(--img-clé, url(d'origine))) ; une image envoyée
 *         la remplace par une variable CSS ajoutée dans <head> (voir App\Support\PageImages).
 * 'alt' : texte alternatif d'origine (null pour une image de fond).
 */

return [
    'label' => 'Produits',
    'images' => [
        'hero_1' => [
            'group' => 'Haut de page (diaporama)',
            'label' => 'Haut de page (diaporama) : image 1',
            'src' => 'Follio/Img/Produits/Vue 360.jpg',
            'alt' => 'Vue panoramique Mont Passot',
        ],
        'hero_2' => [
            'group' => 'Haut de page (diaporama)',
            'label' => 'Haut de page (diaporama) : image 2',
            'src' => 'Follio/Img/Produits/Pilonne.jpg',
            'alt' => 'Coucher de soleil Mont Passot',
        ],
        'hero_3' => [
            'group' => 'Haut de page (diaporama)',
            'label' => 'Haut de page (diaporama) : image 3',
            'src' => 'Follio/Img/Produits/Vendeusse.jpg',
            'alt' => 'Artisanat local Mont Passot',
        ],
        'view_1' => [
            'group' => 'Expérience : la vue',
            'label' => 'Expérience : la vue : image 1',
            'src' => 'Follio/Img/Produits/Vue de loin.jpg',
            'alt' => 'Vue Panoramique Mont Passot',
        ],
        'sunset_1' => [
            'group' => 'Expérience : le coucher de soleil',
            'label' => 'Expérience : le coucher de soleil : image 1',
            'src' => 'Follio/Img/Produits/Produits.jpg',
            'alt' => 'Coucher de Soleil Mont Passot',
        ],
        'wildlife_1' => [
            'group' => 'Expérience : la faune',
            'label' => 'Expérience : la faune : image 1',
            'src' => 'Follio/Img/Produits/Leotherodon.jpg',
            'alt' => 'Faune Mont Passot',
        ],
        'crafts_1' => [
            'group' => 'Artisanat',
            'label' => 'Artisanat : image 1',
            'src' => 'Follio/Img/Produits/Sculpture.jpg',
            'alt' => 'Sculptures en bois',
        ],
        'crafts_2' => [
            'group' => 'Artisanat',
            'label' => 'Artisanat : image 2',
            'src' => 'Follio/Img/Produits/Madagascarjpg.jpg',
            'alt' => 'Bijoux faits main',
        ],
        'crafts_3' => [
            'group' => 'Artisanat',
            'label' => 'Artisanat : image 3',
            'src' => 'Follio/Img/Produits/Savoir faire.jpg',
            'alt' => 'Tissus traditionnels',
        ],
        'spot_1' => [
            'group' => 'Le Spot',
            'label' => 'Le Spot : image 1',
            'src' => 'Follio/Img/Produits/Vue terrasse.jpeg',
            'alt' => 'Terrasse du Spot au Mont Passot',
        ],
        'cta' => [
            'group' => 'Appel à l\'action (fond)',
            'label' => 'Appel à l\'action (fond)',
            'src' => 'Follio/Img/Produits/Vue 360.jpg',
            'css' => true,
            'alt' => null,
        ],
    ],
];
