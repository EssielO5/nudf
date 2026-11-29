<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\AuditEvent;
use App\Models\Category;
use App\Models\Dish;
use App\Models\Order;
use App\Models\Restaurant;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Concerns\CleansAnalyticsFixtures;
use Tests\Concerns\SeedsTestDatabase;
use Tests\TestCase;

/**
 * Panier et commande invité (ticket #72, ADR-028, TDD).
 *
 * Le client commande sans compte, en cash, en retrait ou en livraison
 * restaurant. Le serveur vérifie le restaurant et les plats, recalcule les
 * montants, conserve un instantané des lignes et ne crée jamais deux commandes
 * pour la même clé d'idempotence.
 */
class GuestOrderTest extends TestCase
{
    use CleansAnalyticsFixtures;
    use SeedsTestDatabase;

    private User $owner;

    private Restaurant $restaurant;

    private Dish $dishOne;

    private Dish $dishTwo;

    /** @var list<int> */
    private array $restaurantIds = [];

    /** @var list<int> */
    private array $orderIds = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->migrateAndSeedOnce();

        $this->owner = $this->trackAnalyticsUser(User::factory()->create([
            'role' => 'restaurant',
            'email' => 'order-owner-'.Str::uuid().'@example.test',
        ]));

        $this->restaurant = $this->createRestaurant();
        $this->dishOne = $this->createDish($this->restaurant, [
            'name' => 'Pâte rouge',
            'price' => 2500,
        ]);
        $this->dishTwo = $this->createDish($this->restaurant, [
            'name' => 'Poulet braisé',
            'price' => 4000,
        ]);
    }

    protected function tearDown(): void
    {
        $this->deleteAuditEvents();
        $this->cleanUpAnalyticsFixtures();

        parent::tearDown();
    }

    public function test_guest_creates_a_pickup_order_with_server_totals_and_snapshots(): void
    {
        $response = $this->postJson('/api/v1/orders', $this->payload([
            'fulfillment_type' => 'pickup',
            'items' => [
                ['dish_id' => $this->dishOne->id, 'quantity' => 2],
                ['dish_id' => $this->dishTwo->id, 'quantity' => 1],
            ],
        ]));

        $response->assertCreated()
            ->assertJsonPath('order.status', 'pending')
            ->assertJsonPath('order.payment_method', 'cash')
            ->assertJsonPath('order.payment_status', 'pending')
            ->assertJsonPath('order.fulfillment_type', 'pickup')
            ->assertJsonPath('order.customer_name', 'Awa Sossou')
            ->assertJsonPath('order.delivery_address', null)
            ->assertJsonPath('order.subtotal', 9000)
            ->assertJsonPath('order.delivery_fee', 0)
            ->assertJsonPath('order.total', 9000)
            ->assertJsonPath('order.currency', 'XOF')
            ->assertJsonPath('order.items.0.dish_name', 'Pâte rouge')
            ->assertJsonPath('order.items.0.quantity', 2)
            ->assertJsonPath('order.items.0.unit_price', 2500)
            ->assertJsonPath('order.items.0.total_price', 5000)
            ->assertJsonPath('order.items.1.dish_name', 'Poulet braisé')
            ->assertJsonPath('order.restaurant.id', $this->restaurant->id);

        $reference = (string) $response->json('order.reference');
        $this->assertMatchesRegularExpression('/^NUD-\d{8}-[A-Z0-9]{10}$/', $reference);

        $order = Order::where('reference', $reference)->firstOrFail();
        $this->orderIds[] = $order->id;

        $this->assertNull($order->client_id);
        $this->assertSame($this->restaurant->id, $order->restaurant_id);
        $this->assertSame('pickup', $order->fulfillment_type);
        $this->assertSame('cash', $order->payment_method);
        $this->assertSame(9000, $order->subtotal);
        $this->assertSame(0, $order->delivery_fee);
        $this->assertSame(9000, $order->total);

        $this->assertDatabaseHas('order_items', [
            'order_id' => $order->id,
            'dish_id' => $this->dishOne->id,
            'dish_name' => 'Pâte rouge',
            'quantity' => 2,
            'unit_price' => 2500,
            'total_price' => 5000,
        ]);

        // Le téléphone est normalisé sur la commande mais masqué à la
        // réponse : le client n'a pas besoin de relire une PII entière.
        $this->assertSame('+2290123456789', $order->delivery_phone);
        $this->assertStringNotContainsString('+2290123456789', $response->getContent());
        $this->assertStringContainsString('89', (string) $response->json('order.customer_phone'));

        $event = $this->orderAuditEvent($order->id, 'order_created');
        $this->assertSame('system', $event->actor_type);
        $this->assertSame(9000, $event->after['total']);
        $this->assertSame('XOF', $event->after['currency']);
        $this->assertAuditHasNoPii($event->after);

        $analytics = DB::table('analytics_events')
            ->where('restaurant_id', $this->restaurant->id)
            ->where('type', 'order_created')
            ->where('subject_id', $order->id)
            ->first();

        $this->assertNotNull($analytics);
        $metadata = json_decode((string) $analytics->metadata, true);
        $this->assertSame(9000, $metadata['total']);
        $this->assertSame('XOF', $metadata['currency']);
        $this->assertAuditHasNoPii($metadata);
    }

    public function test_delivery_order_adds_the_restaurant_delivery_fee(): void
    {
        $this->restaurant->delivery_fee = 750;
        $this->restaurant->save();

        $this->postJson('/api/v1/orders', $this->payload([
            'fulfillment_type' => 'restaurant_delivery',
            'delivery_address' => '12 rue des Palmiers, Cotonou',
            'items' => [
                ['dish_id' => $this->dishOne->id, 'quantity' => 1],
            ],
        ]))
            ->assertCreated()
            ->assertJsonPath('order.subtotal', 2500)
            ->assertJsonPath('order.delivery_fee', 750)
            ->assertJsonPath('order.total', 3250)
            ->assertJsonPath('order.delivery_address', '12 rue des Palmiers, Cotonou');

        $this->rememberLatestOrder();
    }

    public function test_delivery_requires_an_address(): void
    {
        $this->postJson('/api/v1/orders', $this->payload([
            'fulfillment_type' => 'restaurant_delivery',
            'delivery_address' => null,
        ]))
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'VALIDATION_FAILED')
            ->assertJsonStructure(['error' => ['details' => ['delivery_address']]]);

        $this->assertSame(0, Order::where('restaurant_id', $this->restaurant->id)->count());
    }

    public function test_pickup_does_not_keep_an_address(): void
    {
        $this->postJson('/api/v1/orders', $this->payload([
            'fulfillment_type' => 'pickup',
            'delivery_address' => '12 rue des Palmiers, Cotonou',
        ]))
            ->assertCreated()
            ->assertJsonPath('order.delivery_address', null);

        $this->rememberLatestOrder();
    }

    public function test_server_rejects_an_unavailable_dish(): void
    {
        $this->dishOne->is_available = false;
        $this->dishOne->save();

        $this->postJson('/api/v1/orders', $this->payload([
            'items' => [['dish_id' => $this->dishOne->id, 'quantity' => 1]],
        ]))
            ->assertStatus(409)
            ->assertJsonPath('error.code', 'DISH_UNAVAILABLE')
            ->assertJsonPath('error.details.dish_id', $this->dishOne->id);

        $this->assertSame(0, Order::where('restaurant_id', $this->restaurant->id)->count());
    }

    public function test_server_rejects_a_dish_from_another_restaurant(): void
    {
        $otherRestaurant = $this->createRestaurant();
        $foreignDish = $this->createDish($otherRestaurant, ['name' => 'Plat étranger']);

        $this->postJson('/api/v1/orders', $this->payload([
            'items' => [['dish_id' => $foreignDish->id, 'quantity' => 1]],
        ]))
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'ORDER_RESTAURANT_MISMATCH');

        $this->assertSame(0, Order::where('restaurant_id', $this->restaurant->id)->count());
    }

    public function test_server_rejects_an_unknown_dish(): void
    {
        $this->postJson('/api/v1/orders', $this->payload([
            'items' => [['dish_id' => 999999, 'quantity' => 1]],
        ]))
            ->assertNotFound()
            ->assertJsonPath('error.code', 'DISH_NOT_FOUND');
    }

    public function test_server_rejects_a_falsified_price_without_creating_an_order(): void
    {
        $this->postJson('/api/v1/orders', $this->payload([
            'items' => [
                [
                    'dish_id' => $this->dishOne->id,
                    'quantity' => 1,
                    'unit_price' => 1,
                ],
            ],
        ]))
            ->assertStatus(409)
            ->assertJsonPath('error.code', 'ORDER_DISH_PRICE_CHANGED')
            ->assertJsonPath('error.details.dish_id', $this->dishOne->id);

        $this->assertSame(0, Order::where('restaurant_id', $this->restaurant->id)->count());
    }

    public function test_server_ignores_no_client_total_and_computes_its_own(): void
    {
        // Un prix attendu correct ne dispense pas du calcul serveur.
        $response = $this->postJson('/api/v1/orders', $this->payload([
            'items' => [
                [
                    'dish_id' => $this->dishTwo->id,
                    'quantity' => 2,
                    'unit_price' => 4000,
                ],
            ],
        ]))->assertCreated();

        $this->assertSame(8000, $response->json('order.total'));
        $this->rememberLatestOrder();
    }

    public function test_server_rejects_client_provided_totals(): void
    {
        $payload = $this->payload();
        $payload['subtotal'] = 1;
        $payload['total'] = 1;

        $this->postJson('/api/v1/orders', $payload)
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'VALIDATION_FAILED')
            ->assertJsonStructure(['error' => ['details' => ['subtotal']]]);

        $this->assertSame(0, Order::where('restaurant_id', $this->restaurant->id)->count());
    }

    public function test_server_rejects_a_client_provided_cancellation_reason(): void
    {
        $this->postJson('/api/v1/orders', $this->payload([
            'cancellation_reason' => 'Motif forgé par le client.',
        ]))
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'VALIDATION_FAILED')
            ->assertJsonStructure(['error' => ['details' => ['cancellation_reason']]]);

        $this->assertSame(0, Order::where('restaurant_id', $this->restaurant->id)->count());
    }

    public function test_server_rejects_control_characters_in_free_text(): void
    {
        $this->postJson('/api/v1/orders', $this->payload([
            'delivery_notes' => "Sans piment\0et sans oignon.",
        ]))
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'VALIDATION_FAILED')
            ->assertJsonStructure(['error' => ['details' => ['delivery_notes']]]);

        $this->assertSame(0, Order::where('restaurant_id', $this->restaurant->id)->count());
    }

    public function test_server_rejects_invalid_quantities(): void
    {
        foreach ([0, -1, 21] as $quantity) {
            $response = $this->postJson('/api/v1/orders', $this->payload([
                'items' => [['dish_id' => $this->dishOne->id, 'quantity' => $quantity]],
            ]))
                ->assertStatus(422)
                ->assertJsonPath('error.code', 'VALIDATION_FAILED');

            $this->assertArrayHasKey(
                'items.0.quantity',
                (array) $response->json('error.details'),
            );
        }

        $this->assertSame(0, Order::where('restaurant_id', $this->restaurant->id)->count());
    }

    public function test_server_rejects_an_empty_order(): void
    {
        $this->postJson('/api/v1/orders', $this->payload(['items' => []]))
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'VALIDATION_FAILED');
    }

    public function test_double_submission_with_the_same_key_returns_the_same_order(): void
    {
        $payload = $this->payload();

        $first = $this->postJson('/api/v1/orders', $payload)->assertCreated();
        $second = $this->postJson('/api/v1/orders', $payload)->assertOk();

        $this->assertSame(
            $first->json('order.reference'),
            $second->json('order.reference'),
        );
        $this->assertSame(
            1,
            Order::where('restaurant_id', $this->restaurant->id)->count(),
        );

        // Seule l'empreinte est stockée, jamais la clé brute du client.
        $this->assertDatabaseMissing('orders', [
            'idempotency_key' => $payload['idempotency_key'],
        ]);
        $this->assertDatabaseHas('orders', [
            'idempotency_key' => hash('sha256', (string) $payload['idempotency_key']),
        ]);

        $this->orderIds[] = Order::where('reference', $first->json('order.reference'))->value('id');
    }

    public function test_database_rejects_two_orders_with_the_same_idempotency_key(): void
    {
        $key = hash('sha256', 'revue-securite-72');

        $first = Order::factory()->create([
            'restaurant_id' => $this->restaurant->id,
            'client_id' => $this->owner->id,
            'idempotency_key' => $key,
            'fulfillment_type' => 'pickup',
            'delivery_address' => null,
            'customer_name' => 'Première commande',
            'delivery_phone' => '+2290123456789',
            'delivery_notes' => null,
        ]);
        $this->orderIds[] = $first->id;

        $this->expectException(QueryException::class);

        Order::factory()->create([
            'restaurant_id' => $this->restaurant->id,
            'client_id' => $this->owner->id,
            'idempotency_key' => $key,
            'fulfillment_type' => 'pickup',
            'delivery_address' => null,
            'customer_name' => 'Seconde commande',
            'delivery_phone' => '+2290123456789',
            'delivery_notes' => null,
        ]);
    }

    public function test_same_idempotency_key_with_another_phone_is_conflict_and_leaks_nothing(): void
    {
        $payload = $this->payload();
        $first = $this->postJson('/api/v1/orders', $payload)->assertCreated();

        $other = $payload;
        $other['customer_phone'] = '+229 97 00 00 00';

        $response = $this->postJson('/api/v1/orders', $other)
            ->assertStatus(409)
            ->assertJsonPath('error.code', 'ORDER_IDEMPOTENCY_CONFLICT');

        $this->assertStringNotContainsString(
            (string) $first->json('order.reference'),
            $response->getContent(),
        );

        $this->orderIds[] = Order::where('reference', $first->json('order.reference'))->value('id');
    }

    public function test_online_payment_creates_an_order_with_a_signed_start_url(): void
    {
        $response = $this->postJson('/api/v1/orders', $this->payload([
            'payment_method' => 'mobile_money',
        ]))->assertCreated()
            ->assertJsonPath('order.payment_method', 'mobile_money')
            ->assertJsonPath('order.payment_status', 'pending')
            ->assertJsonPath('order.payment', null);

        $this->assertIsString($response->json('order.payment_start_url'));

        $this->orderIds[] = (int) Order::where(
            'reference',
            $response->json('order.reference'),
        )->value('id');
    }

    public function test_replaying_a_key_returns_the_original_cash_order(): void
    {
        $payload = $this->payload();
        $created = $this->postJson('/api/v1/orders', $payload)->assertCreated();

        $this->orderIds[] = (int) Order::where(
            'reference',
            $created->json('order.reference'),
        )->value('id');

        $replay = $payload;
        $replay['payment_method'] = 'mobile_money';

        $this->postJson('/api/v1/orders', $replay)
            ->assertOk()
            ->assertJsonPath('order.payment_method', 'cash');

        $this->assertSame(
            1,
            Order::where('restaurant_id', $this->restaurant->id)->count(),
        );
    }

    public function test_unverified_or_inactive_restaurant_cannot_receive_orders(): void
    {
        $this->restaurant->is_verified = false;
        $this->restaurant->save();

        $this->postJson('/api/v1/orders', $this->payload())
            ->assertForbidden()
            ->assertJsonPath('error.code', 'RESTAURANT_UNVERIFIED');

        $this->restaurant->is_verified = true;
        $this->restaurant->is_active = false;
        $this->restaurant->save();

        $this->postJson('/api/v1/orders', $this->payload())
            ->assertForbidden()
            ->assertJsonPath('error.code', 'RESTAURANT_INACTIVE');
    }

    public function test_pending_restaurant_is_invisible_to_order_creation(): void
    {
        $this->restaurant->onboarding_status = 'pending';
        $this->restaurant->save();

        $this->postJson('/api/v1/orders', $this->payload())
            ->assertNotFound()
            ->assertJsonPath('error.code', 'RESTAURANT_NOT_FOUND');
    }

    public function test_customer_name_is_kept_as_text_and_returned_as_json(): void
    {
        $name = '<script>alert(1)</script>';

        $response = $this->postJson('/api/v1/orders', $this->payload([
            'customer_name' => $name,
        ]))->assertCreated();

        $reference = (string) $response->json('order.reference');
        $order = Order::where('reference', $reference)->firstOrFail();
        $this->orderIds[] = $order->id;

        $this->assertSame($name, $order->customer_name);
        $this->assertSame($name, $response->json('order.customer_name'));
        $this->assertStringStartsWith(
            'application/json',
            (string) $response->headers->get('Content-Type'),
        );
    }

    public function test_guest_tracks_an_order_with_reference_and_phone(): void
    {
        $created = $this->postJson('/api/v1/orders', $this->payload([
            'items' => [['dish_id' => $this->dishOne->id, 'quantity' => 2]],
        ]))->assertCreated();

        $reference = (string) $created->json('order.reference');
        $this->orderIds[] = Order::where('reference', $reference)->value('id');

        $tracked = $this->postJson('/api/v1/orders/track', [
            'reference' => Str::lower($reference),
            'phone' => '+229 01 23 45 67 89',
        ])
            ->assertOk()
            ->assertJsonPath('order.reference', $reference)
            ->assertJsonPath('order.status', 'pending')
            ->assertJsonPath('order.total', 5000)
            ->assertJsonPath('order.items.0.dish_name', 'Pâte rouge')
            ->assertJsonPath('order.restaurant.slug', $this->restaurant->slug);

        $this->assertStringNotContainsString(
            '+2290123456789',
            (string) $tracked->getContent(),
        );

        // Une référence connue avec un autre téléphone ne révèle rien.
        $this->postJson('/api/v1/orders/track', [
            'reference' => $reference,
            'phone' => '+229 97 00 00 00',
        ])
            ->assertNotFound()
            ->assertJsonPath('error.code', 'ORDER_NOT_FOUND');
    }

    public function test_guest_tracking_does_not_return_a_client_order(): void
    {
        $client = $this->trackAnalyticsUser(User::factory()->create([
            'role' => 'client',
            'email' => 'order-client-'.Str::uuid().'@example.test',
        ]));

        $order = Order::factory()->create([
            'restaurant_id' => $this->restaurant->id,
            'client_id' => $client->id,
            'reference' => 'NUD-20261127-CLIENT0001',
            'fulfillment_type' => 'pickup',
            'delivery_address' => null,
            'customer_name' => 'Compte Client',
            'delivery_phone' => '+2290123456789',
            'delivery_notes' => 'Note du compte.',
        ]);
        $this->orderIds[] = $order->id;

        $this->postJson('/api/v1/orders/track', [
            'reference' => $order->reference,
            'phone' => '+229 01 23 45 67 89',
        ])
            ->assertNotFound()
            ->assertJsonPath('error.code', 'ORDER_NOT_FOUND');
    }

    public function test_order_routes_require_json(): void
    {
        $this->post('/api/v1/orders', [])->assertStatus(415);
        $this->post('/api/v1/orders/track', [])->assertStatus(415);
    }

    public function test_order_creation_is_rate_limited(): void
    {
        for ($attempt = 0; $attempt < 10; $attempt++) {
            $this->postJson('/api/v1/orders', [])->assertStatus(422);
        }

        $this->postJson('/api/v1/orders', [])
            ->assertStatus(429)
            ->assertJsonPath('error.code', 'RATE_LIMITED');
    }

    public function test_order_tracking_is_rate_limited(): void
    {
        // Références distinctes pour isoler le plafond par IP du plafond par
        // référence ajouté par la revue sécurité.
        for ($attempt = 0; $attempt < 30; $attempt++) {
            $this->postJson('/api/v1/orders/track', [
                'reference' => sprintf('NUD-20261127-%010d', $attempt),
            ])->assertStatus(422);
        }

        $this->postJson('/api/v1/orders/track', [
            'reference' => 'NUD-20261127-9999999999',
        ])
            ->assertStatus(429)
            ->assertJsonPath('error.code', 'RATE_LIMITED');
    }

    public function test_order_tracking_is_rate_limited_per_reference(): void
    {
        // IP distincte : le plafond par IP du test précédent ne doit pas
        // masquer le plafond par référence.
        $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.2']);

        for ($attempt = 0; $attempt < 10; $attempt++) {
            $this->postJson('/api/v1/orders/track', [
                'reference' => 'NUD-20261127-ABCDEFGHIJ',
            ])->assertStatus(422);
        }

        $this->postJson('/api/v1/orders/track', [
            'reference' => 'NUD-20261127-ABCDEFGHIJ',
        ])
            ->assertStatus(429)
            ->assertJsonPath('error.code', 'RATE_LIMITED');
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return array_replace([
            'restaurant_id' => $this->restaurant->id,
            'fulfillment_type' => 'pickup',
            'customer_name' => 'Awa Sossou',
            'customer_phone' => '+229 01 23 45 67 89',
            'delivery_address' => null,
            'delivery_notes' => 'Sans piment',
            'payment_method' => 'cash',
            'idempotency_key' => (string) Str::uuid(),
            'items' => [
                ['dish_id' => $this->dishOne->id, 'quantity' => 1],
            ],
        ], $overrides);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function createRestaurant(array $attributes = []): Restaurant
    {
        $restaurant = Restaurant::factory()->create([
            'owner_id' => $this->owner->id,
            'onboarding_status' => 'approved',
            'is_active' => true,
            'is_verified' => true,
            'delivery_fee' => 500,
            ...$attributes,
        ]);

        $this->restaurantIds[] = $restaurant->id;
        $this->trackAnalyticsRestaurant($restaurant);

        return $restaurant;
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function createDish(Restaurant $restaurant, array $attributes = []): Dish
    {
        $category = Category::factory()->create([
            'restaurant_id' => $restaurant->id,
            'name' => 'Catégorie '.Str::random(8),
        ]);

        return Dish::factory()->create([
            'restaurant_id' => $restaurant->id,
            'category_id' => $category->id,
            'is_available' => true,
            ...$attributes,
        ]);
    }

    private function rememberLatestOrder(): void
    {
        $this->orderIds[] = (int) Order::where('restaurant_id', $this->restaurant->id)
            ->latest('id')
            ->value('id');
    }

    private function orderAuditEvent(int $orderId, string $type): AuditEvent
    {
        return AuditEvent::where('subject_type', 'order')
            ->where('subject_id', $orderId)
            ->where('type', $type)
            ->latest('id')
            ->firstOrFail();
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function assertAuditHasNoPii(array $payload): void
    {
        $json = json_encode($payload, JSON_THROW_ON_ERROR);

        foreach ([
            'Awa Sossou',
            '+2290123456789',
            '+229 01 23 45 67 89',
            'Sans piment',
            '12 rue des Palmiers',
        ] as $value) {
            $this->assertStringNotContainsString($value, $json);
        }
    }

    private function deleteAuditEvents(): void
    {
        $orderIds = Order::withTrashed()
            ->whereIn('restaurant_id', $this->restaurantIds)
            ->pluck('id')
            ->all();

        $subjectIds = array_values(array_unique(array_filter([
            ...$orderIds,
            ...$this->orderIds,
        ])));

        if ($subjectIds === []) {
            return;
        }

        DB::statement("SELECT set_config('nudutin.audit_prune', 'on', false)");

        try {
            DB::table('audit_events')
                ->where('subject_type', 'order')
                ->whereIn('subject_id', $subjectIds)
                ->delete();
        } finally {
            DB::statement("SELECT set_config('nudutin.audit_prune', 'off', false)");
        }
    }
}
