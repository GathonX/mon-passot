<?php

namespace App\Support\Admin;

use App\Models\Circuit;
use App\Models\GalleryImage;
use App\Models\Partner;
use App\Models\Product;
use App\Models\TeamMember;
use Illuminate\Database\Eloquent\Model;

/**
 * Les listes modifiables depuis l'admin : leur modèle, l'écran (section) où elles apparaissent, et leurs champs.
 * Les champs servent à la fois à valider ce qui est envoyé (ListItemForm) et à dessiner le formulaire dans l'admin.
 *
 * `item` est le nom d'un élément (« Ajouter un circuit ») ; `feminine` : « Ajouter une image ».
 *
 * Types de champ : text, textarea, url, email, icon (classe Font Awesome), image (chemin d'une image envoyée ;
 * « original » : la colonne de l'image d'origine), translated (5 langues ; « multiline » pour un texte long),
 * repeater (sous-liste, « fields » : ses champs).
 *
 * Un champ « translated » affiché dans la page dit sous quelle clé (`text_key`, pour le premier élément) : sa mise en
 * forme permise (barre de style) est celle de cet endroit de la page (voir TextContexts).
 */
final class ListTypes
{
    /**
     * @return array<string, array{model: class-string<Model>, section: string, label: string, item: string, feminine?: bool, description: string, title: string, fields: list<array<string, mixed>>}>
     */
    public static function all(): array
    {
        return [
            'gallery' => [
                'model' => GalleryImage::class,
                'section' => 'accueil',
                'label' => 'Galerie photos',
                'item' => 'image',
                'feminine' => true,
                'description' => 'Les images de la galerie, en bas de l\'Accueil.',
                'title' => 'alt',
                'fields' => [
                    ['name' => 'image_path', 'type' => 'image', 'label' => 'Image', 'original' => 'original_image', 'required' => true],
                    ['name' => 'alt', 'type' => 'text', 'label' => 'Description de l\'image', 'hint' => 'Lue par les moteurs de recherche et les personnes malvoyantes.', 'max' => 200],
                ],
            ],
            'team' => [
                'model' => TeamMember::class,
                'section' => 'nous',
                'label' => 'L\'équipe',
                'item' => 'membre',
                'description' => 'Les membres de l\'équipe et leur carte (numéro 01, 02... calculé selon l\'ordre).',
                'title' => 'name',
                'fields' => [
                    ['name' => 'name', 'type' => 'text', 'label' => 'Nom', 'required' => true, 'max' => 120],
                    ['name' => 'role', 'type' => 'text', 'label' => 'Poste', 'max' => 160],
                    ['name' => 'photo_path', 'type' => 'image', 'label' => 'Photo', 'original' => 'original_photo', 'required' => true],
                    ['name' => 'facebook_url', 'type' => 'url', 'label' => 'Facebook (adresse de la page)', 'hint' => 'Vide : le lien ne mène nulle part, comme sur le site d\'origine.'],
                    ['name' => 'linkedin_url', 'type' => 'url', 'label' => 'LinkedIn (adresse du profil)'],
                    ['name' => 'email', 'type' => 'email', 'label' => 'Adresse e-mail'],
                ],
            ],
            'circuits' => [
                'model' => Circuit::class,
                'section' => 'circuits',
                'label' => 'Les circuits',
                'item' => 'circuit',
                'description' => 'Chaque circuit : titre, description, points pratiques et diaporama. Le pied de page les liste aussi.',
                'title' => 'title',
                'fields' => [
                    ['name' => 'title', 'type' => 'translated', 'label' => 'Titre', 'required' => true, 'max' => 150, 'text_key' => 'circuit1_title'],
                    ['name' => 'icon', 'type' => 'icon', 'label' => 'Icône du titre', 'required' => true],
                    ['name' => 'subtitle', 'type' => 'translated', 'label' => 'Sous-titre', 'max' => 300, 'text_key' => 'circuit1_sub'],
                    ['name' => 'description', 'type' => 'translated', 'label' => 'Description', 'multiline' => true, 'max' => 3000, 'text_key' => 'circuit1_desc'],
                    ['name' => 'points', 'type' => 'repeater', 'label' => 'Points pratiques', 'add' => 'Ajouter un point', 'fields' => [
                        ['name' => 'icon', 'type' => 'icon', 'label' => 'Icône', 'required' => true],
                        ['name' => 'text', 'type' => 'translated', 'label' => 'Texte', 'required' => true, 'max' => 300, 'text_key' => 'circuit1_li1'],
                    ]],
                    ['name' => 'slides', 'type' => 'repeater', 'label' => 'Diaporama', 'add' => 'Ajouter une image', 'min' => 1, 'fields' => [
                        ['name' => 'image_path', 'type' => 'image', 'label' => 'Image', 'original' => 'original_image', 'required' => true],
                        ['name' => 'caption', 'type' => 'translated', 'label' => 'Légende', 'max' => 200, 'text_key' => 'circuit1_cap1'],
                    ]],
                ],
            ],
            'products' => [
                'model' => Product::class,
                'section' => 'produits',
                'label' => 'Artisanat',
                'item' => 'produit',
                'description' => 'Les produits de la grille Artisanat.',
                'title' => 'title',
                'fields' => [
                    ['name' => 'title', 'type' => 'translated', 'label' => 'Nom du produit', 'required' => true, 'max' => 150, 'text_key' => 'art1_title'],
                    ['name' => 'text', 'type' => 'translated', 'label' => 'Description', 'multiline' => true, 'max' => 1500, 'text_key' => 'art1_text'],
                    ['name' => 'image_path', 'type' => 'image', 'label' => 'Image', 'original' => 'original_image', 'required' => true],
                    ['name' => 'alt', 'type' => 'text', 'label' => 'Description de l\'image', 'max' => 200],
                ],
            ],
            'partners' => [
                'model' => Partner::class,
                'section' => 'commun',
                'label' => 'Partenaires',
                'item' => 'partenaire',
                'description' => 'Les logos du pied de page, sur toutes les pages.',
                'title' => 'name',
                'fields' => [
                    ['name' => 'logo_path', 'type' => 'image', 'label' => 'Logo', 'original' => 'original_logo', 'required' => true],
                    ['name' => 'name', 'type' => 'text', 'label' => 'Nom du partenaire', 'hint' => 'Texte alternatif du logo.', 'required' => true, 'max' => 120],
                ],
            ],
        ];
    }

    /**
     * @return array{model: class-string<Model>, section: string, label: string, item: string, feminine?: bool, description: string, title: string, fields: list<array<string, mixed>>}
     */
    public static function get(string $type): array
    {
        return self::all()[$type] ?? abort(404, 'Liste inconnue.');
    }

    /**
     * Le nom d'un élément avec son article : « un circuit », « une image ».
     *
     * @param  array<string, mixed>  $list
     */
    public static function withArticle(array $list): string
    {
        return (($list['feminine'] ?? false) ? 'une ' : 'un ').$list['item'];
    }

    /**
     * Les listes d'un écran de l'admin.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function forSection(string $section): array
    {
        return array_filter(self::all(), fn (array $list): bool => $list['section'] === $section);
    }

    /**
     * Les champs d'une liste, avec la mise en forme permise de chaque texte traduit (`format`, voir TextContexts).
     *
     * @param  list<array<string, mixed>>  $fields
     * @return list<array<string, mixed>>
     */
    public static function withFormats(array $fields): array
    {
        return array_map(function (array $field): array {
            if ($field['type'] === 'translated') {
                $field['format'] = isset($field['text_key']) ? TextContexts::format($field['text_key']) : TextContexts::PLAIN;
            }
            if ($field['type'] === 'repeater') {
                $field['fields'] = self::withFormats($field['fields']);
            }

            return $field;
        }, $fields);
    }

    /** Le type de liste d'un élément. */
    public static function typeOf(Model $item): ?string
    {
        foreach (self::all() as $type => $list) {
            if ($item instanceof $list['model']) {
                return $type;
            }
        }

        return null;
    }
}
