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
    /**
     * Journal en lecture seule : aucun champ n'est mass-assignable. L'écriture
     * passe par `AuditRecorder` puis `WriteAuditEvent`, jamais par `create()`
     * ou `fill()` depuis une requête.
     */
    protected $guarded = ['*'];

    /**
     * IP et user agent ne sortent pas par défaut d'une sérialisation ; un
     * futur écran admin devra les exposer explicitement via un Resource.
     *
     * @var list<string>
     */
    protected $hidden = [
        'ip_address',
        'user_agent',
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
