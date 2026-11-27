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
 * L'envoi est différé après le commit : un rollback ne produit pas d'email
 * pour une commande inexistante. L'échec d'un email ne doit jamais annuler une
 * transition déjà enregistrée.
 */
final class OrderNotificationObserver
{
    public function created(Order $order): void
    {
        DB::afterCommit(function () use ($order): void {
            $order->loadMissing(['restaurant.owner', 'items', 'client']);

            $this->sendRestaurantNewOrder($order);
            $this->sendClientUpdate($order);
        });
    }

    public function updated(Order $order): void
    {
        if (! $order->wasChanged('status')) {
            return;
        }

        DB::afterCommit(function () use ($order): void {
            $order->loadMissing(['restaurant.owner', 'items', 'client']);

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
            Mail::to($email)->send($mail);
        } catch (Throwable $exception) {
            // Aucun nom, téléphone ou adresse dans le journal : seule la
            // transition et la classe d'erreur sont utiles au support.
            Log::warning('orders.mail_failed', [
                'status' => (string) $mail->order->status,
                'exception' => $exception::class,
            ]);
        }
    }
}
