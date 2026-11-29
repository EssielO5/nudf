<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Webhook de paiement reçu et dédupliqué (ticket #82, ADR-032).
 *
 * `provider_event_id` est unique par prestataire. Le payload a déjà été
 * expurgé par l'adaptateur : aucune donnée personnelle ni carte n'est
 * conservée. Aucun endpoint ne met à jour ou ne supprime un événement.
 */
class PaymentEvent extends Model
{
    protected $fillable = [
        'payment_id',
        'provider',
        'provider_event_id',
        'event_type',
        'provider_reference',
        'merchant_reference',
        'status',
        'amount',
        'currency',
        'payload',
        'rejection_reason',
        'processed_at',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'integer',
            'payload' => 'array',
            'processed_at' => 'datetime',
        ];
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }
}
