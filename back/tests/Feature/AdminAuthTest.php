<?php

namespace Tests\Feature;

use App\Models\Admin;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\PersonalAccessToken;
use Tests\TestCase;

class AdminAuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_admin_logs_in_with_the_right_password_and_gets_a_token(): void
    {
        $admin = Admin::factory()->create(['email' => 'gerant@exemple.mg']);

        $response = $this->postJson('/api/admin/login', ['email' => 'gerant@exemple.mg', 'password' => 'mot-de-passe-solide']);

        $response->assertOk()
            ->assertJsonPath('admin.email', 'gerant@exemple.mg')
            ->assertJsonPath('idle_minutes', 40)
            ->assertJsonMissingPath('admin.password');
        $this->withToken($response->json('token'))->getJson('/api/admin/me')->assertOk()->assertJsonPath('admin.id', $admin->id);
    }

    public function test_a_wrong_password_is_refused_with_a_message(): void
    {
        Admin::factory()->create(['email' => 'gerant@exemple.mg']);

        $this->postJson('/api/admin/login', ['email' => 'gerant@exemple.mg', 'password' => 'mauvais'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.email.0', 'Adresse e-mail ou mot de passe incorrect.');
        $this->postJson('/api/admin/login', ['email' => 'inconnu@exemple.mg', 'password' => 'mot-de-passe-solide'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.email.0', 'Adresse e-mail ou mot de passe incorrect.');
        $this->assertSame(0, PersonalAccessToken::query()->count());
    }

    public function test_login_attempts_are_limited(): void
    {
        foreach (range(1, 6) as $attempt) {
            $this->postJson('/api/admin/login', ['email' => 'x@exemple.mg', 'password' => 'mauvais'])->assertUnprocessable();
        }

        $this->postJson('/api/admin/login', ['email' => 'x@exemple.mg', 'password' => 'mauvais'])
            ->assertTooManyRequests()
            ->assertJsonPath('message', 'Trop de tentatives de connexion. Patientez une minute avant de réessayer.');
    }

    public function test_the_admin_api_requires_a_session(): void
    {
        $this->getJson('/api/admin/me')->assertUnauthorized();
        $this->withToken('1|faux')->getJson('/api/admin/me')->assertUnauthorized();
    }

    public function test_logging_out_closes_the_session(): void
    {
        $token = Admin::factory()->create()->createToken(Admin::TOKEN_NAME)->plainTextToken;

        $this->withToken($token)->postJson('/api/admin/logout')->assertOk();

        $this->assertSame(0, PersonalAccessToken::query()->count());
    }

    public function test_a_session_left_idle_is_closed(): void
    {
        $token = Admin::factory()->create()->createToken(Admin::TOKEN_NAME);
        $token->accessToken->forceFill(['last_used_at' => now()->subMinutes(41)])->save();

        $this->withToken($token->plainTextToken)->getJson('/api/admin/me')->assertUnauthorized();
    }

    public function test_an_active_session_stays_open_but_not_beyond_eight_hours(): void
    {
        $token = Admin::factory()->create()->createToken(Admin::TOKEN_NAME);
        $token->accessToken->forceFill(['last_used_at' => now()->subMinutes(39)])->save();
        $this->withToken($token->plainTextToken)->getJson('/api/admin/me')->assertOk();

        $this->travel(481)->minutes();
        $token->accessToken->forceFill(['last_used_at' => now()->subMinute()])->save();
        $this->app['auth']->forgetGuards();
        $this->withToken($token->plainTextToken)->getJson('/api/admin/me')->assertUnauthorized();
    }

    public function test_the_command_creates_an_admin_then_changes_the_password(): void
    {
        $this->artisan('admin:create', ['email' => 'Gerant@Exemple.mg', '--name' => 'Gérant', '--password' => 'premier-mot-de-passe'])
            ->expectsOutput('Compte gerant@exemple.mg créé.')
            ->assertSuccessful();
        $admin = Admin::query()->where('email', 'gerant@exemple.mg')->firstOrFail();
        $admin->createToken(Admin::TOKEN_NAME);

        $this->artisan('admin:create', ['email' => 'gerant@exemple.mg', '--password' => 'second-mot-de-passe'])->assertSuccessful();

        $this->postJson('/api/admin/login', ['email' => 'gerant@exemple.mg', 'password' => 'second-mot-de-passe'])->assertOk();
        $this->assertSame(1, $admin->tokens()->count());
        $this->assertSame('Gérant', $admin->fresh()->name);
    }

    public function test_the_command_refuses_a_short_password(): void
    {
        $this->artisan('admin:create', ['email' => 'gerant@exemple.mg', '--name' => 'Gérant', '--password' => 'court'])
            ->expectsOutput('Le mot de passe doit faire au moins 10 caractères.')
            ->assertFailed();
        $this->assertSame(0, Admin::query()->count());
    }
}
