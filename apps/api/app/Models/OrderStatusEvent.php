<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Transition du cycle de vie d'une commande (ticket #73, ADR-028).
 *
 * Le statut en base reste l'ENUM historique (mapping ADR-028) ; cette table
 * conserve l'action métier (`accepted`, `rejected`, `cancelled`, `expired`…),
 * l'acteur et le motif. Elle est la source du suivi client détaillé et de la
 * reconstitution d'un litige.
 */
class OrderStatusEvent extends Model
{
    protected $fillable = [
        'order_id',
        'action',
        'from_status',
        'to_status',
        'actor_type',
        'actor_id',
        'reason',
    ];

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}
