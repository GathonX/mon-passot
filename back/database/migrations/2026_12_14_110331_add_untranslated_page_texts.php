<?php

use App\Models\PageText;
use App\Support\PageTexts;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Ajoute les textes devenus modifiables à l'étape 4 (bouton du menu, bas de page, chiffres, vidéo) :
     * seulement ceux qui ne sont pas encore en base.
     *
     * Le message d'erreur du formulaire de contact citait l'e-mail en dur : il prend le repère {email}
     * (l'e-mail des coordonnées), s'il n'a pas été modifié depuis.
     */
    public function up(): void
    {
        PageTexts::insertMissingDefaults();

        foreach (PageTexts::LANGUAGES as $lang) {
            $column = PageText::column($lang);

            DB::table('page_texts')
                ->where(['page' => 'contact', 'key' => 'msg_server'])
                ->where($column, 'like', '%montpassot@gmail.com%')
                ->update([$column => DB::raw("replace({$column}, 'montpassot@gmail.com', '{email}')")]);
        }
    }

    /**
     * Rien à annuler : les textes restent (ils ne gênent pas et ont pu être modifiés depuis l'admin).
     */
    public function down(): void
    {
        //
    }
};
