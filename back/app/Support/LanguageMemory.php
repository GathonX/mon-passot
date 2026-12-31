<?php

namespace App\Support;

/**
 * La langue choisie par le visiteur reste la même sur toutes les pages. La page carte la gardait déjà sur l'appareil
 * (« nosybe-lang ») ; les autres pages s'ouvraient toujours en français. Ce script, ajouté en bas de chaque page, garde le
 * choix fait dans leur menu des langues et le refait à l'ouverture, comme un clic du visiteur : tout ce que la page
 * traduit à ce moment-là suit (textes, drapeau, messages du formulaire). Sans choix, la page reste en français.
 */
class LanguageMemory
{
    /** « pageshow » : avec le bouton « précédent », le navigateur ressort la page telle qu'elle était, dans l'ancienne langue. */
    public const string SCRIPT = '<script>(function(){var key="nosybe-lang";function option(lang){'
        .'return Array.prototype.find.call(document.querySelectorAll(".lang-option"),function(o){return o.dataset.lang===lang})}'
        .'function restore(){try{var lang=localStorage.getItem(key),o=lang&&lang!==document.documentElement.lang&&option(lang);if(o)o.click()}catch(e){}}'
        .'document.addEventListener("click",function(event){var o=event.target.closest&&event.target.closest(".lang-option");'
        .'if(o)try{localStorage.setItem(key,o.dataset.lang)}catch(e){}},true);'
        .'restore();addEventListener("pageshow",function(event){if(event.persisted)restore()})})();</script>';
}
