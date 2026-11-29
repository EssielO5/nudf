<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\PlanFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Offre restaurateur configurable (ADR-020, ADR-033).
 *
 * Le code est stable et unique, le prix est en centimes XOF. Les limites
 * restent informatives pendant le pilote : aucun contrôle d'accès ne les lit.
 */
class Plan extends Model
{
    /** @use HasFactory<PlanFactory> */
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'code',
        'name',
        'price',
        'currency',
        'period',
        'limits',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'price' => 'integer',
            'limits' => 'array',
            'is_active' => 'boolean',
        ];
    }

    public function subscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class);
    }

    public function isFree(): bool
    {
        return $this->price === 0;
    }
}
