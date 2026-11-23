<?php

declare(strict_types=1);

namespace App\Observers;

use App\Audit\AuditRecorder;
use App\Models\Order;

/**
 * Hooks d'audit du cycle de vie des commandes (ticket #55).
 *
 * Prépare les lots commande et paiement : chaque création, transition de
 * statut et transition de paiement laisse un événement. Le contexte client
 * (nom, téléphone, adresse, notes) n'entre jamais dans le journal.
 */
final class OrderAuditObserver
{
    public function __construct(private readonly AuditRecorder $audit) {}

    public function created(Order $order): void
    {
        $this->audit->orderCreated($order);
    }

    public function updated(Order $order): void
    {
        if ($order->wasChanged('status')) {
            $this->audit->orderStatusChanged(
                $order,
                (string) $order->getOriginal('status'),
                (string) $order->status,
            );
        }

        if (! $order->wasChanged('payment_status')) {
            return;
        }

        $from = (string) $order->getOriginal('payment_status');
        $to = (string) $order->payment_status;

        if ($order->isPaymentSuccessful()) {
            $this->audit->paymentSucceeded($order, $from);

            return;
        }

        if ($to === 'refunded') {
            $this->audit->paymentRefunded($order, $from);

            return;
        }

        $this->audit->paymentStatusChanged($order, $from, $to);
    }
}
