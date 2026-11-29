<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\SubscriptionStatus;
use Database\Factories\SubscriptionFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Abonnement d'un restaurant (ADR-020, ADR-033).
 *
 * `plan_id` est la source de vérité. L'ancienne colonne ENUM `plan` reste en
 * base comme trace historique : le domaine ne la lit plus. Un restaurant sans
 * ligne active reçoit le plan gratuit à la lecture.
 */
class Subscription extends Model
{
    /** @use HasFactory<SubscriptionFactory> */
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'restaurant_id',
        'plan_id',
        'starts_at',
        'ends_at',
        'is_active',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'is_active' => 'boolean',
            'status' => SubscriptionStatus::class,
        ];
    }

    public function restaurant(): BelongsTo
    {
        return $this->belongsTo(Restaurant::class);
    }

    /**
     * Relation vers le plan. Le nom `planRecord` évite le conflit avec
     * l'ancienne colonne ENUM `plan`, qui reste un attribut Eloquent
     * historique et n'est plus lue par le domaine.
     */
    public function planRecord(): BelongsTo
    {
        return $this->belongsTo(Plan::class, 'plan_id');
    }

    /**
     * Abonnement effectivement actif aujourd'hui.
     *
     * Les statuts `trialing` et `active` restent actifs tant que la date de fin
     * est nulle ou future. Les autres statuts ne bloquent rien pendant le
     * pilote, mais ne doivent pas être présentés comme actifs.
     */
    public function isCurrent(): bool
    {
        if (! $this->is_active) {
            return false;
        }

        if (! in_array($this->status, [SubscriptionStatus::Trialing, SubscriptionStatus::Active], true)) {
            return false;
        }

        return $this->ends_at === null || $this->ends_at->isFuture();
    }
}
