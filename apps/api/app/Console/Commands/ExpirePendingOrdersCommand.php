<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Order;
use App\Models\Payment;
use App\Orders\AcceptanceWindow;
use App\Orders\OrderLifecycle;
use App\Orders\OrderRejected;
use App\Payments\PaymentRejected;
use App\Payments\PaymentService;
use App\Payments\PaymentStatus;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * Annule les commandes restées sans réponse du restaurant (ticket #73) et les
 * paiements en ligne expirés (ticket #82).
 *
 * Quatre cas :
 * - cash : `created_at` au-delà du délai d'acceptation ;
 * - en ligne sans tentative : `created_at` au-delà du délai de checkout,
 *   annulée avec le motif de paiement ;
 * - en ligne payée : `paid_at` au-delà du délai d'acceptation, puis
 *   remboursement marqué par l'observateur ;
 * - en ligne non payée : paiement `pending` expiré, puis annulation si la
 *   commande est encore `pending`, sans jamais faire vieillir la commande
 *   depuis sa création (ADR-032 §6). Une tentative reste expirée même si le
 *   client a déjà annulé la commande.
 *
 * Chaque transition verrouille la ligne et revérifie l'état : une acceptation
 * concurrente gagne sans double transition.
 */
final class ExpirePendingOrdersCommand extends Command
{
    protected $signature = 'orders:expire';

    protected $description = 'Annule les commandes en attente au-delà du délai d\'acceptation ou de paiement.';

    public function handle(OrderLifecycle $lifecycle, PaymentService $payments): int
    {
        $minutes = AcceptanceWindow::minutes();
        $cutoff = now()->subMinutes($minutes);
        $paymentWindow = max(1, (int) config('payments.checkout_ttl_minutes', 30));
        $paymentCutoff = now()->subMinutes($paymentWindow);
        $expired = 0;

        Order::query()
            ->where('status', 'pending')
            ->where('payment_method', 'cash')
            ->where('created_at', '<=', $cutoff)
            ->orderBy('id')
            ->chunkById(100, function ($orders) use ($lifecycle, &$expired): void {
                foreach ($orders as $order) {
                    try {
                        $lifecycle->expire($order);
                        $expired++;
                    } catch (OrderRejected) {
                        // Acceptée ou annulée entre la lecture et le verrou :
                        // la transition concurrente fait foi.
                    }
                }
            });

        // Une commande en ligne qui n'a jamais ouvert de paiement ne doit pas
        // rester pending pour toujours : le client peut créer un panier puis
        // abandonner avant l'initiation. Le délai est celui du checkout.
        Order::query()
            ->where('status', 'pending')
            ->where('payment_method', 'mobile_money')
            ->whereNull('paid_at')
            ->where('created_at', '<=', $paymentCutoff)
            ->whereDoesntHave('payments')
            ->orderBy('id')
            ->chunkById(100, function ($orders) use ($lifecycle, &$expired): void {
                foreach ($orders as $order) {
                    try {
                        $lifecycle->expire(
                            $order,
                            OrderLifecycle::PAYMENT_EXPIRED_REASON,
                            requireUnpaid: true,
                        );
                        $expired++;
                    } catch (OrderRejected) {
                        // Une transition concurrente fait foi.
                    }
                }
            });

        Order::query()
            ->where('status', 'pending')
            ->where('payment_method', 'mobile_money')
            ->whereNotNull('paid_at')
            ->where('paid_at', '<=', $cutoff)
            ->orderBy('id')
            ->chunkById(100, function ($orders) use ($lifecycle, &$expired): void {
                foreach ($orders as $order) {
                    try {
                        $lifecycle->expire($order);
                        $expired++;
                    } catch (OrderRejected) {
                        // Une acceptation concurrente fait foi.
                    }
                }
            });

        // Réconcilie toutes les tentatives avec le prestataire avant toute
        // expiration (ticket #83) : un paiement approuvé juste avant
        // l'échéance, dont le webhook est retardé, ne doit jamais être expiré
        // puis remboursé à tort. Une tentative pending expire même si sa
        // commande a déjà été annulée par le client.
        Payment::query()
            ->where('status', PaymentStatus::Pending->value)
            ->whereNotNull('expires_at')
            ->where('expires_at', '<=', now())
            ->orderBy('id')
            ->chunkById(100, function ($pendingPayments) use ($payments, $lifecycle, &$expired): void {
                foreach ($pendingPayments as $payment) {
                    $order = $payment->order;

                    if ($order === null) {
                        continue;
                    }

                    try {
                        if (! $payments->reconcileOrder($order)) {
                            Log::warning('payments.expiration_skipped_unverified', [
                                'payment_reference' => $payment->merchant_reference,
                                'order_reference' => (string) $order->reference,
                            ]);

                            continue;
                        }

                        $order = $order->fresh();
                        $payment = $payment->fresh();

                        // La relecture a pu créditer la commande ou changer la
                        // tentative : aucune expiration.
                        if ($payment === null
                            || (string) $payment->status !== PaymentStatus::Pending->value) {
                            continue;
                        }

                        $expiredPayment = $payments->expire($payment);

                        // Un webhook `approved` a pu gagner le verrou : la
                        // commande est payée et ne doit pas être annulée pour
                        // un motif de paiement expiré.
                        if ((string) $expiredPayment->status !== PaymentStatus::Expired->value) {
                            continue;
                        }

                        if ($order !== null
                            && (string) $order->status === 'pending'
                            && $order->paid_at === null
                            && ! $order->isPaymentSuccessful()) {
                            $lifecycle->expire(
                                $order,
                                OrderLifecycle::PAYMENT_EXPIRED_REASON,
                                requireUnpaid: true,
                            );
                            $expired++;
                        }
                    } catch (PaymentRejected|OrderRejected) {
                        // Le paiement ou la commande a changé entre-temps.
                    }
                }
            });

        // Un paiement refusé ou annulé est une tentative terminale : la
        // commande reste ouverte le temps de la fenêtre de paiement, puis
        // elle expire si le client n'a pas réessayé. La réconciliation couvre
        // aussi ces tentatives, pas seulement la plus récente.
        Order::query()
            ->where('status', 'pending')
            ->where('payment_method', 'mobile_money')
            ->whereNull('paid_at')
            ->whereHas('latestPayment', function ($query): void {
                $query->whereIn('status', [
                    PaymentStatus::Declined->value,
                    PaymentStatus::Cancelled->value,
                    PaymentStatus::Expired->value,
                ])
                    ->whereNotNull('expires_at')
                    ->where('expires_at', '<=', now());
            })
            ->orderBy('id')
            ->chunkById(100, function ($orders) use ($payments, $lifecycle, &$expired): void {
                foreach ($orders as $order) {
                    try {
                        if (! $payments->reconcileOrder($order)) {
                            Log::warning('payments.expiration_skipped_unverified', [
                                'order_reference' => (string) $order->reference,
                            ]);

                            continue;
                        }

                        $order = $order->fresh();

                        if ($order === null
                            || (string) $order->status !== 'pending'
                            || $order->paid_at !== null
                            || $order->isPaymentSuccessful()) {
                            continue;
                        }

                        $lifecycle->expire(
                            $order,
                            OrderLifecycle::PAYMENT_EXPIRED_REASON,
                            requireUnpaid: true,
                        );
                        $expired++;
                    } catch (PaymentRejected|OrderRejected) {
                        // Une acceptation concurrente fait foi.
                    }
                }
            });

        $this->info(sprintf('%d commande(s) expirée(s).', $expired));

        Log::info('orders.expire', [
            'minutes' => $minutes,
            'count' => $expired,
        ]);

        return self::SUCCESS;
    }
}
