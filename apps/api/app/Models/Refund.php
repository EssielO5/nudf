<?php

declare(strict_types=1);

namespace App\Models;

use App\Payments\PaymentMethod;
use App\Payments\RefundStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Demande de remboursement d'un paiement (ticket #84, ADR-019).
 *
 * Le montant, la devise et le moyen sont recopiés depuis le paiement par le
 * service. Le motif reste en base pour le support ; l'audit n'en garde que la
 * présence et la longueur. Aucune donnée carte n'est stockée.
 */
class Refund extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'payment_id',
        'reference',
        'idempotency_key_hash',
        'status',
        'channel',
        'method',
        'amount',
        'currency',
        'reason',
        'provider_reference',
        'failure_reason',
        'requested_by',
        'processed_by',
        'processed_at',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'integer',
            'requested_by' => 'integer',
            'processed_by' => 'integer',
            'processed_at' => 'datetime',
        ];
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    public function methodEnum(): PaymentMethod
    {
        return PaymentMethod::tryFrom((string) $this->method) ?? PaymentMethod::Other;
    }

    public function statusEnum(): RefundStatus
    {
        return RefundStatus::from((string) $this->status);
    }

    public function isOpen(): bool
    {
        return RefundStatus::isOpenValue((string) $this->status);
    }
}
