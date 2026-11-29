<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Reversement à un restaurant (ticket #84, ADR-019).
 *
 * `gross_amount` couvre les paiements retenus, `fee_amount` les frais FedaPay
 * calculés par la configuration et `net_amount` le montant versé. Les
 * paiements rattachés ne peuvent plus entrer dans un second reversement.
 */
class Settlement extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'restaurant_id',
        'reference',
        'gross_amount',
        'fee_amount',
        'net_amount',
        'currency',
        'payment_count',
        'period_start',
        'period_end',
        'recorded_by',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'gross_amount' => 'integer',
            'fee_amount' => 'integer',
            'net_amount' => 'integer',
            'payment_count' => 'integer',
            'period_start' => 'date',
            'period_end' => 'date',
        ];
    }

    public function restaurant(): BelongsTo
    {
        return $this->belongsTo(Restaurant::class)->withTrashed();
    }
}
