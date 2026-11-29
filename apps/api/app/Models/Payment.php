<?php

declare(strict_types=1);

namespace App\Models;

use App\Payments\PaymentMethod;
use App\Payments\PaymentStatus;
use App\Payments\RefundStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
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
        'method',
        'settlement_id',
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
            'settlement_id' => 'integer',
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

    public function refunds(): HasMany
    {
        return $this->hasMany(Refund::class)->orderBy('id');
    }

    public function settlement(): BelongsTo
    {
        return $this->belongsTo(Settlement::class);
    }

    public function methodEnum(): PaymentMethod
    {
        return PaymentMethod::tryFrom((string) $this->method) ?? PaymentMethod::Other;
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

    /**
     * Montant déjà engagé par des remboursements qui ne sont pas des échecs.
     * Un remboursement échoué ne consomme pas le montant remboursable.
     */
    public function reservedRefundAmount(): int
    {
        return (int) $this->refunds()
            ->whereIn('status', RefundStatus::reservedValues())
            ->sum('amount');
    }

    public function refundableAmount(): int
    {
        return max(0, (int) $this->amount - $this->reservedRefundAmount());
    }
}
