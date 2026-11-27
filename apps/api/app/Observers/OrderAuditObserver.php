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
            $to = (string) $order->status;
            $context = [];

            // Le motif peut contenir des données personnelles : l'audit garde
            // seulement sa présence et sa longueur (même règle que
            // l'onboarding, revue sécurité #73).
            if ($to === 'cancelled' && $order->cancellation_reason !== null) {
                $context['reason_present'] = true;
                $context['reason_length'] = mb_strlen((string) $order->cancellation_reason);
            }

            if ($order->lifecycleAction !== null) {
                $context['action'] = $order->lifecycleAction;
            }

            // L'acteur métier (client, restaurant ou système) est distinct de
            // l'acteur authentifié de l'audit : une annulation invitée n'a pas
            // d'utilisateur connecté et resterait sinon indistinguable d'une
            // action système.
            if ($order->lifecycleActor !== null) {
                $context['actor'] = $order->lifecycleActor;
            }

            $this->audit->orderStatusChanged(
                $order,
                (string) $order->getOriginal('status'),
                $to,
                $context,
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
