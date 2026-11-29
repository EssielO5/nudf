<?php

declare(strict_types=1);

namespace App\Orders;

use App\Models\Order;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Machine à états du cycle de commande (ticket #73, ADR-028).
 *
 * Les statuts stockés restent ceux de l'ENUM historique :
 * `pending -> confirmed -> preparing -> ready -> delivered`, avec
 * `cancelled` en sortie. Les actions métier (acceptation, refus, annulation,
 * expiration) vivent dans `order_status_events`, avec leur acteur et leur
 * motif.
 *
 * Toute transition verrouille la ligne et revérifie l'état courant dans la
 * même transaction : une acceptation et l'expiration automatique ne peuvent
 * pas produire deux transitions contradictoires.
 */
final class OrderLifecycle
{
    public const EXPIRED_REASON = 'Délai d\'acceptation dépassé.';

    public const PAYMENT_EXPIRED_REASON = 'Délai de paiement dépassé.';

    public const CLIENT_CANCELLED_REASON = 'Annulation demandée par le client.';

    /**
     * Transitions autorisées par action, sous la forme
     * `action => [statut courant => statut cible]`.
     *
     * @var array<string, array<string, string>>
     */
    private const TRANSITIONS = [
        'accepted' => ['pending' => 'confirmed'],
        'rejected' => ['pending' => 'cancelled'],
        'preparing' => ['confirmed' => 'preparing'],
        'ready' => ['preparing' => 'ready'],
        'completed' => ['ready' => 'delivered'],
        'restaurant_cancelled' => [
            'confirmed' => 'cancelled',
            'preparing' => 'cancelled',
            'ready' => 'cancelled',
        ],
        'client_cancelled' => ['pending' => 'cancelled'],
        'expired' => ['pending' => 'cancelled'],
    ];

    public function accept(Order $order, User $restaurantUser): Order
    {
        return $this->apply(
            $order,
            'accepted',
            'restaurant',
            (int) $restaurantUser->getKey(),
        );
    }

    public function reject(Order $order, User $restaurantUser, string $reason): Order
    {
        return $this->apply(
            $order,
            'rejected',
            'restaurant',
            (int) $restaurantUser->getKey(),
            $reason,
        );
    }

    public function transition(Order $order, User $restaurantUser, string $target): Order
    {
        $action = match ($target) {
            'preparing' => 'preparing',
            'ready' => 'ready',
            'delivered' => 'completed',
            default => throw new OrderRejected(
                'ORDER_INVALID_TRANSITION',
                'Transition de statut non autorisée.',
                409,
            ),
        };

        return $this->apply(
            $order,
            $action,
            'restaurant',
            (int) $restaurantUser->getKey(),
        );
    }

    public function cancelByRestaurant(Order $order, User $restaurantUser, string $reason): Order
    {
        return $this->apply(
            $order,
            'restaurant_cancelled',
            'restaurant',
            (int) $restaurantUser->getKey(),
            $reason,
        );
    }

    public function cancelByClient(Order $order, ?string $reason = null, ?User $client = null): Order
    {
        return $this->apply(
            $order,
            'client_cancelled',
            'client',
            $client?->getKey(),
            $reason,
            clientCancellation: true,
        );
    }

    public function expire(
        Order $order,
        ?string $reason = null,
        bool $requireUnpaid = false,
    ): Order {
        return $this->apply(
            $order,
            'expired',
            'system',
            null,
            $reason ?? self::EXPIRED_REASON,
            requireUnpaid: $requireUnpaid,
        );
    }

    private function apply(
        Order $order,
        string $action,
        string $actorType,
        ?int $actorId,
        ?string $reason = null,
        bool $clientCancellation = false,
        bool $requireUnpaid = false,
    ): Order {
        return DB::transaction(function () use (
            $order,
            $action,
            $actorType,
            $actorId,
            $reason,
            $clientCancellation,
            $requireUnpaid,
        ): Order {
            $locked = Order::whereKey($order->getKey())
                ->lockForUpdate()
                ->first();

            if ($locked === null) {
                throw new OrderRejected(
                    'ORDER_NOT_FOUND',
                    'Commande introuvable.',
                    404,
                );
            }

            $from = (string) $locked->status;

            // Une expiration pour impayé ne doit jamais annuler une commande
            // créditée entre la lecture du commandement et le verrou : c'est
            // la course webhook approuvé / cron (revue sécurité #83).
            if ($requireUnpaid
                && ($locked->paid_at !== null || $locked->isPaymentSuccessful())) {
                throw new OrderRejected(
                    'ORDER_INVALID_TRANSITION',
                    'Cette commande a été payée entre-temps.',
                    409,
                    ['status' => $from],
                );
            }

            $target = self::TRANSITIONS[$action][$from] ?? null;

            if ($target === null) {

                if ($clientCancellation
                    && in_array($from, ['confirmed', 'preparing', 'ready'], true)) {
                    throw new OrderRejected(
                        'ORDER_CANCEL_TOO_LATE',
                        'Cette commande ne peut plus être annulée. Contactez le restaurant.',
                        409,
                    );
                }

                throw new OrderRejected(
                    'ORDER_INVALID_TRANSITION',
                    'Transition de statut non autorisée.',
                    409,
                    ['status' => $from],
                );
            }

            if ($action === 'accepted') {
                $this->assertWithinAcceptanceWindow($locked);
            }

            $reason = $this->normaliseReason($action, $reason);

            $attributes = ['status' => $target];

            if ($target === 'confirmed') {
                $attributes['confirmed_at'] = now();
            }

            if ($target === 'ready') {
                $attributes['prepared_at'] = now();
            }

            if ($target === 'delivered') {
                $attributes['delivered_at'] = now();
            }

            if ($target === 'cancelled') {
                $attributes['cancelled_at'] = now();
                $attributes['cancellation_reason'] = $reason;
            }

            $locked->lifecycleAction = str_ends_with($action, '_cancelled')
                ? 'cancelled'
                : $action;
            $locked->lifecycleActor = $actorType;
            $locked->forceFill($attributes)->save();

            $locked->statusEvents()->create([
                // `client_cancelled` et `restaurant_cancelled` partagent
                // l'action lisible `cancelled` ; l'acteur les distingue.
                'action' => str_ends_with($action, '_cancelled') ? 'cancelled' : $action,
                'from_status' => $from,
                'to_status' => $target,
                'actor_type' => $actorType,
                'actor_id' => $actorId,
                'reason' => $reason,
            ]);

            return $locked->load(['restaurant', 'items', 'statusEvents', 'latestPayment']);
        });
    }

    /**
     * Refuse une acceptation hors délai même si `orders:expire` n'a pas encore
     * tourné : le restaurateur ne doit pas pouvoir accepter une commande que
     * le client croit déjà expirée.
     */
    private function assertWithinAcceptanceWindow(Order $order): void
    {
        if (AcceptanceWindow::isExpired($order)) {
            throw new OrderRejected(
                'ORDER_INVALID_TRANSITION',
                'Le délai d\'acceptation est dépassé.',
                409,
                ['status' => (string) $order->status],
            );
        }
    }

    private function normaliseReason(
        string $action,
        ?string $reason,
    ): ?string {
        if ($action === 'expired') {
            return $reason === null || trim($reason) === ''
                ? self::EXPIRED_REASON
                : trim($reason);
        }

        if ($action === 'client_cancelled') {
            return $reason === null || trim($reason) === ''
                ? self::CLIENT_CANCELLED_REASON
                : trim($reason);
        }

        return $reason === null ? null : trim($reason);
    }
}
