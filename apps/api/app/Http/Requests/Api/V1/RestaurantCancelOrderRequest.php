<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Annulation d'une commande acceptée par le restaurant (ticket #73).
 *
 * Après acceptation, le client ne peut plus annuler : l'annulation passe par
 * le restaurant, avec un motif affiché dans le suivi.
 */
class RestaurantCancelOrderRequest extends FormRequest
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
            'reason' => ['required', 'string', 'min:3', 'max:500'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'reason.required' => 'Le motif de l\'annulation est obligatoire.',
            'reason.min' => 'Le motif de l\'annulation doit contenir au moins 3 caractères.',
            'reason.max' => 'Le motif de l\'annulation ne peut pas dépasser 500 caractères.',
        ];
    }
}
