<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Tentatives de connexion par minute (par adresse internet)
    |--------------------------------------------------------------------------
    |
    | Six tentatives par minute et par adresse : assez pour une faute de frappe, trop peu pour deviner un mot de passe.
    |
    */

    'login_attempts_per_minute' => max(1, (int) env('ADMIN_LOGIN_ATTEMPTS_PER_MINUTE', 6)),

    /*
    |--------------------------------------------------------------------------
    | Déconnexion automatique après inactivité
    |--------------------------------------------------------------------------
    |
    | Une session oubliée ouverte (onglet laissé sur un ordinateur) se ferme après ce nombre de minutes sans activité.
    | La page prévient 2 minutes avant et permet de rester connecté. En plus, une session dure au plus
    | SANCTUM_EXPIRATION minutes (8 heures, config/sanctum.php).
    |
    */

    'idle_logout_minutes' => max(3, (int) env('ADMIN_IDLE_LOGOUT_MINUTES', 40)),

];
