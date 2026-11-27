<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

/**
 * Refus d'une commande par le restaurant (ticket #73).
 *
 * Le motif est obligatoire et affiché au client dans le suivi. Il est stocké
 * sur la commande et dans `order_status_events`, jamais recopié dans l'audit.
 */
final class RejectOrderRequest extends OrderReasonRequest
{
    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'reason.required' => 'Le motif du refus est obligatoire.',
            'reason.min' => 'Le motif du refus doit contenir au moins 3 caractères.',
            'reason.max' => 'Le motif du refus ne peut pas dépasser 500 caractères.',
        ];
    }
}
