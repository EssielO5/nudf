<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

/**
 * Annulation d'une commande acceptée par le restaurant (ticket #73).
 *
 * Après acceptation, le client ne peut plus annuler : l'annulation passe par
 * le restaurant, avec un motif affiché dans le suivi.
 */
final class RestaurantCancelOrderRequest extends OrderReasonRequest
{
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
