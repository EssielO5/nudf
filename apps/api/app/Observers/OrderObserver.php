<?php

declare(strict_types=1);

namespace App\Observers;

use App\Analytics\AnalyticsRecorder;
use App\Models\Order;

/**
 * Traduit le cycle de vie d'une commande en événements d'analyse (ticket #48).
 *
 * Le journal est écrit depuis le modèle pour que les futurs endpoints de
 * commande et de paiement n'aient rien à dupliquer. Le contexte client
 * (nom, téléphone, adresse) n'est jamais transmis au journal.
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
                $order->lifecycleAction,
            );
        }

        if (! $order->wasChanged('payment_status')) {
            return;
        }

        $status = (string) $order->payment_status;

        if ($order->isPaymentSuccessful()) {
            $this->analytics->paymentSucceeded($order);

            return;
        }

        if ($status === 'refunded') {
            $this->analytics->paymentRefunded($order);

            return;
        }

        $this->analytics->paymentStatusChanged(
            $order,
            (string) $order->getOriginal('payment_status'),
            $status,
        );
    }
}
