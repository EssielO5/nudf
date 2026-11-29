<?php

declare(strict_types=1);

namespace App\Orders;

use App\Models\Order;
use DateTimeInterface;

/**
 * Délai d'acceptation d'une commande cash (ticket #73).
 *
 * Point unique de lecture de `orders.acceptance_timeout_minutes` et de calcul
 * de l'échéance. La commande planifiée, l'acceptation restaurant et l'email
 * de nouvelle commande ne peuvent pas diverger sur la valeur ou la borne.
 */
final class AcceptanceWindow
{
    public static function minutes(): int
    {
        return max(1, (int) config('orders.acceptance_timeout_minutes', 10));
    }

    /**
     * Une commande en ligne ne commence à vieillir qu'après le paiement : le
     * restaurant ne la voit pas avant, et le client ne doit pas perdre son
     * délai d'acceptation pendant qu'il règle (ADR-032 §4).
     */
    public static function isExpired(Order $order, ?DateTimeInterface $now = null): bool
    {
        if ((string) $order->payment_method === 'mobile_money') {
            if ($order->paid_at === null) {
                return false;
            }

            $start = $order->paid_at;
        } else {
            if ($order->created_at === null) {
                return false;
            }

            $start = $order->created_at;
        }

        $deadline = $start->copy()->addMinutes(self::minutes());

        return $deadline->lessThanOrEqualTo($now ?? now());
    }
}
