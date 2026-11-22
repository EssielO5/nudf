<?php

declare(strict_types=1);

namespace App\Observers;

use App\Analytics\AnalyticsRecorder;
use App\Models\Order;

/**
 * Traduit le cycle de vie d'une commande en evenements d'analyse (ticket #48).
 *
 * Le journal est ecrit depuis le modele pour que les futurs endpoints de
 * commande et de paiement n'aient rien a dupliquer. Le contexte client
 * (nom, telephone, adresse) n'est jamais transmis au journal.
 */
final class OrderObserver
{
    public function __construct(private readonly AnalyticsRecorder $analytics) {}

    public function created(Order $order): void
    {
        $this->analytics->orderCreated($order);
    }

    public function updated(Order $order): void
    {
        if ($order->wasChanged('status')) {
            $this->analytics->orderStatusChanged(
                $order,
                (string) $order->getOriginal('status'),
                (string) $order->status,
            );
        }

        if (! $order->wasChanged('payment_status')) {
            return;
        }

        $status = (string) $order->payment_status;

        if (in_array($status, ['captured', 'paid'], true)) {
            $this->analytics->paymentSucceeded($order);
        }

        if ($status === 'refunded') {
            $this->analytics->paymentRefunded($order);
        }
    }
}
