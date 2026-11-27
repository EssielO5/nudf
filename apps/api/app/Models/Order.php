<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\OrderFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Commande (table historique de l'ADR-004).
 *
 * Le modèle expose le cycle de vie minimal dont l'analyse a besoin pour le
 * moment. Les transitions, les lignes et les paiements arrivent avec les lots
 * commande et paiement.
 */
class Order extends Model
{
    /** @use HasFactory<OrderFactory> */
    use HasFactory, SoftDeletes;

    /**
     * Action métier de la transition en cours, posée par `OrderLifecycle`
     * avant la sauvegarde. Elle n'est pas persistée : les observateurs
     * l'utilisent pour distinguer une acceptation, un refus, une annulation
     * ou une expiration sans ajouter de colonne au schéma.
     */
    public ?string $lifecycleAction = null;

    /**
     * Acteur métier de la transition en cours (`client`, `restaurant` ou
     * `system`), posé par `OrderLifecycle` avant la sauvegarde. Comme
     * `lifecycleAction`, il n'est pas persisté : les observateurs l'ajoutent
     * au contexte d'audit sans confondre l'acteur authentifié avec l'acteur
     * métier.
     */
    public ?string $lifecycleActor = null;

    protected $fillable = [
        'reference',
        'idempotency_key',
        'client_id',
        'customer_name',
        'restaurant_id',
        'status',
        'fulfillment_type',
        'subtotal',
        'delivery_fee',
        'total',
        'currency',
        'payment_method',
        'payment_status',
        'payment_id',
        'delivery_address',
        'delivery_phone',
        'delivery_notes',
        'confirmed_at',
        'prepared_at',
        'delivered_at',
        'cancelled_at',
        'cancellation_reason',
    ];

    protected function casts(): array
    {
        return [
            'subtotal' => 'integer',
            'delivery_fee' => 'integer',
            'total' => 'integer',
            'confirmed_at' => 'datetime',
            'prepared_at' => 'datetime',
            'delivered_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    public function restaurant(): BelongsTo
    {
        // L'historique d'une commande garde son restaurant même si la fiche a
        // été supprimée logiquement : le suivi et le support ne doivent pas
        // tomber sur une relation nulle.
        return $this->belongsTo(Restaurant::class)->withTrashed();
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(User::class, 'client_id');
    }

    /**
     * Lignes de la commande, dans l'ordre de création (ADR-028).
     */
    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class)->orderBy('id');
    }

    /**
     * Transitions de statut, dans l'ordre chronologique (ticket #73).
     */
    public function statusEvents(): HasMany
    {
        return $this->hasMany(OrderStatusEvent::class)->orderBy('id');
    }

    /**
     * Champs personnels renseignés sur la commande, sans leurs valeurs.
     *
     * Point unique partagé par la ressource admin (masquage) et le journal
     * d'audit (liste des champs révélés) : les deux ne peuvent pas diverger
     * sur ce qui est considéré comme une donnée personnelle.
     *
     * @return list<string>
     */
    public function personalDataFields(): array
    {
        $fields = [];

        if ($this->delivery_phone !== null) {
            $fields[] = 'customer_phone';
        }

        if ($this->delivery_address !== null) {
            $fields[] = 'delivery_address';
        }

        if ($this->delivery_notes !== null) {
            $fields[] = 'delivery_notes';
        }

        if ($this->cancellation_reason !== null) {
            $fields[] = 'cancellation_reason';
        }

        return $fields;
    }

    /**
     * Un paiement est réussi pour `captured` (enum historique),
     * `approved` (spec #45) ou `paid` (implémentations intermédiaires).
     *
     * Point unique pour les observateurs d'analyse et d'audit, afin que les
     * deux journaux ne divergent pas sur la définition du succès.
     */
    public function isPaymentSuccessful(): bool
    {
        return in_array((string) $this->payment_status, ['captured', 'approved', 'paid'], true);
    }
}
