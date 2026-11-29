<?php

declare(strict_types=1);

namespace App\Observers;

use App\Models\Order;
use App\Payments\PaymentService;
use Illuminate\Support\Facades\DB;

/**
 * Conséquence d'une annulation sur un paiement en ligne (ticket #82).
 *
 * Une commande payée puis annulée par le client, le restaurant ou le système
 * ne doit jamais disparaître sans trace financière : le paiement est marqué
 * pour remboursement. Le remboursement effectif reste une action manuelle
 * hors MTN (ADR-019), donc aucune promesse d'instantané n'est faite.
 */
final class OrderPaymentObserver
{
    public function __construct(private readonly PaymentService $payments) {}

    public function updated(Order $order): void
    {
        if (! $order->wasChanged('status')
            || (string) $order->status !== 'cancelled'
            || (string) $order->payment_method !== 'mobile_money') {
            return;
        }

        DB::afterCommit(function () use ($order): void {
            $this->payments->flagRefundIfPaid($order, 'PAYMENT_CANCELLED_ORDER');
        });
    }
}
