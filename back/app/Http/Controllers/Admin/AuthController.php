<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\LoginRequest;
use App\Models\Admin;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/**
 * Connexion à l'administration : un jeton d'API (Sanctum) par session ouverte.
 */
class AuthController extends Controller
{
    /**
     * Vérifie l'adresse et le mot de passe, et renvoie un jeton pour les appels suivants.
     */
    public function login(LoginRequest $request): JsonResponse
    {
        $admin = Admin::query()->where('email', $request->validated('email'))->first();

        if (! $admin || ! Hash::check($request->validated('password'), $admin->password)) {
            throw ValidationException::withMessages(['email' => 'Adresse e-mail ou mot de passe incorrect.']);
        }

        // Les sessions expirées de ce compte ne servent plus : on les efface.
        $admin->tokens()->where('created_at', '<', now()->subMinutes((int) config('sanctum.expiration')))->delete();

        return response()->json([
            'token' => $admin->createToken(Admin::TOKEN_NAME)->plainTextToken,
            ...$this->account($admin),
        ]);
    }

    /**
     * Ferme la session en cours.
     */
    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json(['message' => 'Vous êtes déconnecté.']);
    }

    /**
     * Le compte connecté : vérifie la session au chargement de l'admin, et la garde active (voir AppServiceProvider).
     */
    public function me(Request $request): JsonResponse
    {
        return response()->json($this->account($request->user()));
    }

    /**
     * @return array{admin: array{id: int, name: string, email: string}, idle_minutes: int}
     */
    private function account(Admin $admin): array
    {
        return [
            'admin' => $admin->only(['id', 'name', 'email']),
            'idle_minutes' => (int) config('admin.idle_logout_minutes'),
        ];
    }
}
