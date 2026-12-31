<?php

namespace App\Support\Admin;

/**
 * Les messages d'erreur de l'administration, en français (le projet n'a pas de fichiers de langue).
 */
final class ValidationMessages
{
    /** @var array<string, string|array<string, string>> */
    public const array FRENCH = [
        'required' => 'Ce champ est obligatoire.',
        'required_without' => 'Ce champ est obligatoire.',
        'string' => 'Ce champ doit être un texte.',
        'array' => 'Format invalide.',
        'integer' => 'Indiquez un nombre entier (sans lettres ni espaces).',
        'email' => 'Cette adresse e-mail n\'est pas valide.',
        'url' => 'Cette adresse web n\'est pas valide : elle doit commencer par https://',
        'regex' => 'Format invalide.',
        'image' => 'Le fichier doit être une image.',
        'mimes' => 'Formats acceptés : JPG, PNG, WebP ou GIF.',
        'uploaded' => 'L\'image n\'a pas pu être envoyée : elle est peut-être trop lourde.',
        'in' => 'Valeur non autorisée.',
        'boolean' => 'Valeur invalide.',
        'list' => 'Format invalide.',
        'max' => [
            'string' => 'Trop long : :max caractères au plus.',
            'file' => 'Image trop lourde : :max ko au plus.',
            'array' => ':max éléments au plus.',
            'numeric' => ':max au plus.',
        ],
        'min' => [
            'string' => 'Trop court : :min caractères au moins.',
            'array' => ':min élément(s) au moins.',
            'numeric' => ':min au moins.',
            'file' => ':min ko au moins.',
        ],
    ];

    /** Règles d'une image envoyée depuis l'admin (l'admin la réduit avant l'envoi). */
    public const array IMAGE_RULES = ['image', 'mimes:jpg,jpeg,png,webp,gif', 'max:6144'];
}
