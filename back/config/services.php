<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Resend, Postmark, AWS, and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'translation' => [
        // Traduction automatique des textes de l'admin : « mymemory » (gratuit, sans installation), « libretranslate »
        // (serveur LibreTranslate, voir LIBRETRANSLATE_URL) ou « none » (pas de traduction automatique).
        'provider' => env('TRANSLATION_PROVIDER', 'mymemory'),
    ],

    'mymemory' => [
        // Facultatif : avec une adresse e-mail, le quota gratuit passe de 5 000 à 50 000 mots par jour.
        'email' => env('MYMEMORY_EMAIL'),
    ],

    'libretranslate' => [
        'url' => env('LIBRETRANSLATE_URL'),
        'key' => env('LIBRETRANSLATE_API_KEY'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

];
