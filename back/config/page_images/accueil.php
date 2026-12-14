<?php

/*
 * Images de la page « Accueil », modifiables depuis l'admin.
 *
 * 'src' : l'image d'origine, écrite telle quelle dans la page tant que l'admin n'en a pas envoyé d'autre.
 * 'css' : image de fond définie dans la feuille de style (var(--img-clé, url(d'origine))) ; une image envoyée
 *         la remplace par une variable CSS ajoutée dans <head> (voir App\Support\PageImages).
 * 'alt' : texte alternatif d'origine (null pour une image de fond).
 */

return [
    'label' => 'Accueil',
    'images' => [
        'hero_1' => [
            'group' => 'Haut de page (diaporama)',
            'label' => 'Haut de page (diaporama) : image 1',
            'src' => './Follio/Img/Hero/Couche.jpg',
            'alt' => null,
        ],
        'hero_2' => [
            'group' => 'Haut de page (diaporama)',
            'label' => 'Haut de page (diaporama) : image 2',
            'src' => './Follio/Img/Hero/Background.jpg',
            'alt' => null,
        ],
        'hero_3' => [
            'group' => 'Haut de page (diaporama)',
            'label' => 'Haut de page (diaporama) : image 3',
            'src' => './Follio/Img/Hero/Vanille.jpg',
            'alt' => null,
        ],
        'hero_4' => [
            'group' => 'Haut de page (diaporama)',
            'label' => 'Haut de page (diaporama) : image 4',
            'src' => './Follio/Img/Hero/Cascade.jpg',
            'alt' => null,
        ],
        'hero_5' => [
            'group' => 'Haut de page (diaporama)',
            'label' => 'Haut de page (diaporama) : image 5',
            'src' => './Follio/Img/Hero/Pilonne.jpg',
            'alt' => null,
        ],
        'intro_1' => [
            'group' => 'Introduction',
            'label' => 'Introduction : image 1',
            'src' => 'Follio/Img/Accueil/Panoramique.jpg',
            'alt' => 'Vue du Mont Passot',
        ],
        'intro_2' => [
            'group' => 'Introduction',
            'label' => 'Introduction : image 2',
            'src' => 'Follio/Img/Accueil/Ylanga.jpg',
            'alt' => 'Ylang',
        ],
        'intro_3' => [
            'group' => 'Introduction',
            'label' => 'Introduction : image 3',
            'src' => 'Follio/Img/Accueil/Panorama.jpg',
            'alt' => 'Panorama',
        ],
        'discover_1' => [
            'group' => 'Découvrir',
            'label' => 'Découvrir : image 1',
            'src' => 'Follio/Img/Accueil/Vue 360.JPG',
            'alt' => 'Panorama',
        ],
        'discover_2' => [
            'group' => 'Découvrir',
            'label' => 'Découvrir : image 2',
            'src' => 'Follio/Img/Accueil/Lac volcanique.jpg',
            'alt' => 'Lacs volcaniques',
        ],
        'discover_3' => [
            'group' => 'Découvrir',
            'label' => 'Découvrir : image 3',
            'src' => 'Follio/Img/Accueil/Couche.jpg',
            'alt' => 'Coucher de soleil',
        ],
        'discover_4' => [
            'group' => 'Découvrir',
            'label' => 'Découvrir : image 4',
            'src' => 'Follio/Img/Accueil/Flore.jpg',
            'alt' => 'Biodiversité',
        ],
        'cards_1' => [
            'group' => 'Cartes (et leur fenêtre)',
            'label' => 'Cartes (et leur fenêtre) : image 1',
            'src' => 'Follio/Img/Accueil/Randonne.jpg',
            'alt' => 'Présentation',
        ],
        'cards_2' => [
            'group' => 'Cartes (et leur fenêtre)',
            'label' => 'Cartes (et leur fenêtre) : image 2',
            'src' => 'Follio/Img/Accueil/Lac volcanique.jpg',
            'alt' => 'Lacs',
        ],
        'cards_3' => [
            'group' => 'Cartes (et leur fenêtre)',
            'label' => 'Cartes (et leur fenêtre) : image 3',
            'src' => 'Follio/Img/Accueil/Lac.jpg',
            'alt' => 'Chiffres',
        ],
        'cards_4' => [
            'group' => 'Cartes (et leur fenêtre)',
            'label' => 'Cartes (et leur fenêtre) : image 4',
            'src' => 'Follio/Img/Accueil/Altutide.jpg',
            'alt' => 'À découvrir',
        ],
        'activities_1' => [
            'group' => 'Activités (diaporamas)',
            'label' => 'Activités (diaporamas) : image 1',
            'src' => 'Follio/Img/Accueil/Sun Set.jpg',
            'alt' => 'Coucher de soleil 1',
        ],
        'activities_2' => [
            'group' => 'Activités (diaporamas)',
            'label' => 'Activités (diaporamas) : image 2',
            'src' => 'Follio/Img/Accueil/Vue Passot.jpg',
            'alt' => 'Coucher de soleil 2',
        ],
        'activities_3' => [
            'group' => 'Activités (diaporamas)',
            'label' => 'Activités (diaporamas) : image 3',
            'src' => 'Follio/Img/Accueil/Nosy Altutude.jpg',
            'alt' => 'Coucher de soleil 3',
        ],
        'activities_4' => [
            'group' => 'Activités (diaporamas)',
            'label' => 'Activités (diaporamas) : image 4',
            'src' => 'Follio/Img/Accueil/Randonne.jpg',
            'alt' => 'Randonnée 1',
        ],
        'activities_5' => [
            'group' => 'Activités (diaporamas)',
            'label' => 'Activités (diaporamas) : image 5',
            'src' => 'Follio/Img/Accueil/Plonge cascade.jpg',
            'alt' => 'Randonnée 2',
        ],
        'activities_6' => [
            'group' => 'Activités (diaporamas)',
            'label' => 'Activités (diaporamas) : image 6',
            'src' => 'Follio/Img/Accueil/Guide local.jpg',
            'alt' => 'Randonnée 3',
        ],
        'access_1' => [
            'group' => 'Accès',
            'label' => 'Accès : image 1',
            'src' => 'Follio/Img/Accueil/Voiture.jpeg',
            'alt' => 'En voiture',
        ],
        'access_2' => [
            'group' => 'Accès',
            'label' => 'Accès : image 2',
            'src' => 'Follio/Img/Accueil/Pied.jpg',
            'alt' => 'À pied',
        ],
        'access_3' => [
            'group' => 'Accès',
            'label' => 'Accès : image 3',
            'src' => 'Follio/Img/Accueil/Quad.jpg',
            'alt' => 'En excursion',
        ],
        'gallery_1' => [
            'group' => 'Galerie',
            'label' => 'Galerie : image 1',
            'src' => 'Follio/Img/Accueil/Panorama.jpg',
            'alt' => 'Panorama',
        ],
        'gallery_2' => [
            'group' => 'Galerie',
            'label' => 'Galerie : image 2',
            'src' => 'Follio/Img/Accueil/Lac volcanique.jpg',
            'alt' => 'Lac',
        ],
        'gallery_3' => [
            'group' => 'Galerie',
            'label' => 'Galerie : image 3',
            'src' => 'Follio/Img/Accueil/Couche.jpg',
            'alt' => 'Coucher de soleil',
        ],
        'gallery_4' => [
            'group' => 'Galerie',
            'label' => 'Galerie : image 4',
            'src' => 'Follio/Img/Accueil/Vue 360.JPG',
            'alt' => 'Vue',
        ],
        'gallery_5' => [
            'group' => 'Galerie',
            'label' => 'Galerie : image 5',
            'src' => 'Follio/Img/Accueil/Nature.jpg',
            'alt' => 'Nature',
        ],
        'gallery_6' => [
            'group' => 'Galerie',
            'label' => 'Galerie : image 6',
            'src' => 'Follio/Img/Accueil/Randonne.jpg',
            'alt' => 'Sentier',
        ],
        'cta' => [
            'group' => 'Appel à l\'action (fond)',
            'label' => 'Appel à l\'action (fond)',
            'src' => 'Follio/Img/Accueil/Plonge cascade.jpg',
            'css' => true,
            'alt' => null,
        ],
    ],
];
