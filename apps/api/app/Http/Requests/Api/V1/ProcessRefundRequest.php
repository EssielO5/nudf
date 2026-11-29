<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use App\Http\Requests\Concerns\RejectsCardData;
use App\Rules\NoCardNumber;
use App\Rules\NoControlCharacters;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Clôture manuelle d'un remboursement (ticket #84).
 *
 * L'admin confirme un virement ou un payout externe, ou marque l'échec. Une
 * référence de prestataire ou de virement peut être conservée pour la
 * réconciliation, jamais une donnée carte.
 */
class ProcessRefundRequest extends FormRequest
{
    use RejectsCardData;

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $reference = $this->input('provider_reference');

        if (is_string($reference)) {
            $this->merge(['provider_reference' => trim($reference)]);
        }
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'status' => ['required', 'string', Rule::in(['completed', 'failed'])],
            'provider_reference' => [
                'nullable',
                'string',
                'max:120',
                new NoCardNumber,
                new NoControlCharacters,
            ],
            ...$this->cardFieldRules(),
        ];
    }
}
