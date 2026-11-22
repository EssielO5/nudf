<?php

declare(strict_types=1);

namespace App\Analytics;

use App\Models\Order;
use App\Models\Restaurant;
use Illuminate\Support\Facades\DB;

/**
 * Ecriture du journal d'analyse (ticket #48).
 *
 * Les vues et les clics mettent a jour le compteur denormalise du restaurant
 * et inserrent l'evenement dans la meme instruction SQL : le budget de
 * requetes de la fiche publique reste inchange (ADR-013, #47).
 *
 * Aucun appelant ne doit passer de nom, telephone, email, adresse IP ou
 * token : les metadonnees sont limitees a ce que l'agregation exploite.
 */
final class AnalyticsRecorder
{
    public function viewed(Restaurant $restaurant): void
    {
        $this->recordWithCounter($restaurant, AnalyticsEventType::RestaurantViewed, 'views_count');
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

    public function orderStatusChanged(Order $order, string $from, string $to): void
    {
        $this->record($order, AnalyticsEventType::OrderStatusChanged, [
            'from' => $from,
            'to' => $to,
        ]);
    }

    /**
     * Inserer l'evenement et incrementer le compteur en une seule requete.
     *
     * @param  array<string, scalar>|null  $metadata
     */
    private function recordWithCounter(
        Restaurant $restaurant,
        AnalyticsEventType $type,
        string $counterColumn,
        ?array $metadata = null,
    ): void {
        // Colonne interne, jamais issue de la requete : la liste blanche
        // protege contre toute future erreur d'appel.
        if (! in_array($counterColumn, ['views_count', 'clicks_count'], true)) {
            throw new \InvalidArgumentException('Compteur d\'analyse inconnu.');
        }

        $now = now();

        DB::statement(
            'WITH inserted AS (
                INSERT INTO analytics_events
                    (restaurant_id, type, subject_type, subject_id, metadata, occurred_at, created_at, updated_at)
                VALUES (?, ?, NULL, NULL, ?, ?, ?, ?)
            )
            UPDATE restaurants SET '.$counterColumn.' = '.$counterColumn.' + 1 WHERE id = ?',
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
    }

    /**
     * @param  array<string, scalar>  $metadata
     */
    private function recordOnce(Order $order, AnalyticsEventType $type, array $metadata): void
    {
        DB::table('analytics_events')->insertOrIgnore([
            'restaurant_id' => $order->restaurant_id,
            'type' => $type->value,
            'subject_type' => 'order',
            'subject_id' => $order->id,
            'metadata' => $this->encodeMetadata($metadata),
            'occurred_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * @param  array<string, scalar>  $metadata
     */
    private function record(Order $order, AnalyticsEventType $type, array $metadata): void
    {
        DB::table('analytics_events')->insert([
            'restaurant_id' => $order->restaurant_id,
            'type' => $type->value,
            'subject_type' => 'order',
            'subject_id' => $order->id,
            'metadata' => $this->encodeMetadata($metadata),
            'occurred_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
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
