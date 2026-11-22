<?php

declare(strict_types=1);

namespace App\Analytics;

use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Recalcul des agregats quotidiens par restaurant (ticket #48).
 *
 * La source unique est `analytics_events`. Un recalcul complet relit toutes
 * les journees presentes dans le journal ; une annulation ou un remboursement
 * tardif corrige donc la journee d'origine. L'`upsert` sur
 * (restaurant_id, date) rend l'operation idempotente.
 */
final class DailyStatsAggregator
{
    /** Un ordre dans ces etats n'est plus compte comme commande. */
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
            ->selectRaw('DISTINCT DATE(occurred_at) AS day');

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
        [$start, $end] = $this->bounds($day);

        $events = DB::table('analytics_events')
            ->where('occurred_at', '>=', $start)
            ->where('occurred_at', '<', $end)
            ->get();

        if ($events->isEmpty()) {
            return 0;
        }

        $rows = [];

        foreach ($events->groupBy('restaurant_id') as $restaurantId => $restaurantEvents) {
            $orderIds = $restaurantEvents
                ->where('type', AnalyticsEventType::OrderCreated->value)
                ->pluck('subject_id')
                ->filter()
                ->unique()
                ->values();

            $activeOrderIds = $orderIds
                ->diff($this->terminalOrderIds($orderIds))
                ->values();

            $rows[] = [
                'restaurant_id' => (int) $restaurantId,
                'date' => $day,
                'views' => $restaurantEvents
                    ->where('type', AnalyticsEventType::RestaurantViewed->value)
                    ->count(),
                'clicks' => $restaurantEvents
                    ->where('type', AnalyticsEventType::ContactClicked->value)
                    ->count(),
                'orders' => $activeOrderIds->count(),
                'revenue' => $this->revenue($activeOrderIds),
                'created_at' => now(),
                'updated_at' => now(),
            ];
        }

        DB::table('restaurant_daily_stats')->upsert(
            $rows,
            ['restaurant_id', 'date'],
            ['views', 'clicks', 'orders', 'revenue', 'updated_at'],
        );

        return count($rows);
    }

    /**
     * Bornes d'une journee UTC, utilisees par les index sur `occurred_at`.
     *
     * @return array{0: string, 1: string}
     */
    private function bounds(string $day): array
    {
        return [
            $day.' 00:00:00',
            CarbonImmutable::parse($day)->addDay()->toDateString().' 00:00:00',
        ];
    }

    /**
     * @param  Collection<int, int|string>  $orderIds
     * @return Collection<int, int|string>
     */
    private function terminalOrderIds(Collection $orderIds): Collection
    {
        if ($orderIds->isEmpty()) {
            return collect();
        }

        return DB::table('analytics_events')
            ->where('type', AnalyticsEventType::OrderStatusChanged->value)
            ->where('subject_type', 'order')
            ->whereIn('subject_id', $orderIds)
            ->get()
            ->filter(static function (object $event): bool {
                $metadata = json_decode((string) $event->metadata, true);

                return in_array(
                    $metadata['to'] ?? null,
                    self::TERMINAL_ORDER_STATUSES,
                    true,
                );
            })
            ->pluck('subject_id')
            ->unique()
            ->values();
    }

    /**
     * Chiffre d'affaires net, attribue a la journee de creation de la
     * commande : paiements reussis moins remboursements, jamais negatif.
     *
     * @param  Collection<int, int|string>  $orderIds
     */
    private function revenue(Collection $orderIds): int
    {
        if ($orderIds->isEmpty()) {
            return 0;
        }

        $payments = DB::table('analytics_events')
            ->whereIn('type', [
                AnalyticsEventType::PaymentSucceeded->value,
                AnalyticsEventType::PaymentRefunded->value,
            ])
            ->whereIn('subject_id', $orderIds)
            ->get()
            ->groupBy('subject_id');

        $revenue = 0;

        foreach ($orderIds as $orderId) {
            $succeeded = 0;
            $refunded = 0;

            foreach ($payments->get($orderId, collect()) as $event) {
                $amount = (int) (json_decode((string) $event->metadata, true)['amount'] ?? 0);

                if ($event->type === AnalyticsEventType::PaymentSucceeded->value) {
                    $succeeded += $amount;
                } else {
                    $refunded += $amount;
                }
            }

            $revenue += max(0, $succeeded - $refunded);
        }

        return $revenue;
    }
}
