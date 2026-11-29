<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Commande minimale de la page de retour de paiement (revue sécurité #83).
 *
 * Seuls le statut, la référence et les indicateurs nécessaires au suivi sont
 * exposés. Le nom, le téléphone, l'adresse, les notes, les lignes, le
 * restaurant et `payment_start_url` restent hors de cette réponse : une URL
 * signée ne doit pas devenir un bearer de PII.
 */
final class PaymentOrderResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'reference' => (string) $this->reference,
            'status' => (string) $this->status,
            'is_guest' => $this->client_id === null,
            'payment_status' => (string) $this->payment_status,
            'paid_at' => $this->paid_at?->toISOString(),
        ];
    }
}
