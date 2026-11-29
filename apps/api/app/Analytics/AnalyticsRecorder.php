<?php

declare(strict_types=1);

namespace App\Analytics;

use App\Models\Order;
use App\Models\Restaurant;
use Illuminate\Support\Facades\DB;

/**
 * Écriture du journal d'analyse (ticket #48).
 *
 * Les vues et les clics mettent à jour le compteur dénormalisé du restaurant
 * et insèrent l'événement dans la même instruction SQL : le budget de
 * requêtes de la fiche publique reste inchangé (ADR-013, #47).
 *
 * Aucun appelant ne doit passer de nom, téléphone, email, adresse IP ou
 * token : les métadonnées sont limitées à ce que l'agrégation exploite.
 */
final class AnalyticsRecorder
{
    public function viewed(Restaurant $restaurant): int
    {
        return $this->recordWithCounter($restaurant, AnalyticsEventType::RestaurantViewed, 'views_count')
            ?? (int) $restaurant->views_count + 1;
    }

    public function contactClicked(Restaurant $restaurant, string $target): void
    {
        $this->recordWithCounter(
            $restaurant,
            AnalyticsEventType::ContactClicked,
            'clicks_count',
            ['target' => $target],
        );
    }

    /**
     * Point d'écriture réservé au panier (lot client). Aucun endpoint ne
     * l'appelle encore : le type et sa métadonnée restent stables.
     */
    public function cartItemAdded(Restaurant $restaurant, int $dishId, int $quantity = 1): void
    {
        DB::table('analytics_events')->insert([
            'restaurant_id' => $restaurant->id,
            'type' => AnalyticsEventType::CartItemAdded->value,
            'subject_type' => null,
            'subject_id' => null,
            'metadata' => $this->encodeMetadata([
                'dish_id' => $dishId,
                'quantity' => $quantity,
            ]),
            'occurred_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function orderCreated(Order $order): void
    {
        $this->recordOnce($order, AnalyticsEventType::OrderCreated, [
            'total' => (int) $order->total,
            'currency' => (string) $order->currency,
        ]);
    }

    public function paymentSucceeded(Order $order): void
    {
        $this->recordOnce($order, AnalyticsEventType::PaymentSucceeded, [
            'amount' => (int) $order->total,
            'currency' => (string) $order->currency,
        ]);
    }

    public function paymentRefunded(Order $order): void
    {
        $this->recordOnce($order, AnalyticsEventType::PaymentRefunded, [
            'amount' => (int) $order->total,
            'currency' => (string) $order->currency,
        ]);
    }

    /**
     * Transition de paiement qui n'est ni un succès ni un remboursement
     * (ticket #83) : un refus, une annulation, une expiration ou le retour à
     * `pending` d'une relance. Le journal mesure les échecs et les relances
     * sans jamais conserver de référence prestataire ni de PII.
     */
    public function paymentStatusChanged(Order $order, string $from, string $to): void
    {
        $this->recordStatusChange($order, AnalyticsEventType::PaymentStatusChanged, [
            'from' => $from,
            'to' => $to,
            'amount' => (int) $order->total,
            'currency' => (string) $order->currency,
        ]);
    }

    public function orderStatusChanged(
        Order $order,
        string $from,
        string $to,
        ?string $action = null,
    ): void {
        $metadata = [
            'from' => $from,
            'to' => $to,
        ];

        if ($action !== null) {
            $metadata['action'] = $action;
        }

        $this->recordStatusChange($order, AnalyticsEventType::OrderStatusChanged, $metadata);
    }

    /**
     * Insérer l'événement et incrémenter le compteur en une seule requête.
     *
     * @param  array<string, scalar>|null  $metadata
     */
    private function recordWithCounter(
        Restaurant $restaurant,
        AnalyticsEventType $type,
        string $counterColumn,
        ?array $metadata = null,
    ): ?int {
        // Colonne interne, jamais issue de la requête : la liste blanche
        // protège contre toute future erreur d'appel.
        if (! in_array($counterColumn, ['views_count', 'clicks_count'], true)) {
            throw new \InvalidArgumentException('Compteur d\'analyse inconnu.');
        }

        $now = now();

        $result = DB::selectOne(
            'WITH inserted AS (
                INSERT INTO analytics_events
                    (restaurant_id, type, subject_type, subject_id, metadata, occurred_at, created_at, updated_at)
                VALUES (?, ?, NULL, NULL, ?, ?, ?, ?)
            ), updated AS (
                UPDATE restaurants SET '.$counterColumn.' = '.$counterColumn.' + 1
                WHERE id = ?
                RETURNING '.$counterColumn.'
            )
            SELECT '.$counterColumn.' FROM updated',
            [
                $restaurant->id,
                $type->value,
                $this->encodeMetadata($metadata),
                $now,
                $now,
                $now,
                $restaurant->id,
            ],
        );

        return $result === null ? null : (int) $result->{$counterColumn};
    }

    /**
     * @param  array<string, scalar>  $metadata
     */
    private function recordOnce(Order $order, AnalyticsEventType $type, array $metadata): void
    {
        $this->insertOrderEvent($order, $type, $metadata, true);
    }

    /**
     * @param  array<string, scalar>  $metadata
     */
    private function recordStatusChange(Order $order, AnalyticsEventType $type, array $metadata): void
    {
        $this->insertOrderEvent($order, $type, $metadata, false);
    }

    /**
     * @param  array<string, scalar>  $metadata
     */
    private function insertOrderEvent(Order $order, AnalyticsEventType $type, array $metadata, bool $once): void
    {
        $payload = [
            'restaurant_id' => $order->restaurant_id,
            'type' => $type->value,
            'subject_type' => 'order',
            'subject_id' => $order->id,
            'metadata' => $this->encodeMetadata($metadata),
            'occurred_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ];

        if ($once) {
            DB::table('analytics_events')->insertOrIgnore($payload);

            return;
        }

        DB::table('analytics_events')->insert($payload);
    }

    /**
     * @param  array<string, scalar>|null  $metadata
     */
    private function encodeMetadata(?array $metadata): ?string
    {
        return $metadata === null
            ? null
            : json_encode($metadata, JSON_THROW_ON_ERROR);
    }
}
