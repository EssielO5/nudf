<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1\Auth;

use App\Support\PhoneNumber;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

/**
 * Inscription publique (tickets #59 et #74, ADR-026 et ADR-030).
 *
 * Le rôle public est `restaurant` par défaut, ou `client` sur demande
 * explicite : aucune inscription `admin` n'est possible. Un restaurateur donne
 * email et téléphone. Un client peut n'en donner qu'un des deux : au moins un
 * identifiant de connexion lui est demandé. Les doublons sont traités par le
 * contrôleur en 409, après validation du format.
 */
class RegisterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $email = $this->input('email');
        $phone = $this->input('phone');

        $this->merge([
            'name' => is_string($this->input('name')) ? trim($this->input('name')) : $this->input('name'),
            'email' => is_string($email) ? mb_strtolower(trim($email)) : $email,
            'phone' => is_string($phone) ? PhoneNumber::normalize($phone) : $phone,
        ]);
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        $isClient = $this->input('role') === 'client';

        return [
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'email' => $isClient
                ? [
                    'nullable',
                    'string',
                    'email:rfc',
                    'max:254',
                    Rule::requiredIf(fn (): bool => blank($this->input('phone'))),
                ]
                : ['required', 'string', 'email:rfc', 'max:254'],
            'phone' => $isClient
                ? [
                    'nullable',
                    'string',
                    'regex:/^\+[1-9]\d{7,14}$/',
                    Rule::requiredIf(fn (): bool => blank($this->input('email'))),
                ]
                : ['required', 'string', 'regex:/^\+[1-9]\d{7,14}$/'],
            'password' => ['required', 'string', 'confirmed', Password::min(10)->max(255)],
            'role' => ['sometimes', Rule::in(['client', 'restaurant'])],
            'locale' => ['sometimes', Rule::in(['fr', 'en'])],
            'device_name' => ['sometimes', 'string', 'max:100'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'Le nom est obligatoire.',
            'name.min' => 'Le nom doit contenir au moins 2 caractères.',
            'name.max' => 'Le nom ne peut pas dépasser 120 caractères.',
            'email.required' => 'L\'adresse e-mail est obligatoire.',
            'email.email' => 'L\'adresse e-mail est invalide.',
            'email.max' => 'L\'adresse e-mail ne peut pas dépasser 254 caractères.',
            'phone.required' => 'Le numéro de téléphone est obligatoire.',
            'phone.regex' => 'Le numéro de téléphone doit être au format international, par exemple +229 01 23 45 67 89.',
            'password.required' => 'Le mot de passe est obligatoire.',
            'password.confirmed' => 'Les mots de passe ne correspondent pas.',
            'password.min' => 'Le mot de passe doit contenir au moins :min caractères.',
            'password.max' => 'Le mot de passe ne peut pas dépasser 255 caractères.',
            'role.in' => 'Le rôle demandé est invalide.',
        ];
    }
}
