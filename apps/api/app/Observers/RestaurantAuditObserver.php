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
        // Les photos ont leurs propres événements (ticket #63) : l'observer
        // générique ne doit pas doubler un upload ou une suppression.
        'cover_image',
        'logo',
        // Le statut d'onboarding a ses propres événements (ticket #60) :
        // l'observer générique ne doit pas produire un doublon.
        'onboarding_status',
        'onboarding_reason',
        'onboarding_reviewed_at',
        'onboarding_reviewed_by',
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

        $before = [];
        $after = [];

        foreach (array_keys($dirty) as $field) {
            // `getOriginal()` et `getAttribute()` appliquent les casts : les
            // horaires arrivent en tableau dans le journal, pas en chaîne JSON
            // (ticket #61). Les PII restent expurgées par `AuditPayload`.
            $before[$field] = $restaurant->getOriginal($field);
            $after[$field] = $restaurant->getAttribute($field);
        }

        $this->audit->record(
            AuditEventType::RestaurantUpdated,
            $restaurant,
            $before,
            $after,
        );
    }
}
