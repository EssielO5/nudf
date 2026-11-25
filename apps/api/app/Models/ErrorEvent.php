<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Erreur du journal local (ticket #56, ADR-021).
 *
 * Lecture seule : l'écriture passe par `ErrorRecorder` puis
 * `WriteErrorEvent`, et la purge `errors:prune` par le query builder. L'écran
 * admin de l'issue #58 lira ce modèle ; aucune écriture applicative n'est
 * permise.
 */
class ErrorEvent extends Model
{
    /**
     * Aucun champ n'est mass-assignable depuis une requête.
     */
    protected $guarded = ['*'];

    /**
     * Trace et contexte ne sortent pas par défaut d'une sérialisation ; un
     * futur écran admin devra les exposer explicitement et sous rôle admin.
     *
     * @var list<string>
     */
    protected $hidden = [
        'request',
        'trace',
    ];

    protected function casts(): array
    {
        return [
            'request' => 'array',
            'occurred_at' => 'datetime',
            'line' => 'integer',
            'user_id' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::updating(static function (): never {
            throw new \LogicException('Le journal d\'erreurs est en lecture seule.');
        });

        static::deleting(static function (): never {
            throw new \LogicException('Le journal d\'erreurs est en lecture seule.');
        });
    }
}
