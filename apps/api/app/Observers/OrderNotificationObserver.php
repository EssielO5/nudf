<?php

declare(strict_types=1);

namespace App\Observers;

use App\Mail\OrderStatusUpdate;
use App\Mail\RestaurantNewOrder;
use App\Models\Order;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Emails du cycle de commande (ticket #73).
 *
 * Le restaurant reçoit chaque nouvelle commande et les annulations. Le client
 * lié à un compte reçoit chaque changement de statut. Une commande invitée n'a
 * pas d'adresse email : son suivi reste la référence et le téléphone
 * (ADR-028), aucune PII supplémentaire n'est inventée.
 *
 * L'envoi est mis en file après le commit : un rollback ne produit pas d'email
 * pour une commande inexistante, et un serveur SMTP lent ne bloque ni la
 * requête ni la commande planifiée. L'échec d'un email ne doit jamais annuler
 * une transition déjà enregistrée. Les échecs d'envoi sont portés par
 * `failed_jobs` (purgés après 48 h par `mail:prune-failed`) et journalisés par
 * la mailable, sans PII.
 */
final class OrderNotificationObserver
{
    public function created(Order $order): void
    {
        DB::afterCommit(function () use ($order): void {
            $order->loadMissing(['restaurant.owner', 'items', 'client']);

            // Une commande en ligne n'entre chez le restaurant qu'après un
            // paiement réussi (ADR-032 §4) : l'email de nouvelle commande part
            // au succès, pas à la création.
            if ((string) $order->payment_method === 'mobile_money') {
                return;
            }

            $this->sendRestaurantNewOrder($order);
            $this->sendClientUpdate($order);
        });
    }

    public function updated(Order $order): void
    {
        $statusChanged = $order->wasChanged('status');
        $paymentSucceeded = $order->wasChanged('payment_status')
            && $order->isPaymentSuccessful();

        if (! $statusChanged && ! $paymentSucceeded) {
            return;
        }

        DB::afterCommit(function () use ($order, $statusChanged, $paymentSucceeded): void {
            $order->loadMissing(['restaurant.owner', 'items', 'client']);

            if ($paymentSucceeded && (string) $order->status === 'pending') {
                $this->sendRestaurantNewOrder($order);
                $this->sendClientUpdate($order);
            }

            if (! $statusChanged) {
                return;
            }

            $this->sendClientUpdate($order);

            if ((string) $order->status === 'cancelled') {
                $this->sendRestaurantCancellation($order);
            }
        });
    }

    private function sendRestaurantNewOrder(Order $order): void
    {
        $email = $this->restaurantEmail($order);

        if ($email === null) {
            return;
        }

        $this->send($email, new RestaurantNewOrder($order));
    }

    private function sendClientUpdate(Order $order): void
    {
        $email = $this->validEmail($order->client?->email);

        if ($email === null) {
            return;
        }

        $this->send($email, new OrderStatusUpdate(
            $order,
            (string) $order->status,
        ));
    }

    private function sendRestaurantCancellation(Order $order): void
    {
        $email = $this->restaurantEmail($order);

        if ($email === null) {
            return;
        }

        $this->send($email, new OrderStatusUpdate(
            $order,
            (string) $order->status,
            forRestaurant: true,
        ));
    }

    private function restaurantEmail(Order $order): ?string
    {
        return $this->validEmail($order->restaurant?->owner?->email)
            ?? $this->validEmail($order->restaurant?->email);
    }

    private function validEmail(?string $email): ?string
    {
        if ($email === null) {
            return null;
        }

        $email = trim($email);

        return filter_var($email, FILTER_VALIDATE_EMAIL) === false ? null : $email;
    }

    private function send(string $email, RestaurantNewOrder|OrderStatusUpdate $mail): void
    {
        try {
            Mail::to($email)->queue($mail);
        } catch (Throwable $exception) {
            // Aucun nom, téléphone ou adresse dans le journal : seule la
            // transition et la classe d'erreur sont utiles au support. Un
            // échec d'envoi côté worker passe par `failed()` de la mailable.
            Log::warning('orders.mail_failed', [
                'stage' => 'queue',
                'status' => (string) $mail->order->status,
                'exception' => $exception::class,
            ]);
        }
    }
}
