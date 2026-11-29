<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use App\Http\Requests\Concerns\RejectsCardData;
use App\Rules\NoCardNumber;
use App\Rules\NoControlCharacters;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Enregistrement d'un reversement restaurant (ticket #84).
 *
 * Le serveur calcule brut, frais et net depuis les paiements approuvés de la
 * période ; l'admin ne fournit jamais un montant. Le corps ne porte que la
 * cible, la période et une note de réconciliation facultative.
 */
class StoreSettlementRequest extends FormRequest
{
    use RejectsCardData;

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $notes = $this->input('notes');

        if (is_string($notes)) {
            $this->merge(['notes' => trim($notes)]);
        }
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'restaurant_id' => ['required', 'integer', 'min:1'],
            'period_start' => ['required', 'date_format:Y-m-d'],
            'period_end' => ['required', 'date_format:Y-m-d', 'after_or_equal:period_start'],
            'notes' => [
                'nullable',
                'string',
                'max:500',
                new NoCardNumber,
                new NoControlCharacters,
            ],
            ...$this->cardFieldRules(),
        ];
    }
}
