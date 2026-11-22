<?php

declare(strict_types=1);

namespace App\Analytics;

use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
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
            );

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
                ->diff($this->terminalOrderIds($orderIds, (int) $restaurantId))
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
                // Le revenu suit les paiements, pas le statut de la commande :
                // une annulation seule ne rembourse pas l'argent encaisse.
                'revenue' => $this->revenue($orderIds, (int) $restaurantId),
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

    /**
     * @param  Collection<int, int|string>  $orderIds
     * @return Collection<int, int|string>
     */
    private function terminalOrderIds(Collection $orderIds, int $restaurantId): Collection
    {
        if ($orderIds->isEmpty()) {
            return collect();
        }

        return DB::table('analytics_events')
            ->where('restaurant_id', $restaurantId)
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
     * Chiffre d'affaires net, attribué à la journée de création de la
     * commande : paiements réussis moins remboursements, jamais négatif.
     * Le statut de la commande est volontairement ignoré : une annulation
     * seule ne retire pas l'argent encaisse, seul un remboursement le fait.
     *
     * @param  Collection<int, int|string>  $orderIds
     */
    private function revenue(Collection $orderIds, int $restaurantId): int
    {
        if ($orderIds->isEmpty()) {
            return 0;
        }

        $payments = DB::table('analytics_events')
            ->where('restaurant_id', $restaurantId)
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
