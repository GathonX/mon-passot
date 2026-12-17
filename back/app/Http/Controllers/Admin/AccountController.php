<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UpdateAccountRequest;
use App\Models\Admin;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * « Mon compte » : changer son nom, son adresse e-mail (celle de la connexion) et son mot de passe.
 */
class AccountController extends Controller
{
    /**
     * Enregistre le compte. Un nouveau mot de passe ferme les autres sessions ouvertes (sur un autre ordinateur,
     * un téléphone...) ; celle-ci reste ouverte.
     */
    public function update(UpdateAccountRequest $request): JsonResponse
    {
        /** @var Admin $admin */
        $admin = $request->user();

        if (! Hash::check($request->validated('current_password'), $admin->password)) {
            throw ValidationException::withMessages(['current_password' => 'Mot de passe actuel incorrect.']);
        }

        $admin->fill($request->safe()->only(['name', 'email']));
        $passwordChanged = filled($request->validated('password'));

        if ($passwordChanged) {
            $admin->password = $request->validated('password');
        }

        $admin->save();

        if ($passwordChanged) {
            $current = $admin->currentAccessToken();
            $admin->tokens()
                ->when($current instanceof PersonalAccessToken && $current->exists, fn ($query) => $query->whereKeyNot($current->getKey()))
                ->delete();
        }

        return response()->json([
            'message' => $passwordChanged
                ? 'Votre compte a été mis à jour. Les autres sessions ouvertes avec l\'ancien mot de passe sont fermées.'
                : 'Votre compte a été mis à jour.',
            'admin' => $admin->only(['id', 'name', 'email']),
        ]);
    }
}
