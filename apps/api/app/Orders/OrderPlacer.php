<?php

declare(strict_types=1);

namespace App\Orders;

use App\Models\Dish;
use App\Models\Order;
use App\Models\Restaurant;
use App\Models\User;
use App\Support\PhoneNumber;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Création et lecture d'une commande invitée (ticket #72, ADR-028).
 *
 * Le client ne fournit jamais un montant faisant autorité : le service relit
 * les plats et les frais du restaurant, calcule le sous-total et le total,
 * puis conserve un instantané de chaque ligne. Une clé d'idempotence hachée
 * empêche une double soumission de créer deux commandes.
 */
final class OrderPlacer
{
    /** Borne des colonnes `integer` PostgreSQL, avec une marge d'affichage. */
    private const MAX_TOTAL_CENTS = 2_000_000_000;

    private const MAX_REFERENCE_ATTEMPTS = 3;

    /**
     * Longueur du suffixe aléatoire de la référence publique.
     *
     * Six caractères puis `strtoupper` laissaient environ 30 bits : un
     * attaquant qui connaît le téléphone pouvait énumérer avec un botnet.
     * Dix caractères portent l'entropie à environ 51 bits, sans changer le
     * format lisible `NUD-AAAAMMJJ-XXXXXXXXXX`.
     */
    private const REFERENCE_RANDOM_LENGTH = 10;

    /**
     * @param  array<string, mixed>  $data
     * @return array{order: Order, replayed: bool}
     */
    public function place(array $data, ?User $client = null): array
    {
        $keyHash = hash('sha256', (string) $data['idempotency_key']);
        $phone = PhoneNumber::normalize((string) $data['customer_phone']);
        $restaurantId = (int) $data['restaurant_id'];

        // Le moyen de paiement est validé avant tout rejeu : une clé connue ne
        // doit pas transformer une commande en un moyen non supporté. Depuis
        // le ticket #82, le cash et le Mobile Money sont les deux seuls moyens
        // du MVP (ADR-032).
        $paymentMethod = (string) ($data['payment_method'] ?? 'cash');

        if (! in_array($paymentMethod, ['cash', 'mobile_money'], true)) {
            throw new OrderRejected(
                'PAYMENT_METHOD_UNAVAILABLE',
                'Ce moyen de paiement n\'est pas disponible. Choisissez les espèces ou le Mobile Money.',
                422,
            );
        }

        // Une seconde soumission doit rendre la commande d'origine, même si
        // le restaurant a changé d'état entre-temps. Seuls le téléphone et le
        // restaurant sont comparés : le reste du payload n'est pas une preuve
        // d'identité.
        $existing = Order::where('idempotency_key', $keyHash)->first();

        if ($existing !== null) {
            return $this->replay($existing, $restaurantId, $phone, $client);
        }

        $restaurant = $this->resolveRestaurant($restaurantId);

        $items = $this->assertItemsWithinLimits($data['items'] ?? []);
        $dishes = $this->loadAndValidateDishes($items, $restaurant);

        $subtotal = 0;

        foreach ($items as $item) {
            $dish = $dishes[(int) $item['dish_id']];

            $subtotal += $dish->price * (int) $item['quantity'];
        }

        $fulfillmentType = (string) $data['fulfillment_type'];
        $deliveryFee = $fulfillmentType === 'restaurant_delivery'
            ? (int) $restaurant->delivery_fee
            : 0;
        $total = $subtotal + $deliveryFee;

        if ($subtotal > self::MAX_TOTAL_CENTS || $total > self::MAX_TOTAL_CENTS) {
            throw new OrderRejected(
                'VALIDATION_FAILED',
                'Le total de la commande dépasse la limite autorisée.',
                422,
                ['total' => ['Le total de la commande est trop élevé.']],
            );
        }

        $attempts = 0;

        do {
            try {
                return [
                    'order' => DB::transaction(function () use (
                        $data,
                        $client,
                        $restaurant,
                        $items,
                        $dishes,
                        $subtotal,
                        $deliveryFee,
                        $total,
                        $keyHash,
                        $phone,
                        $fulfillmentType,
                        $paymentMethod,
                    ): Order {
                        // Une course entre deux soumissions identiques peut
                        // passer la vérification hors transaction : l'index
                        // unique tranche, puis le catch rejoue la lecture.
                        $order = new Order([
                            'reference' => $this->reference(),
                            'idempotency_key' => $keyHash,
                            'customer_name' => $data['customer_name'],
                            'restaurant_id' => $restaurant->id,
                            'status' => 'pending',
                            'fulfillment_type' => $fulfillmentType,
                            'subtotal' => $subtotal,
                            'delivery_fee' => $deliveryFee,
                            'total' => $total,
                            'currency' => 'XOF',
                            'payment_method' => $paymentMethod,
                            'payment_status' => 'pending',
                            'delivery_address' => $fulfillmentType === 'restaurant_delivery'
                                ? ($data['delivery_address'] ?? null)
                                : null,
                            'delivery_phone' => $phone,
                            'delivery_notes' => $data['delivery_notes'] ?? null,
                        ]);

                        $order->client_id = $client?->getKey();
                        $order->save();

                        foreach ($items as $item) {
                            $dish = $dishes[(int) $item['dish_id']];

                            $order->items()->create([
                                'dish_id' => $dish->id,
                                'dish_name' => $dish->name,
                                'quantity' => (int) $item['quantity'],
                                'unit_price' => (int) $dish->price,
                                'total_price' => (int) $dish->price * (int) $item['quantity'],
                            ]);
                        }

                        $order->statusEvents()->create([
                            'action' => 'created',
                            'from_status' => null,
                            'to_status' => 'pending',
                            'actor_type' => 'client',
                            'actor_id' => $client?->getKey(),
                            'reason' => null,
                        ]);

                        return $order;
                    }),
                    'replayed' => false,
                ];
            } catch (QueryException $exception) {
                if ($this->isUniqueCollision($exception, 'orders_idempotency_key_unique')) {
                    $winner = Order::where('idempotency_key', $keyHash)->first();

                    if ($winner === null) {
                        throw $exception;
                    }

                    return $this->replay($winner, $restaurantId, $phone, $client);
                }

                if (! $this->isUniqueCollision($exception, 'orders_reference_unique') || ++$attempts >= self::MAX_REFERENCE_ATTEMPTS) {
                    throw $exception;
                }
            }
        } while (true);
    }

    /**
     * Lecture d'une commande invitée par référence et téléphone (ADR-028).
     *
     * Un couple inconnu renvoie `null` : l'appelant répond le même 404 sans
     * révéler l'existence d'une référence. Une commande liée à un compte
     * (`client_id` non nul) n'est jamais accessible par cette route publique :
     * son historique passe par le compte, pas par un facteur plus faible.
     */
    public function track(string $reference, string $phone): ?Order
    {
        return Order::query()
            ->whereNull('client_id')
            ->where('reference', Str::upper(trim($reference)))
            ->where('delivery_phone', PhoneNumber::normalize($phone))
            ->with(['restaurant', 'items', 'statusEvents', 'latestPayment', 'refunds'])
            ->first();
    }

    private function resolveRestaurant(int $restaurantId): Restaurant
    {
        $restaurant = Restaurant::find($restaurantId);

        if ($restaurant === null || $restaurant->onboarding_status->value !== 'approved') {
            throw new OrderRejected(
                'RESTAURANT_NOT_FOUND',
                'Restaurant introuvable.',
                404,
            );
        }

        if (! $restaurant->is_active) {
            throw new OrderRejected(
                'RESTAURANT_INACTIVE',
                'Ce restaurant n\'accepte pas de commandes actuellement.',
                403,
            );
        }

        if (! $restaurant->is_verified) {
            throw new OrderRejected(
                'RESTAURANT_UNVERIFIED',
                'Ce restaurant n\'a pas encore été vérifié.',
                403,
            );
        }

        return $restaurant;
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     * @return array<int, array<string, mixed>>
     */
    private function assertItemsWithinLimits(array $items): array
    {
        if ($items === []) {
            throw new OrderRejected(
                'ORDER_EMPTY',
                'La commande doit contenir au moins un plat.',
                422,
            );
        }

        if (count($items) > 50) {
            throw new OrderRejected(
                'VALIDATION_FAILED',
                'La commande contient trop de lignes.',
                422,
                ['items' => ['La commande ne peut pas dépasser 50 lignes.']],
            );
        }

        return array_values($items);
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     * @return array<int, Dish>
     */
    private function loadAndValidateDishes(array $items, Restaurant $restaurant): array
    {
        $ids = array_map(
            static fn (array $item): int => (int) $item['dish_id'],
            $items,
        );

        $dishes = Dish::whereIn('id', $ids)->get()->keyBy('id');

        foreach ($items as $item) {
            $dishId = (int) $item['dish_id'];
            $dish = $dishes->get($dishId);

            if (! $dish instanceof Dish) {
                throw new OrderRejected(
                    'DISH_NOT_FOUND',
                    'Plat introuvable.',
                    404,
                    ['dish_id' => $dishId],
                );
            }

            if ((int) $dish->restaurant_id !== (int) $restaurant->id) {
                throw new OrderRejected(
                    'ORDER_RESTAURANT_MISMATCH',
                    'Tous les plats doivent provenir du même restaurant.',
                    422,
                    ['dish_id' => $dishId],
                );
            }
        }

        foreach ($items as $item) {
            /** @var Dish $dish */
            $dish = $dishes->get((int) $item['dish_id']);

            if (! $dish->is_available) {
                throw new OrderRejected(
                    'DISH_UNAVAILABLE',
                    'Ce plat n\'est plus disponible.',
                    409,
                    ['dish_id' => $dish->id],
                );
            }

            if (array_key_exists('unit_price', $item)
                && $item['unit_price'] !== null
                && (int) $item['unit_price'] !== (int) $dish->price) {
                throw new OrderRejected(
                    'ORDER_DISH_PRICE_CHANGED',
                    'Le prix d\'un plat a changé. Veuillez reconfirmer.',
                    409,
                    ['dish_id' => $dish->id],
                );
            }
        }

        /** @var array<int, Dish> $result */
        $result = $dishes->all();

        return $result;
    }

    /**
     * @return array{order: Order, replayed: bool}
     */
    private function replay(Order $order, int $restaurantId, string $phone, ?User $client): array
    {
        // Le rejeu ne franchit jamais la frontière du compte : une clé connue
        // d'un client ne rend pas sa commande à un invité ou à un autre
        // client, même avec le bon téléphone (revue sécurité #74).
        $sameOwner = $client === null
            ? $order->client_id === null
            : ($order->client_id !== null && (int) $order->client_id === (int) $client->getKey());

        if (! $sameOwner
            || (int) $order->restaurant_id !== $restaurantId
            || ! hash_equals((string) $order->delivery_phone, $phone)) {
            throw new OrderRejected(
                'ORDER_IDEMPOTENCY_CONFLICT',
                'Cette clé d\'idempotence est déjà utilisée par une autre commande.',
                409,
            );
        }

        $order->load(['restaurant', 'items', 'statusEvents', 'latestPayment', 'refunds']);

        return ['order' => $order, 'replayed' => true];
    }

    private function reference(): string
    {
        return 'NUD-'.now()->format('Ymd').'-'.strtoupper(Str::random(self::REFERENCE_RANDOM_LENGTH));
    }

    private function isUniqueCollision(QueryException $exception, string $constraint): bool
    {
        return ($exception->errorInfo[0] ?? null) === '23505'
            && str_contains($exception->getMessage(), $constraint);
    }
}
