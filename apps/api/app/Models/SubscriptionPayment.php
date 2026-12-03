<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Paiement d'un abonnement restaurateur (mode démo, ADR-035).
 *
 * Le montant vient toujours du plan relu en base. `method` vaut `demo` tant
 * que FedaPay n'est pas branché sur les abonnements.
 */
class SubscriptionPayment extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'restaurant_id',
        'subscription_id',
        'plan_id',
        'provider',
        'merchant_reference',
        'status',
        'amount',
        'currency',
        'method',
        'paid_at',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'integer',
            'paid_at' => 'datetime',
        ];
    }

    public function restaurant(): BelongsTo
    {
        return $this->belongsTo(Restaurant::class);
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }
}
