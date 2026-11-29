<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use App\Http\Requests\Concerns\RejectsCardData;
use App\Rules\NoCardNumber;
use App\Rules\NoControlCharacters;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Demande admin de remboursement (ticket #84, ADR-019).
 *
 * Le corps ne porte que le montant, le motif et une clé d'idempotence. Toute
 * donnée carte est explicitement refusée : elle n'a aucune raison d'entrer
 * dans l'API et ne doit jamais être stockée ni journalisée.
 */
class StoreRefundRequest extends FormRequest
{
    use RejectsCardData;

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        foreach (['reason', 'idempotency_key'] as $field) {
            $value = $this->input($field);

            if (is_string($value)) {
                $this->merge([$field => trim($value)]);
            }
        }
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'amount' => ['required', 'integer', 'min:1', 'multiple_of:100'],
            'reason' => [
                'required',
                'string',
                'min:3',
                'max:500',
                new NoCardNumber,
                new NoControlCharacters,
            ],
            'idempotency_key' => [
                'required',
                'string',
                'min:8',
                'max:64',
                'regex:/^[A-Za-z0-9._-]+$/',
            ],
            ...$this->cardFieldRules(),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'amount.required' => 'Le montant du remboursement est obligatoire.',
            'amount.integer' => 'Le montant doit être exprimé en centimes entiers.',
            'amount.min' => 'Le montant du remboursement doit être positif.',
            'amount.multiple_of' => 'Le montant doit être un nombre entier de francs CFA.',
            'reason.required' => 'Le motif du remboursement est obligatoire.',
            'reason.min' => 'Le motif doit contenir au moins 3 caractères.',
            'reason.max' => 'Le motif ne peut pas dépasser 500 caractères.',
            'idempotency_key.required' => 'La clé d\'idempotence est obligatoire.',
            'idempotency_key.regex' => 'La clé d\'idempotence contient des caractères interdits.',
        ];
    }
}
