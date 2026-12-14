<?php

namespace Tests\Concerns;

use App\Models\Admin;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\URL;
use Laravel\Sanctum\Sanctum;

/**
 * Pour les tests de l'administration : être connecté, envoyer une vraie petite image, ouvrir l'aperçu.
 */
trait ActsAsAdmin
{
    protected function signIn(): Admin
    {
        $admin = Admin::factory()->create();
        Sanctum::actingAs($admin);

        return $admin;
    }

    /** Une vraie image JPEG (copie d'une image du site) : GD n'est pas nécessaire. */
    protected function jpeg(string $name = 'photo.jpg'): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'img');
        copy(base_path('../front/Follio/Img/Produits/Sculpture.jpg'), $path);

        return new UploadedFile($path, $name, 'image/jpeg', null, true);
    }

    /** Le HTML d'une page en aperçu (brouillons appliqués). */
    protected function preview(string $page): string
    {
        $url = URL::temporarySignedRoute('page', now()->addMinutes(30), ['page' => $page, 'apercu' => 1], absolute: false);

        return $this->get($url)->assertOk()->getContent();
    }
}
