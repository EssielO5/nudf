<?php

declare(strict_types=1);

namespace App\Analytics;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Recalcul des agrégats quotidiens par restaurant (ticket #48).
 *
 * La source unique est `analytics_events`. Un recalcul complet relit toutes
 * les journées présentes dans le journal ; une annulation ou un remboursement
 * tardif corrige donc la journée d'origine. L'`upsert` sur
 * (restaurant_id, date) rend l'opération idempotente.
 */
final class DailyStatsAggregator
{
    /** Un ordre dans ces états n'est plus compté comme commande. */
    private const TERMINAL_ORDER_STATUSES = ['cancelled', 'rejected', 'refunded'];

    /**
     * @return array{days: int, rows: int}
     */
    public function rebuild(?CarbonImmutable $date = null): array
    {
        $dates = $this->eventDates($date);
        $rows = 0;

        foreach ($dates as $day) {
            $rows += $this->rebuildDay($day);
        }

        return ['days' => count($dates), 'rows' => $rows];
    }

    /**
     * @return list<string>
     */
    private function eventDates(?CarbonImmutable $date): array
    {
        $query = DB::table('analytics_events')
            ->selectRaw(
                "DISTINCT DATE((occurred_at AT TIME ZONE 'UTC') AT TIME ZONE ?) AS day",
                [$this->timezone()],
            )
            ->where('occurred_at', '>=', $this->retentionCutoff());

        if ($date !== null) {
            [$start, $end] = $this->bounds($date->toDateString());
            $query->where('occurred_at', '>=', $start)->where('occurred_at', '<', $end);
        }

        return $query
            ->orderBy('day')
            ->pluck('day')
            ->map(static fn ($day): string => (string) $day)
            ->all();
    }

    private function rebuildDay(string $day): int
    {
        $dayStart = CarbonImmutable::parse($day, $this->timezone())->startOfDay()->utc();

        // Une journee anterieure a la fenetre de retention n'est plus
        // recalculable : son agregat conserve fait foi (ADR-024).
        if ($dayStart->lessThan($this->retentionCutoff())) {
            return 0;
        }

        [$start, $end] = $this->bounds($day);

        // Les compteurs sont calculés en base : aucun événement de la journée
        // n'est chargé en mémoire, même sous une rafale de vues ou de clics.
        $counts = DB::table('analytics_events')
            ->selectRaw(
                'restaurant_id,
                 COUNT(*) FILTER (WHERE type = ?) AS views,
                 COUNT(*) FILTER (WHERE type = ?) AS clicks',
                [
                    AnalyticsEventType::RestaurantViewed->value,
                    AnalyticsEventType::ContactClicked->value,
                ],
            )
            ->where('occurred_at', '>=', $start)
            ->where('occurred_at', '<', $end)
            ->groupBy('restaurant_id')
            ->get()
            ->keyBy(static fn (object $row): int => (int) $row->restaurant_id);

        $orders = DB::select(<<<'SQL'
            SELECT created.restaurant_id, COUNT(*) AS orders
            FROM (
                SELECT restaurant_id, subject_id
                FROM analytics_events
                WHERE type = ?
                  AND occurred_at >= ? AND occurred_at < ?
                  AND subject_id IS NOT NULL
            ) AS created
            WHERE NOT EXISTS (
                SELECT 1
                FROM analytics_events AS terminal
                WHERE terminal.restaurant_id = created.restaurant_id
                  AND terminal.subject_type = 'order'
                  AND terminal.subject_id = created.subject_id
                  AND terminal.type = ?
                  AND terminal.metadata->>'to' IN (?, ?, ?)
            )
            GROUP BY created.restaurant_id
            SQL, [
            AnalyticsEventType::OrderCreated->value,
            $start,
            $end,
            AnalyticsEventType::OrderStatusChanged->value,
            ...self::TERMINAL_ORDER_STATUSES,
        ]);

        // Le revenu suit les paiements du jour de création, sans regarder le
        // statut de la commande : une annulation seule ne rembourse rien.
        $revenues = DB::select(<<<'SQL'
            WITH created AS (
                SELECT restaurant_id, subject_id
                FROM analytics_events
                WHERE type = ?
                  AND occurred_at >= ? AND occurred_at < ?
                  AND subject_id IS NOT NULL
            ),
            payments AS (
                SELECT event.restaurant_id, event.subject_id,
                    SUM(CASE WHEN event.type = ? THEN COALESCE((event.metadata->>'amount')::bigint, 0) ELSE 0 END) AS succeeded,
                    SUM(CASE WHEN event.type = ? THEN COALESCE((event.metadata->>'amount')::bigint, 0) ELSE 0 END) AS refunded
                FROM analytics_events AS event
                WHERE event.type IN (?, ?)
                  AND event.subject_id IN (SELECT subject_id FROM created)
                GROUP BY event.restaurant_id, event.subject_id
            )
            SELECT created.restaurant_id,
                COALESCE(SUM(GREATEST(0, COALESCE(payments.succeeded, 0) - COALESCE(payments.refunded, 0))), 0) AS revenue
            FROM created
            LEFT JOIN payments
              ON payments.restaurant_id = created.restaurant_id
             AND payments.subject_id = created.subject_id
            GROUP BY created.restaurant_id
            SQL, [
            AnalyticsEventType::OrderCreated->value,
            $start,
            $end,
            AnalyticsEventType::PaymentSucceeded->value,
            AnalyticsEventType::PaymentRefunded->value,
            AnalyticsEventType::PaymentSucceeded->value,
            AnalyticsEventType::PaymentRefunded->value,
        ]);

        $ordersByRestaurant = collect($orders)
            ->keyBy(static fn (object $row): int => (int) $row->restaurant_id);
        $revenueByRestaurant = collect($revenues)
            ->keyBy(static fn (object $row): int => (int) $row->restaurant_id);

        $restaurantIds = $counts->keys()
            ->merge($ordersByRestaurant->keys())
            ->merge($revenueByRestaurant->keys())
            ->map(static fn ($id): int => (int) $id)
            ->unique()
            ->sort()
            ->values();

        if ($restaurantIds->isEmpty()) {
            return 0;
        }

        $now = now();
        $rows = $restaurantIds->map(function (int $restaurantId) use ($day, $counts, $ordersByRestaurant, $revenueByRestaurant, $now): array {
            $count = $counts->get($restaurantId);
            $order = $ordersByRestaurant->get($restaurantId);
            $revenue = $revenueByRestaurant->get($restaurantId);

            return [
                'restaurant_id' => $restaurantId,
                'date' => $day,
                'views' => (int) ($count->views ?? 0),
                'clicks' => (int) ($count->clicks ?? 0),
                'orders' => (int) ($order->orders ?? 0),
                'revenue' => (int) ($revenue->revenue ?? 0),
                'created_at' => $now,
                'updated_at' => $now,
            ];
        })->all();

        DB::table('restaurant_daily_stats')->upsert(
            $rows,
            ['restaurant_id', 'date'],
            ['views', 'clicks', 'orders', 'revenue', 'updated_at'],
        );

        return count($rows);
    }

    /**
     * Bornes UTC d'une journée locale, utilisées par l'index `occurred_at`.
     *
     * @return array{0: string, 1: string}
     */
    private function bounds(string $day): array
    {
        $start = CarbonImmutable::parse($day, $this->timezone())->startOfDay()->utc();

        return [
            $start->toDateTimeString(),
            $start->addDay()->toDateTimeString(),
        ];
    }

    private function timezone(): string
    {
        return (string) config('analytics.timezone', 'Africa/Porto-Novo');
    }

    private function retentionCutoff(): CarbonImmutable
    {
        return CarbonImmutable::now($this->timezone())
            ->subDays($this->retentionDays())
            ->startOfDay()
            ->utc();
    }

    private function retentionDays(): int
    {
        return max(1, (int) config('analytics.retention_days', 90));
    }
}
