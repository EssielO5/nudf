<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Builders\AuditEventBuilder;
use Illuminate\Database\Eloquent\Model;

/**
 * Événement du journal d'audit métier (ticket #55, ADR-021).
 *
 * Le journal est append-only : aucune mise à jour ni suppression applicative,
 * unitaire ou massive. La purge planifiée `audit:prune` est la seule exception
 * documentée et passe par le query builder, sans modèle, uniquement au-delà
 * de la rétention.
 */
class AuditEvent extends Model
{
    protected $fillable = [
        'actor_type',
        'actor_id',
        'type',
        'subject_type',
        'subject_id',
        'before',
        'after',
        'request_id',
        'ip_address',
        'user_agent',
        'occurred_at',
    ];

    protected function casts(): array
    {
        return [
            'before' => 'array',
            'after' => 'array',
            'occurred_at' => 'datetime',
        ];
    }

    public function newEloquentBuilder($query): AuditEventBuilder
    {
        return new AuditEventBuilder($query);
    }

    protected static function booted(): void
    {
        static::updating(static function (): never {
            throw new \LogicException('Le journal d\'audit est append-only.');
        });

        static::deleting(static function (): never {
            throw new \LogicException('Le journal d\'audit est append-only.');
        });
    }
}
