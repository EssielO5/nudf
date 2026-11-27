<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use App\Models\User;
use App\Rules\NoControlCharacters;
use App\Support\PhoneNumber;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Préférences du compte client (ticket #74, ADR-030).
 *
 * Le nom, l'email, le téléphone et la locale sont modifiables. Changer un
 * identifiant de connexion (email ou téléphone) exige le mot de passe actuel :
 * une session volée ne suffit pas à détourner le compte. Un compte garde au
 * moins un identifiant.
 */
class ClientProfileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $merged = [];

        foreach (['name', 'email'] as $field) {
            if (! $this->exists($field)) {
                continue;
            }

            $value = $this->input($field);

            if (is_string($value)) {
                $value = trim($value);
                $merged[$field] = $field === 'email' && $value !== ''
                    ? mb_strtolower($value)
                    : $value;
            }
        }

        if ($this->exists('phone')) {
            $phone = $this->input('phone');
            $merged['phone'] = is_string($phone) && trim($phone) !== ''
                ? PhoneNumber::normalize($phone)
                : null;
        }

        if (array_key_exists('email', $merged) && $merged['email'] === '') {
            $merged['email'] = null;
        }

        $this->merge($merged);
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'string', 'min:2', 'max:120', new NoControlCharacters],
            'email' => ['sometimes', 'nullable', 'string', 'email:rfc', 'max:254'],
            'phone' => ['sometimes', 'nullable', 'string', 'regex:/^\+[1-9]\d{7,14}$/'],
            'locale' => ['sometimes', Rule::in(['fr', 'en'])],
            'current_password' => [
                'nullable',
                'string',
                'max:255',
                Rule::requiredIf(fn (): bool => $this->identifierChanges()),
            ],

            // Champs serveur : refusés plutôt que silencieusement ignorés.
            'id' => ['prohibited'],
            'role' => ['prohibited'],
            'password' => ['prohibited'],
            'email_verified_at' => ['prohibited'],
            'phone_verified_at' => ['prohibited'],
            'created_at' => ['prohibited'],
        ];
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $user = $this->user();

                if (! $user instanceof User) {
                    return;
                }

                $email = $this->exists('email') ? $this->input('email') : $user->email;
                $phone = $this->exists('phone') ? $this->input('phone') : $user->phone;

                if ($email === null && $phone === null) {
                    $validator->errors()->add(
                        'email',
                        'Un compte doit garder au moins un email ou un téléphone.',
                    );
                }
            },
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.min' => 'Le nom doit contenir au moins 2 caractères.',
            'name.max' => 'Le nom ne peut pas dépasser 120 caractères.',
            'email.email' => 'L\'adresse e-mail est invalide.',
            'email.max' => 'L\'adresse e-mail ne peut pas dépasser 254 caractères.',
            'phone.regex' => 'Le numéro de téléphone doit être au format international, par exemple +229 01 23 45 67 89.',
            'locale.in' => 'La langue demandée est invalide.',
            'current_password.required' => 'Le mot de passe actuel est obligatoire pour changer l\'email ou le téléphone.',
            'role.prohibited' => 'Le rôle est déterminé par le serveur.',
            'password.prohibited' => 'Le mot de passe ne se change pas par cette route.',
            'email_verified_at.prohibited' => 'La vérification est déterminée par le serveur.',
            'phone_verified_at.prohibited' => 'La vérification est déterminée par le serveur.',
        ];
    }

    private function identifierChanges(): bool
    {
        $user = $this->user();

        if (! $user instanceof User) {
            return false;
        }

        if ($this->exists('email') && $this->input('email') !== $user->email) {
            return true;
        }

        return $this->exists('phone') && $this->input('phone') !== $user->phone;
    }
}
