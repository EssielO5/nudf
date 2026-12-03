<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Http\Middleware\ApiCacheControl;
use App\Models\AuditEvent;
use App\Models\Order;
use App\Models\Restaurant;
use App\Models\User;
use App\Support\PhoneNumber;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CleansAnalyticsFixtures;
use Tests\Concerns\SeedsTestDatabase;
use Tests\TestCase;

/**
 * Back-office admin des commandes, en lecture seule (ticket #75, ADR-022).
 *
 * L'admin liste et consulte les commandes pour le support. Les coordonnées du
 * client sont masquées par défaut et ne sont révélées que par une action
 * explicite, auditée. Aucune route admin ne change le statut d'une commande ;
 * un client ou un restaurateur reçoit 403.
 */
class AdminOrderTest extends TestCase
{
    use CleansAnalyticsFixtures;
    use SeedsTestDatabase;

    private User $admin;

    private User $owner;

    private User $client;

    private Restaurant $restaurant;

    private Restaurant $otherRestaurant;

    protected function setUp(): void
    {
        parent::setUp();

        $this->migrateAndSeedOnce();

        $this->admin = $this->trackAnalyticsUser(User::factory()->create([
            'role' => 'admin',
            'email' => 'admin-orders-'.Str::uuid().'@example.test',
            'email_verified_at' => now(),
        ]));

        $this->owner = $this->trackAnalyticsUser(User::factory()->create([
            'role' => 'restaurant',
            'email' => 'admin-orders-owner-'.Str::uuid().'@example.test',
        ]));

        $this->client = $this->trackAnalyticsUser(User::factory()->create([
            'role' => 'client',
            'email' => 'admin-orders-client-'.Str::uuid().'@example.test',
        ]));

        $this->restaurant = $this->trackAnalyticsRestaurant(Restaurant::factory()->create([
            'owner_id' => $this->owner->id,
            'name' => 'Chez Awa Admin',
            'onboarding_status' => 'approved',
            'is_active' => true,
            'is_verified' => true,
        ]));

        $this->otherRestaurant = $this->trackAnalyticsRestaurant(Restaurant::factory()->create([
            'name' => 'Chez Koffi Admin',
            'onboarding_status' => 'approved',
            'is_active' => true,
            'is_verified' => true,
        ]));
    }

    protected function tearDown(): void
    {
        $this->cleanUpAnalyticsFixtures();

        parent::tearDown();
    }

    public function test_admin_lists_paginated_orders_without_personal_data(): void
    {
        $pending = $this->makeOrder([
            'reference' => 'NUD-ADMIN-'.Str::upper(Str::random(10)),
        ]);
        $confirmed = $this->makeOrder([
            'reference' => 'NUD-ADMIN-'.Str::upper(Str::random(10)),
            'status' => 'confirmed',
            'restaurant_id' => $this->otherRestaurant->id,
        ]);

        Sanctum::actingAs($this->admin);

        $response = $this->getJson('/api/v1/admin/orders?per_page=1')
            ->assertOk()
            ->assertHeader('Cache-Control', ApiCacheControl::PRIVATE_CACHE)
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('meta.per_page', 1)
            ->assertJsonPath('meta.last_page', 2)
            ->assertJsonPath('data.0.id', $confirmed->id)
            ->assertJsonPath('data.0.reference', $confirmed->reference)
            ->assertJsonPath('data.0.status', 'confirmed')
            ->assertJsonPath('data.0.restaurant.name', 'Chez Koffi Admin')
            ->assertJsonMissingPath('data.0.customer_name')
            ->assertJsonMissingPath('data.0.customer_phone')
            ->assertJsonMissingPath('data.0.delivery_address')
            ->assertJsonMissingPath('data.0.delivery_notes')
            ->assertJsonMissingPath('data.0.items');

        $payload = (string) $response->getContent();

        $this->assertStringNotContainsString('+2290123456789', $payload);
        $this->assertStringNotContainsString('12 rue des Palmiers', $payload);
        $this->assertStringNotContainsString('Awa Sossou', $payload);

        $this->getJson('/api/v1/admin/orders?per_page=1&page=2')
            ->assertOk()
            ->assertJsonPath('data.0.id', $pending->id);

        $this->getJson('/api/v1/admin/orders?per_page=101')
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'VALIDATION_FAILED');
    }

    public function test_admin_filters_by_status_restaurant_and_period(): void
    {
        $pending = $this->makeOrder();
        $delivered = $this->makeOrder([
            'status' => 'delivered',
            'restaurant_id' => $this->otherRestaurant->id,
        ]);
        $delivered->forceFill(['created_at' => now()->subDays(3)])->saveQuietly();

        Sanctum::actingAs($this->admin);

        $this->getJson('/api/v1/admin/orders?status=pending')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $pending->id);

        $this->getJson('/api/v1/admin/orders?restaurant_id='.$this->otherRestaurant->id)
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $delivered->id);

        $this->getJson('/api/v1/admin/orders?from='.now()->subDay()->toDateString())
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $pending->id);

        $this->getJson('/api/v1/admin/orders?from='.now()->subDays(4)->toDateString()
            .'&to='.now()->subDays(2)->toDateString())
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $delivered->id);

        $this->getJson('/api/v1/admin/orders?status=review')
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'VALIDATION_FAILED');

        $this->getJson('/api/v1/admin/orders?restaurant_id=999999')
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'VALIDATION_FAILED');

        $this->getJson('/api/v1/admin/orders?from=2026-12-01&to=2026-11-01')
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'VALIDATION_FAILED');
    }

    public function test_admin_reads_masked_detail_and_each_access_is_audited(): void
    {
        $order = $this->makeOrder();
        $this->addItem($order, 'Poulet braisé', 2, 2500);

        Sanctum::actingAs($this->admin);

        $response = $this->getJson('/api/v1/admin/orders/'.$order->id)
            ->assertOk()
            ->assertHeader('Cache-Control', ApiCacheControl::PRIVATE_CACHE)
            ->assertJsonPath('order.id', $order->id)
            ->assertJsonPath('order.reference', $order->reference)
            ->assertJsonPath('order.customer_name', 'Awa Sossou')
            ->assertJsonPath('order.fulfillment_type', 'restaurant_delivery')
            ->assertJsonPath('order.payment_method', 'cash')
            ->assertJsonPath('order.items.0.dish_name', 'Poulet braisé')
            ->assertJsonPath('order.items.0.quantity', 2)
            ->assertJsonPath('order.total', 5500)
            ->assertJsonPath('order.restaurant.name', 'Chez Awa Admin')
            ->assertJsonPath('order.personal_data.revealed', false)
            ->assertJsonPath(
                'order.personal_data.masked_fields',
                ['customer_phone', 'delivery_address', 'delivery_notes'],
            )
            ->assertJsonPath(
                'order.customer_phone',
                PhoneNumber::mask('+2290123456789'),
            )
            ->assertJsonPath('order.delivery_address', null)
            ->assertJsonPath('order.delivery_notes', null);

        $payload = (string) $response->getContent();
        $this->assertStringNotContainsString('+2290123456789', $payload);
        $this->assertStringNotContainsString('12 rue des Palmiers', $payload);
        $this->assertStringNotContainsString('Sonnez au portail.', $payload);

        $this->getJson('/api/v1/admin/orders/'.$order->id)->assertOk();

        $events = AuditEvent::query()
            ->where('subject_type', 'order')
            ->where('subject_id', $order->id)
            ->where('type', 'admin_order_viewed')
            ->orderBy('id')
            ->get();

        $this->assertCount(2, $events);
        $this->assertSame('user', $events[0]->actor_type);
        $this->assertSame($this->admin->id, $events[0]->actor_id);
        $this->assertSame('restaurant_delivery', $events[0]->after['fulfillment_type']);

        // La référence publique reste hors du journal : le sujet `order` et
        // son identifiant suffisent à retrouver la commande, comme pour
        // `order_created`.
        $this->assertArrayNotHasKey('reference', $events[0]->after);

        $auditPayload = (string) json_encode($events[0]->after);
        $this->assertStringNotContainsString($order->reference, $auditPayload);
        $this->assertStringNotContainsString('+2290123456789', $auditPayload);
        $this->assertStringNotContainsString('12 rue des Palmiers', $auditPayload);
    }

    public function test_explicit_reveal_returns_full_data_and_is_audited(): void
    {
        $order = $this->makeOrder();

        Sanctum::actingAs($this->admin);

        $this->postJson('/api/v1/admin/orders/'.$order->id.'/reveal')
            ->assertOk()
            ->assertHeader('Cache-Control', ApiCacheControl::PRIVATE_CACHE)
            ->assertJsonPath('order.customer_phone', '+2290123456789')
            ->assertJsonPath('order.delivery_address', '12 rue des Palmiers, Cotonou')
            ->assertJsonPath('order.delivery_notes', 'Sonnez au portail.')
            ->assertJsonPath('order.personal_data.revealed', true)
            ->assertJsonPath('order.personal_data.masked_fields', []);

        $event = AuditEvent::query()
            ->where('subject_type', 'order')
            ->where('subject_id', $order->id)
            ->where('type', 'admin_order_personal_data_revealed')
            ->latest('id')
            ->first();

        $this->assertNotNull($event);
        $this->assertSame('user', $event->actor_type);
        $this->assertSame($this->admin->id, $event->actor_id);
        $this->assertSame(
            ['customer_phone', 'delivery_address', 'delivery_notes'],
            $event->after['fields'],
        );

        $auditPayload = (string) json_encode($event->after);
        $this->assertStringNotContainsString('+2290123456789', $auditPayload);
        $this->assertStringNotContainsString('12 rue des Palmiers', $auditPayload);
        $this->assertStringNotContainsString('Sonnez au portail.', $auditPayload);

        // La révélation est aussi un accès au détail : les deux traces
        // existent, mais restent distinctes.
        $this->assertSame(
            1,
            AuditEvent::query()
                ->where('subject_type', 'order')
                ->where('subject_id', $order->id)
                ->where('type', 'admin_order_viewed')
                ->count(),
        );

        // La révélation n'est pas persistée : la lecture suivante remasque.
        $this->getJson('/api/v1/admin/orders/'.$order->id)
            ->assertOk()
            ->assertJsonPath('order.personal_data.revealed', false)
            ->assertJsonPath('order.delivery_address', null);
    }

    public function test_admin_order_audit_is_written_before_the_response_without_the_queue(): void
    {
        $order = $this->makeOrder();

        Sanctum::actingAs($this->admin);
        Queue::fake();

        $this->getJson('/api/v1/admin/orders/'.$order->id)->assertOk();

        $this->assertDatabaseHas('audit_events', [
            'subject_type' => 'order',
            'subject_id' => $order->id,
            'type' => 'admin_order_viewed',
            'actor_id' => $this->admin->id,
        ]);

        $this->postJson('/api/v1/admin/orders/'.$order->id.'/reveal')
            ->assertOk();

        $this->assertDatabaseHas('audit_events', [
            'subject_type' => 'order',
            'subject_id' => $order->id,
            'type' => 'admin_order_personal_data_revealed',
            'actor_id' => $this->admin->id,
        ]);

        // Aucune preuve ne dépend d'un worker : le job d'audit n'est pas mis
        // en file pour ces deux lectures de support.
        Queue::assertNothingPushed();
    }

    public function test_admin_cannot_change_an_order_status(): void
    {
        $order = $this->makeOrder();

        Sanctum::actingAs($this->admin);

        foreach (['accept', 'reject', 'transition', 'cancel'] as $action) {
            $this->postJson('/api/v1/admin/orders/'.$order->id.'/'.$action)
                ->assertNotFound();
        }

        $this->patchJson('/api/v1/admin/orders/'.$order->id, ['status' => 'confirmed'])
            ->assertStatus(405);

        $this->assertSame('pending', $order->fresh()->status);
        $this->assertSame(0, DB::table('order_status_events')->where('order_id', $order->id)->count());
    }

    public function test_anonymous_client_and_restaurant_are_refused(): void
    {
        $order = $this->makeOrder();

        $this->getJson('/api/v1/admin/orders')->assertUnauthorized();
        $this->getJson('/api/v1/admin/orders/restaurants')->assertUnauthorized();
        $this->getJson('/api/v1/admin/orders/'.$order->id)->assertUnauthorized();
        $this->postJson('/api/v1/admin/orders/'.$order->id.'/reveal')->assertUnauthorized();

        foreach ([$this->client, $this->owner] as $user) {
            Sanctum::actingAs($user);

            $this->getJson('/api/v1/admin/orders')->assertForbidden();
            $this->getJson('/api/v1/admin/orders/restaurants')->assertForbidden();
            $this->getJson('/api/v1/admin/orders/'.$order->id)->assertForbidden();
            $this->postJson('/api/v1/admin/orders/'.$order->id.'/reveal')->assertForbidden();
        }

        $this->assertSame(
            0,
            AuditEvent::query()
                ->where('subject_type', 'order')
                ->where('subject_id', $order->id)
                ->whereIn('type', ['admin_order_viewed', 'admin_order_personal_data_revealed'])
                ->count(),
        );
    }

    public function test_unknown_order_is_not_found(): void
    {
        Sanctum::actingAs($this->admin);

        $this->getJson('/api/v1/admin/orders/999999')
            ->assertNotFound()
            ->assertJsonPath('error.code', 'ORDER_NOT_FOUND');

        $this->postJson('/api/v1/admin/orders/999999/reveal')
            ->assertNotFound()
            ->assertJsonPath('error.code', 'ORDER_NOT_FOUND');
    }

    public function test_cancellation_reason_is_masked_until_reveal(): void
    {
        $reason = 'Le client a demandé un rappel au +229 01 97 00 00 75.';
        $order = $this->makeOrder([
            'status' => 'cancelled',
            'cancellation_reason' => $reason,
        ]);

        Sanctum::actingAs($this->admin);

        $response = $this->getJson('/api/v1/admin/orders/'.$order->id)
            ->assertOk()
            ->assertJsonPath('order.cancellation_reason', null)
            ->assertJsonPath('order.personal_data.revealed', false);

        $this->assertContains(
            'cancellation_reason',
            $response->json('order.personal_data.masked_fields'),
        );
        $this->assertStringNotContainsString($reason, (string) $response->getContent());

        $this->postJson('/api/v1/admin/orders/'.$order->id.'/reveal')
            ->assertOk()
            ->assertJsonPath('order.cancellation_reason', $reason)
            ->assertJsonPath('order.personal_data.revealed', true);
    }

    public function test_soft_deleted_restaurant_still_renders_for_support(): void
    {
        $order = $this->makeOrder();

        $this->restaurant->delete();

        Sanctum::actingAs($this->admin);

        $this->getJson('/api/v1/admin/orders')
            ->assertOk()
            ->assertJsonPath('data.0.restaurant.name', 'Chez Awa Admin');

        $this->getJson('/api/v1/admin/orders/'.$order->id)
            ->assertOk()
            ->assertJsonPath('order.restaurant.name', 'Chez Awa Admin');

        // Le suivi public garde le nom historique : la relation commande vers
        // restaurant inclut les fiches supprimées logiquement.
        $this->postJson('/api/v1/orders/track', [
            'reference' => $order->reference,
            'phone' => '+2290123456789',
        ])
            ->assertOk()
            ->assertJsonPath('order.restaurant.name', 'Chez Awa Admin');
    }

    public function test_restaurant_filter_options_include_deleted_restaurants_without_pii(): void
    {
        $this->restaurant->delete();

        Sanctum::actingAs($this->admin);

        $response = $this->getJson('/api/v1/admin/orders/restaurants')
            ->assertOk()
            ->assertJsonFragment(['name' => 'Chez Awa Admin'])
            ->assertJsonFragment(['name' => 'Chez Koffi Admin'])
            ->assertJsonMissingPath('data.0.phone')
            ->assertJsonMissingPath('data.0.email')
            ->assertJsonMissingPath('data.0.address');

        $this->assertArrayNotHasKey('phone', $response->json('data.0'));
    }

    public function test_restaurant_filter_options_are_bounded_and_searchable(): void
    {
        $prefix = 'Support Options '.Str::uuid();
        $first = $this->trackAnalyticsRestaurant(Restaurant::factory()->create([
            'name' => $prefix.' A',
        ]));
        $second = $this->trackAnalyticsRestaurant(Restaurant::factory()->create([
            'name' => $prefix.' B',
        ]));

        Sanctum::actingAs($this->admin);

        // Recherche par nom, sans charger les autres fiches de l'annuaire.
        $this->getJson('/api/v1/admin/orders/restaurants?q='.urlencode($prefix))
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonFragment(['name' => $first->name])
            ->assertJsonFragment(['name' => $second->name]);

        // Le plafond borne la réponse d'une liste de support.
        $this->getJson('/api/v1/admin/orders/restaurants?limit=1')
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $this->getJson('/api/v1/admin/orders/restaurants?limit=501')
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'VALIDATION_FAILED');

        $this->getJson('/api/v1/admin/orders/restaurants?limit=0')
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'VALIDATION_FAILED');

        $this->getJson('/api/v1/admin/orders/restaurants?q='.str_repeat('a', 101))
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'VALIDATION_FAILED');
    }

    public function test_restaurant_filter_options_always_include_the_selected_restaurant(): void
    {
        $token = 'Hors Recherche '.Str::uuid();
        $selected = $this->trackAnalyticsRestaurant(Restaurant::factory()->create([
            'name' => $token,
        ]));
        $match = $this->trackAnalyticsRestaurant(Restaurant::factory()->create([
            'name' => 'Zz Cible '.Str::uuid(),
        ]));

        Sanctum::actingAs($this->admin);

        // La fiche sélectionnée reste proposée même si elle sort de la
        // recherche ou de la limite, une seule fois, en premier.
        $response = $this->getJson('/api/v1/admin/orders/restaurants?limit=1&q='.urlencode('Zz Cible')
            .'&restaurant_id='.$selected->id)
            ->assertOk()
            ->assertJsonPath('data.0.id', $selected->id)
            ->assertJsonPath('data.0.name', $token)
            ->assertJsonCount(2, 'data');

        $this->assertSame([$selected->id, $match->id], array_column($response->json('data'), 'id'));

        // Pas de doublon quand elle correspond déjà à la recherche.
        $this->getJson('/api/v1/admin/orders/restaurants?q='.urlencode('Zz Cible')
            .'&restaurant_id='.$match->id)
            ->assertOk()
            ->assertJsonCount(1, 'data');

        // Identifiant inconnu : ignoré. Identifiant invalide : refusé.
        $this->getJson('/api/v1/admin/orders/restaurants?limit=1&restaurant_id=2147483646')
            ->assertOk()
            ->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/admin/orders/restaurants?restaurant_id=abc')
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'VALIDATION_FAILED');
        $this->getJson('/api/v1/admin/orders/restaurants?restaurant_id=0')
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'VALIDATION_FAILED');

        $response = $this->getJson('/api/v1/admin/orders/restaurants?restaurant_id='.$selected->id)
            ->assertOk();
        $this->assertArrayNotHasKey('phone', $response->json('data.0'));
    }

    public function test_soft_deleted_order_is_hidden_from_list_and_detail(): void
    {
        $order = $this->makeOrder();
        $order->delete();

        Sanctum::actingAs($this->admin);

        // Une commande supprimée logiquement sort de la liste et du support :
        // le journal et l'historique ne doivent pas ressusciter une commande
        // effacée.
        $this->getJson('/api/v1/admin/orders?per_page=100')
            ->assertOk()
            ->assertJsonMissing(['reference' => $order->reference]);

        $this->getJson('/api/v1/admin/orders/'.$order->id)
            ->assertNotFound()
            ->assertJsonPath('error.code', 'ORDER_NOT_FOUND');

        $this->postJson('/api/v1/admin/orders/'.$order->id.'/reveal')
            ->assertNotFound()
            ->assertJsonPath('error.code', 'ORDER_NOT_FOUND');
    }

    public function test_validation_errors_and_missing_orders_never_log_or_echo_pii(): void
    {
        $phone = '+2290123456789';

        Sanctum::actingAs($this->admin);

        Log::spy();

        $response = $this->getJson(
            '/api/v1/admin/orders?status='.urlencode($phone),
        )
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'VALIDATION_FAILED');

        $this->assertStringNotContainsString($phone, (string) $response->getContent());

        $this->getJson('/api/v1/admin/orders/999999')
            ->assertNotFound()
            ->assertJsonPath('error.code', 'ORDER_NOT_FOUND');

        Log::shouldNotHaveReceived('error');
        Log::shouldNotHaveReceived('critical');
    }

    public function test_admin_order_reads_are_rate_limited(): void
    {
        $order = $this->makeOrder();

        Sanctum::actingAs($this->admin);

        for ($attempt = 0; $attempt < 30; $attempt++) {
            $this->getJson('/api/v1/admin/orders')->assertOk();
        }

        $this->getJson('/api/v1/admin/orders')
            ->assertStatus(429)
            ->assertJsonPath('error.code', 'RATE_LIMITED');

        // Le détail et les options de filtre partagent le budget de la liste :
        // les trois lectures sont bornées par le même compteur `admin-orders`.
        $this->getJson('/api/v1/admin/orders/'.$order->id)
            ->assertStatus(429)
            ->assertJsonPath('error.code', 'RATE_LIMITED');

        $this->getJson('/api/v1/admin/orders/restaurants')
            ->assertStatus(429)
            ->assertJsonPath('error.code', 'RATE_LIMITED');
    }

    public function test_admin_order_reveals_are_rate_limited(): void
    {
        $order = $this->makeOrder();

        Sanctum::actingAs($this->admin);

        for ($attempt = 0; $attempt < 10; $attempt++) {
            $this->postJson('/api/v1/admin/orders/'.$order->id.'/reveal')->assertOk();
        }

        $this->postJson('/api/v1/admin/orders/'.$order->id.'/reveal')
            ->assertStatus(429)
            ->assertJsonPath('error.code', 'RATE_LIMITED');
    }

    public function test_admin_order_routes_are_stateful_and_csrf_protected(): void
    {
        $names = [
            'api.v1.admin.orders.index',
            'api.v1.admin.orders.restaurants',
            'api.v1.admin.orders.show',
            'api.v1.admin.orders.reveal',
        ];

        $excluded = app(ValidateCsrfToken::class)->getExcludedPaths();

        foreach ($names as $name) {
            $route = Route::getRoutes()->getByName($name);

            $this->assertNotNull($route, 'Route absente : '.$name.'.');

            $this->assertContains(
                EnsureFrontendRequestsAreStateful::class,
                $route->gatherMiddleware(),
                'La route '.$name.' doit rester stateful pour que le CSRF s\'applique.',
            );

            $this->assertFalse(
                collect($excluded)->contains(
                    static fn (string $except): bool => Str::is($except, $route->uri()),
                ),
                'La route '.$name.' ne doit pas être exemptée de CSRF.',
            );
        }
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function makeOrder(array $overrides = []): Order
    {
        return Order::factory()->create([
            'restaurant_id' => $this->restaurant->id,
            'client_id' => null,
            'status' => 'pending',
            'fulfillment_type' => 'restaurant_delivery',
            'customer_name' => 'Awa Sossou',
            'delivery_address' => '12 rue des Palmiers, Cotonou',
            'delivery_phone' => '+2290123456789',
            'delivery_notes' => 'Sonnez au portail.',
            'payment_method' => 'cash',
            'payment_status' => 'pending',
            'subtotal' => 5000,
            'delivery_fee' => 500,
            'total' => 5500,
            'currency' => 'XOF',
            'confirmed_at' => null,
            'prepared_at' => null,
            'delivered_at' => null,
            'cancelled_at' => null,
            ...$overrides,
        ]);
    }

    private function addItem(Order $order, string $name, int $quantity, int $unitPrice): void
    {
        $order->items()->create([
            'dish_id' => 1,
            'dish_name' => $name,
            'quantity' => $quantity,
            'unit_price' => $unitPrice,
            'total_price' => $quantity * $unitPrice,
        ]);
    }
}
