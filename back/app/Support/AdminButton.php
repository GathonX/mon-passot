<?php

namespace App\Support;

/**
 * Le bouton « Modifier » que l'administrateur connecté voit sur le site public (front/admin/js/site.js). La page n'en
 * contient que ce petit script : sans connexion à l'administration sur cet appareil, rien n'est téléchargé ni affiché.
 */
class AdminButton
{
    /**
     * @param  string  $page  l'adresse de la page, sans .html (« Accueil »)
     */
    public static function script(string $page): string
    {
        return '<script>(function(){try{if(!localStorage.getItem("passot-admin-token"))return;var s=document.createElement("script");'
            .'s.type="module";s.src="/admin/js/site.js";s.dataset.adminPage="'.e($page).'";document.body.appendChild(s)}catch(e){}})();</script>';
    }
}
