<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use App\Rules\NoControlCharacters;
use App\Support\PhoneNumber;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Annulation d'une commande invitée avant acceptation (ticket #73).
 *
 * Le couple référence + téléphone est la preuve d'accès, comme pour le suivi.
 * Le téléphone reste dans le corps JSON, jamais en query string.
 */
class CancelGuestOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $reference = $this->input('reference');
        $phone = $this->input('phone');
        $reason = $this->input('reason');

        $this->merge([
            'reference' => is_string($reference) ? trim($reference) : $reference,
            'phone' => is_string($phone) ? PhoneNumber::normalize($phone) : $phone,
            'reason' => is_string($reason) ? trim($reason) : $reason,
        ]);
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'reference' => ['required', 'string', 'min:6', 'max:40', 'regex:/^[A-Za-z0-9-]+$/'],
            'phone' => ['required', 'string', 'regex:/^\+[1-9]\d{7,14}$/'],
            'reason' => ['nullable', 'string', 'min:3', 'max:500', new NoControlCharacters],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'reference.required' => 'La référence de commande est obligatoire.',
            'reference.regex' => 'La référence de commande est invalide.',
            'phone.required' => 'Le téléphone est obligatoire.',
            'phone.regex' => 'Le téléphone doit être au format international, par exemple +229 01 23 45 67 89.',
            'reason.max' => 'Le motif de l\'annulation ne peut pas dépasser 500 caractères.',
        ];
    }
}
