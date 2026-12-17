<?php

namespace App\Http\Requests\Admin;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * « Mon compte » : le nom, l'adresse e-mail et, au choix, un nouveau mot de passe. Le mot de passe actuel est demandé
 * pour tout changement (quelqu'un qui trouverait la session ouverte ne peut pas s'approprier le compte).
 */
class UpdateAccountRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'name' => trim((string) $this->input('name')),
            'email' => strtolower(trim((string) $this->input('email'))),
        ]);
    }

    /**
     * Mêmes limites que la commande admin:create (10 caractères au moins pour le mot de passe).
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'string', 'email', 'max:150', Rule::unique('admins', 'email')->ignore($this->user()->id)],
            'current_password' => ['required', 'string'],
            'password' => ['nullable', 'string', 'min:10', 'max:255', 'confirmed'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'Indiquez votre nom.',
            'name.max' => 'Trop long : 100 caractères au plus.',
            'email.required' => 'Indiquez votre adresse e-mail.',
            'email.email' => 'Cette adresse e-mail n\'est pas valide.',
            'email.max' => 'Trop long : 150 caractères au plus.',
            'email.unique' => 'Cette adresse e-mail est déjà celle d\'un autre compte.',
            'current_password.required' => 'Indiquez votre mot de passe actuel pour confirmer.',
            'password.min' => 'Le nouveau mot de passe doit faire au moins 10 caractères.',
            'password.max' => 'Trop long : 255 caractères au plus.',
            'password.confirmed' => 'Les deux nouveaux mots de passe ne sont pas identiques.',
        ];
    }
}
