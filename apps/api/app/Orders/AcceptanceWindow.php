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

    public static function isExpired(Order $order, ?DateTimeInterface $now = null): bool
    {
        if ($order->created_at === null) {
            return false;
        }

        $deadline = $order->created_at->copy()->addMinutes(self::minutes());

        return $deadline->lessThanOrEqualTo($now ?? now());
    }
}
