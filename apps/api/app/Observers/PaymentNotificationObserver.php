<?php

declare(strict_types=1);

namespace App\Observers;

use App\Mail\PaymentStatusUpdate;
use App\Models\Payment;
use App\Payments\PaymentStatus;
use App\Support\EmailAddress;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Notifications client d'un changement de paiement en ligne (ticket #83).
 *
 * Chaque transition réelle d'une tentative est notifiée au client lié à un
 * compte : succès, refus, annulation, expiration ou remboursement. Une
 * commande invitée n'a pas d'email et garde le suivi par référence et
 * téléphone. L'envoi part après le commit et ne dépend d'aucun endpoint :
 * webhook, relecture et expiration produisent la même notification, une seule
 * fois par transition.
 */
final class PaymentNotificationObserver
{
    public function updated(Payment $payment): void
    {
        if (! $payment->wasChanged('status')) {
            return;
        }

        $status = (string) $payment->status;

        if ($status === PaymentStatus::Pending->value) {
            return;
        }

        $paymentReference = (string) $payment->merchant_reference;
        $amount = (int) $payment->amount;
        $currency = (string) $payment->currency;

        DB::afterCommit(function () use ($payment, $status, $paymentReference, $amount, $currency): void {
            $payment->refresh();
            $payment->loadMissing('order.client');

            $order = $payment->order;
            $email = EmailAddress::valid($order?->client?->email);

            if ($order === null || $email === null) {
                return;
            }

            try {
                Mail::to($email)->queue(new PaymentStatusUpdate(
                    $order,
                    $status,
                    $paymentReference,
                    $amount,
                    $currency,
                    $payment->requiresRefund(),
                ));
            } catch (Throwable $exception) {
                Log::warning('orders.mail_failed', [
                    'stage' => 'queue',
                    'status' => 'payment_'.$status,
                    'exception' => $exception::class,
                ]);
            }
        });
    }
}
