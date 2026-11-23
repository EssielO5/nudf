<?php

declare(strict_types=1);

namespace App\Observers;

use App\Audit\AuditEventType;
use App\Audit\AuditRecorder;
use App\Models\Restaurant;

/**
 * Journalise les changements de fiche restaurant (ticket #55).
 *
 * Seuls les champs métier utiles sont conservés. Les compteurs, la fraîcheur
 * du menu (déjà auditée par `menu_verified`), les variantes de présentation et
 * les données de démonstration restent hors du payload.
 */
final class RestaurantAuditObserver
{
    /**
     * Champs techniques ou dérivés qui ne constituent pas une action métier.
     *
     * @var list<string>
     */
    private const IGNORED_FIELDS = [
        'updated_at',
        'menu_updated_at',
        'views_count',
        'clicks_count',
        'rating_average',
        'rating_count',
        'card_variant',
        'menu_variant',
        'is_demo',
        'deleted_at',
    ];

    public function __construct(private readonly AuditRecorder $audit) {}

    public function updated(Restaurant $restaurant): void
    {
        $dirty = array_diff_key(
            $restaurant->getDirty(),
            array_flip(self::IGNORED_FIELDS),
        );

        if ($dirty === []) {
            return;
        }

        $original = $restaurant->getOriginal();
        $attributes = $restaurant->getAttributes();
        $before = [];
        $after = [];

        foreach (array_keys($dirty) as $field) {
            $before[$field] = $original[$field] ?? null;
            $after[$field] = $attributes[$field] ?? null;
        }

        $this->audit->record(
            AuditEventType::RestaurantUpdated,
            $restaurant,
            $before,
            $after,
        );
    }
}
