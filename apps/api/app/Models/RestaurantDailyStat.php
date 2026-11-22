<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Agregat quotidien d'un restaurant (ticket #48).
 *
 * Recalculable depuis `analytics_events`. Les montants sont en centimes XOF.
 */
class RestaurantDailyStat extends Model
{
    protected $fillable = [
        'restaurant_id',
        'date',
        'views',
        'clicks',
        'orders',
        'revenue',
    ];

    protected function casts(): array
    {
        return [
            'date' => 'date:Y-m-d',
            'views' => 'integer',
            'clicks' => 'integer',
            'orders' => 'integer',
            'revenue' => 'integer',
        ];
    }

    public function restaurant(): BelongsTo
    {
        return $this->belongsTo(Restaurant::class);
    }
}
