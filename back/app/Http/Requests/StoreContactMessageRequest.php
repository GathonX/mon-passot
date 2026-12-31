<?php

namespace App\Http\Requests;

use App\Models\ContactMessage;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

/**
 * Formulaire de la page Contact. Les limites sont les mêmes que celles du HTML
 * (minlength / maxlength des champs de front/Contact.html).
 */
class StoreContactMessageRequest extends FormRequest
{
    /**
     * Règle qui a échoué => code d'erreur traduit par la page Contact
     * (err_required, err_email, err_too_short, err_too_long dans ses traductions).
     *
     * @var array<string, string>
     */
    private const ERROR_CODES = [
        'Required' => 'required',
        'Email' => 'email',
        'Min' => 'too_short',
        'Max' => 'too_long',
    ];

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:2', 'max:100'],
            'email' => ['required', 'string', 'email:filter', 'max:150'],
            'subject' => ['required', 'string', 'min:2', 'max:150'],
            'message' => ['required', 'string', 'min:10', 'max:5000'],
            // Celle de la page : un navigateur qui la traduit y met la sienne (« zh-Hant »).
            'lang' => ['nullable', 'string', 'max:35'],
            'website' => ['nullable'],
        ];
    }

    /** Langue du visiteur, seulement si c'est une langue du site. */
    public function visitorLanguage(): ?string
    {
        $lang = $this->input('lang');

        return in_array($lang, ContactMessage::LANGUAGES, true) ? $lang : null;
    }

    /** Champ invisible rempli : c'est un robot. */
    public function isFromRobot(): bool
    {
        return $this->filled('website');
    }

    /**
     * Réponse au format attendu par la page Contact : un code par champ en erreur.
     */
    protected function failedValidation(Validator $validator): void
    {
        $errors = [];
        foreach ($validator->failed() as $field => $failedRules) {
            $rule = array_key_first($failedRules);
            $errors[$field] = self::ERROR_CODES[$rule] ?? 'required';
        }

        throw new HttpResponseException(response()->json([
            'success' => false,
            'code' => 'validation',
            'errors' => $errors,
            'message' => 'Veuillez corriger les champs indiqués.',
        ], 422));
    }
}
