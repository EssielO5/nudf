<?php

declare(strict_types=1);

namespace App\Http\Resources\Concerns;

use App\Models\Order;

/**
 * Construction de la frise de statut d'une commande (ticket #73).
 *
 * Les nouvelles commandes ont un `order_status_events` complet. Les commandes
 * créées avant le ticket #73 n'en ont pas : la frise retombe alors sur les
 * horodatages historiques de la table `orders`, sans inventer d'étape.
 */
trait BuildsOrderTimeline
{
    /**
     * @return list<array{status: string, action: string, at: string}>
     */
    protected function orderTimeline(Order $order): array
    {
        if ($order->relationLoaded('statusEvents') && $order->statusEvents->isNotEmpty()) {
            return $order->statusEvents
                ->map(static fn ($event): array => [
                    'status' => (string) $event->to_status,
                    'action' => (string) $event->action,
                    'at' => $event->created_at->toISOString(),
                ])
                ->values()
                ->all();
        }

        $steps = [
            ['status' => 'pending', 'action' => 'created', 'at' => $order->created_at],
            ['status' => 'confirmed', 'action' => 'accepted', 'at' => $order->confirmed_at],
            ['status' => 'ready', 'action' => 'ready', 'at' => $order->prepared_at],
            ['status' => 'delivered', 'action' => 'completed', 'at' => $order->delivered_at],
            ['status' => 'cancelled', 'action' => 'cancelled', 'at' => $order->cancelled_at],
        ];

        $timeline = [];

        foreach ($steps as $step) {
            if ($step['at'] === null) {
                continue;
            }

            $timeline[] = [
                'status' => $step['status'],
                'action' => $step['action'],
                'at' => $step['at']->toISOString(),
            ];
        }

        return $timeline;
    }
}
