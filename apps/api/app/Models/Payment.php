<?php

declare(strict_types=1);

namespace App\Models;

use App\Payments\PaymentStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Tentative de paiement d'une commande (ticket #82, ADR-032).
 *
 * Le montant et la devise sont recopiés depuis la commande par le service,
 * jamais fournis par le client. Une commande peut avoir plusieurs tentatives,
 * mais une seule active (`pending` ou `approved`) grâce à un index partiel.
 */
class Payment extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'order_id',
        'provider',
        'merchant_reference',
        'provider_reference',
        'status',
        'amount',
        'currency',
        'checkout_url',
        'expires_at',
        'paid_at',
        'failed_at',
        'refunded_at',
        'refund_required_at',
        'metadata',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'integer',
            'expires_at' => 'datetime',
            'paid_at' => 'datetime',
            'failed_at' => 'datetime',
            'refunded_at' => 'datetime',
            'refund_required_at' => 'datetime',
            'metadata' => 'array',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function statusEnum(): PaymentStatus
    {
        return PaymentStatus::from((string) $this->status);
    }

    public function isSuccessful(): bool
    {
        return $this->statusEnum()->isSuccessful();
    }

    public function requiresRefund(): bool
    {
        return $this->refund_required_at !== null;
    }
}
