<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Auth;

use App\Support\PhoneNumber;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Connexion par email ou téléphone (ticket #59).
 *
 * Le format de l'identifiant n'est volontairement pas validé : un identifiant
 * inconnu et un mot de passe erroné doivent produire exactement la même
 * réponse, sans indice sur l'existence d'un compte.
 */
class LoginRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $identifier = $this->input('identifier');

        if (! is_string($identifier)) {
            return;
        }

        $identifier = trim($identifier);

        $this->merge([
            'identifier' => str_contains($identifier, '@')
                ? mb_strtolower($identifier)
                : PhoneNumber::normalize($identifier),
        ]);
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'identifier' => ['required', 'string', 'max:254'],
            'password' => ['required', 'string', 'max:255'],
            'device_name' => ['sometimes', 'string', 'max:100'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'identifier.required' => 'L\'email ou le téléphone est obligatoire.',
            'identifier.max' => 'L\'identifiant ne peut pas dépasser 254 caractères.',
            'password.required' => 'Le mot de passe est obligatoire.',
            'password.max' => 'Le mot de passe ne peut pas dépasser 255 caractères.',
        ];
    }
}
