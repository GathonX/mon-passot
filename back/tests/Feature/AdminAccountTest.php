<?php

namespace Tests\Feature;

use App\Models\Admin;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\Concerns\ActsAsAdmin;
use Tests\TestCase;

/**
 * « Mon compte » : changer son nom, son adresse e-mail et son mot de passe depuis l'admin.
 */
class AdminAccountTest extends TestCase
{
    use ActsAsAdmin, RefreshDatabase;

    public function test_the_account_requires_a_session(): void
    {
        $this->putJson('/api/admin/account', ['name' => 'X'])->assertUnauthorized();
    }

    public function test_an_admin_changes_the_name_and_email_with_the_current_password(): void
    {
        $this->signIn();

        $this->putJson('/api/admin/account', [
            'name' => '  Gérant du site ',
            'email' => 'Gerant@MontPassot.mg',
            'current_password' => 'mot-de-passe-solide',
        ])->assertOk()
            ->assertJsonPath('message', 'Votre compte a été mis à jour.')
            ->assertJsonPath('admin.name', 'Gérant du site')
            ->assertJsonPath('admin.email', 'gerant@montpassot.mg');

        $this->postJson('/api/admin/login', ['email' => 'gerant@montpassot.mg', 'password' => 'mot-de-passe-solide'])->assertOk();
    }

    public function test_every_change_needs_the_right_current_password(): void
    {
        $admin = $this->signIn();
        $before = $admin->only(['name', 'email']);

        $this->putJson('/api/admin/account', ['name' => 'Autre', 'email' => 'autre@exemple.mg'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.current_password.0', 'Indiquez votre mot de passe actuel pour confirmer.');

        $this->putJson('/api/admin/account', ['name' => 'Autre', 'email' => 'autre@exemple.mg', 'current_password' => 'pas-le-bon'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.current_password.0', 'Mot de passe actuel incorrect.');

        $this->assertSame($before, $admin->fresh()->only(['name', 'email']));
    }

    public function test_the_fields_are_checked_with_french_messages(): void
    {
        $this->signIn();
        Admin::factory()->create(['email' => 'pris@exemple.mg']);

        $this->putJson('/api/admin/account', [
            'name' => '',
            'email' => 'pris@exemple.mg',
            'current_password' => 'mot-de-passe-solide',
            'password' => 'court',
            'password_confirmation' => 'court',
        ])->assertUnprocessable()
            ->assertJsonPath('errors.name.0', 'Indiquez votre nom.')
            ->assertJsonPath('errors.email.0', 'Cette adresse e-mail est déjà celle d\'un autre compte.')
            ->assertJsonPath('errors.password.0', 'Le nouveau mot de passe doit faire au moins 10 caractères.');

        $this->putJson('/api/admin/account', [
            'name' => 'Gérant',
            'email' => 'pas-une-adresse',
            'current_password' => 'mot-de-passe-solide',
            'password' => 'nouveau-mot-de-passe',
            'password_confirmation' => 'autre-mot-de-passe',
        ])->assertUnprocessable()
            ->assertJsonPath('errors.email.0', 'Cette adresse e-mail n\'est pas valide.')
            ->assertJsonPath('errors.password.0', 'Les deux nouveaux mots de passe ne sont pas identiques.');
    }

    public function test_an_empty_new_password_keeps_the_current_one(): void
    {
        $admin = $this->signIn();

        $this->putJson('/api/admin/account', [
            'name' => $admin->name,
            'email' => $admin->email,
            'current_password' => 'mot-de-passe-solide',
            'password' => '',
            'password_confirmation' => '',
        ])->assertOk();

        $this->assertTrue(Hash::check('mot-de-passe-solide', $admin->fresh()->password));
    }

    public function test_a_new_password_closes_the_other_sessions_but_keeps_this_one(): void
    {
        $admin = Admin::factory()->create();
        $here = $admin->createToken(Admin::TOKEN_NAME)->plainTextToken;
        $admin->createToken(Admin::TOKEN_NAME);

        $this->withToken($here)->putJson('/api/admin/account', [
            'name' => $admin->name,
            'email' => $admin->email,
            'current_password' => 'mot-de-passe-solide',
            'password' => 'nouveau-mot-de-passe',
            'password_confirmation' => 'nouveau-mot-de-passe',
        ])->assertOk()->assertJsonPath('message', 'Votre compte a été mis à jour. Les autres sessions ouvertes avec l\'ancien mot de passe sont fermées.');

        $this->assertSame(1, $admin->tokens()->count());
        $this->app['auth']->forgetGuards();
        $this->withToken($here)->getJson('/api/admin/me')->assertOk();
        $this->postJson('/api/admin/login', ['email' => $admin->email, 'password' => 'mot-de-passe-solide'])->assertUnprocessable();
        $this->postJson('/api/admin/login', ['email' => $admin->email, 'password' => 'nouveau-mot-de-passe'])->assertOk();
    }
}
