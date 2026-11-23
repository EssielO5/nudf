<?php

declare(strict_types=1);

namespace App\Models;

use App\Analytics\AnalyticsEventType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Événement d'analyse append-only (ticket #48).
 *
 * Aucune mise à jour ni suppression applicative : le journal est une source
 * immuable pour les agrégats.
 */
class AnalyticsEvent extends Model
{
    protected $fillable = [
        'restaurant_id',
        'type',
        'subject_type',
        'subject_id',
        'metadata',
        'occurred_at',
    ];

    protected function casts(): array
    {
        return [
            'type' => AnalyticsEventType::class,
            'metadata' => 'array',
            'occurred_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(static function (): never {
            throw new \LogicException('Les événements d\'analyse sont append-only.');
        });

        static::deleting(static function (): never {
            throw new \LogicException('Les événements d\'analyse sont append-only.');
        });
    }

    public function restaurant(): BelongsTo
    {
        return $this->belongsTo(Restaurant::class);
    }
}
