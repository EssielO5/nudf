<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use App\Rules\NoControlCharacters;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Motif obligatoire d'un refus ou d'une annulation restaurant (ticket #73).
 *
 * Les deux actions partagent la même validation : un motif court et lisible,
 * borné à 500 caractères. Le texte est affiché au client, jamais recopié dans
 * le journal d'audit.
 */
abstract class OrderReasonRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $reason = $this->input('reason');
        $this->merge([
            'reason' => is_string($reason) ? trim($reason) : $reason,
        ]);
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'reason' => ['required', 'string', 'min:3', 'max:500', new NoControlCharacters],
        ];
    }
}
