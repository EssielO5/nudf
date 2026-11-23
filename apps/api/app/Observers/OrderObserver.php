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
            );
        }

        if (! $order->wasChanged('payment_status')) {
            return;
        }

        $status = (string) $order->payment_status;

        // `captured` est l'enum historique de `orders.payment_status` ;
        // `approved` est le statut de réussite de la spec #45 et `paid` reste
        // accepté pour les implémentations intermédiaires.
        if (in_array($status, ['captured', 'approved', 'paid'], true)) {
            $this->analytics->paymentSucceeded($order);
        }

        if ($status === 'refunded') {
            $this->analytics->paymentRefunded($order);
        }
    }
}
