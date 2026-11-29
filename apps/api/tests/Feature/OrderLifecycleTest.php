<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Mail\OrderStatusUpdate;
use App\Mail\RestaurantNewOrder;
use App\Models\AuditEvent;
use App\Models\Order;
use App\Models\Restaurant;
use App\Models\User;
use App\Orders\OrderLifecycle;
use App\Orders\OrderRejected;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CleansAnalyticsFixtures;
use Tests\Concerns\SeedsTestDatabase;
use Tests\TestCase;

/**
 * Cycle de commande restaurant et suivi client (ticket #73, ADR-028).
 *
 * Le restaurateur accepte, refuse ou fait avancer une commande de son
 * restaurant. Le client annule avant acceptation et suit le statut par
 * référence et téléphone. Chaque transition est tracée dans
 * `order_status_events`, auditée et analysée ; une commande sans réponse est
 * annulée par `orders:expire`.
 */
class OrderLifecycleTest extends TestCase
{
    use CleansAnalyticsFixtures;
    use SeedsTestDatabase;

    private User $owner;

    private User $client;

    private Restaurant $restaurant;

    protected function setUp(): void
    {
        parent::setUp();

        $this->migrateAndSeedOnce();

        $this->owner = $this->trackAnalyticsUser(User::factory()->create([
            'role' => 'restaurant',
            'email' => 'lifecycle-owner-'.Str::uuid().'@example.test',
        ]));

        $this->client = $this->trackAnalyticsUser(User::factory()->create([
            'role' => 'client',
            'email' => 'lifecycle-client-'.Str::uuid().'@example.test',
        ]));

        $this->restaurant = $this->trackAnalyticsRestaurant(Restaurant::factory()->create([
            'owner_id' => $this->owner->id,
            'name' => 'Chez Awa',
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

    public function test_restaurant_lists_its_orders_with_client_items_and_totals(): void
    {
        $pending = $this->makeOrder();
        $this->addItem($pending, 'Pâte rouge', 2, 2500);

        $confirmed = $this->makeOrder([
            'status' => 'confirmed',
            'customer_name' => 'Koffi Mensah',
            'delivery_phone' => '+2290197000000',
            'fulfillment_type' => 'restaurant_delivery',
            'delivery_address' => '12 rue des Palmiers, Cotonou',
            'delivery_fee' => 500,
            'total' => 5500,
        ]);

        Sanctum::actingAs($this->owner);

        $response = $this->getJson('/api/v1/restaurant/orders')
            ->assertOk()
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('data.0.reference', $confirmed->reference)
            ->assertJsonPath('data.1.reference', $pending->reference)
            ->assertJsonPath('data.1.customer_name', 'Awa Sossou')
            ->assertJsonPath('data.1.customer_phone', '+2290123456789')
            ->assertJsonPath('data.1.fulfillment_type', 'pickup')
            ->assertJsonPath('data.1.items.0.dish_name', 'Pâte rouge')
            ->assertJsonPath('data.1.items.0.quantity', 2)
            ->assertJsonPath('data.1.total', 5000)
            ->assertJsonPath('data.0.customer_name', 'Koffi Mensah');

        $this->assertStringNotContainsString(
            'idempotency',
            (string) $response->getContent(),
        );
    }

    public function test_list_filters_by_status_and_period(): void
    {
        $pending = $this->makeOrder();
        $old = $this->makeOrder(['status' => 'delivered']);
        $old->forceFill(['created_at' => now()->subDays(3)])->saveQuietly();

        Sanctum::actingAs($this->owner);

        $this->getJson('/api/v1/restaurant/orders?status=pending')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.reference', $pending->reference);

        $this->getJson('/api/v1/restaurant/orders?from='.now()->subDay()->toDateString())
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.reference', $pending->reference);

        $this->getJson('/api/v1/restaurant/orders?to='.now()->toDateString())
            ->assertOk()
            ->assertJsonPath('meta.total', 2);

        $this->getJson('/api/v1/restaurant/orders?status=review')
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'VALIDATION_FAILED');
    }

    public function test_restaurant_reads_one_order_of_its_restaurant(): void
    {
        $order = $this->makeOrder();
        $this->addItem($order, 'Poulet braisé', 1, 4000);

        Sanctum::actingAs($this->owner);

        $this->getJson('/api/v1/restaurant/orders/'.$order->id)
            ->assertOk()
            ->assertJsonPath('order.id', $order->id)
            ->assertJsonPath('order.reference', $order->reference)
            ->assertJsonPath('order.items.0.dish_name', 'Poulet braisé')
            ->assertJsonPath('order.customer_phone', '+2290123456789');
    }

    public function test_accepts_a_pending_order_and_traces_the_transition(): void
    {
        $order = $this->makeOrder([
            'client_id' => $this->client->id,
        ]);

        Mail::fake();
        Sanctum::actingAs($this->owner);

        $this->postJson('/api/v1/restaurant/orders/'.$order->id.'/accept')
            ->assertOk()
            ->assertJsonPath('order.status', 'confirmed');

        $order->refresh();

        $this->assertSame('confirmed', $order->status);
        $this->assertNotNull($order->confirmed_at);

        $event = $this->statusEvent($order, 'accepted');
        $this->assertSame('pending', $event->from_status);
        $this->assertSame('confirmed', $event->to_status);
        $this->assertSame('restaurant', $event->actor_type);

        $audit = $this->auditEvent($order, 'order_status_changed');
        $this->assertSame('user', $audit->actor_type);
        $this->assertSame($this->owner->id, $audit->actor_id);
        $this->assertSame(['status' => 'pending'], $audit->before);
        $this->assertEquals([
            'status' => 'confirmed',
            'action' => 'accepted',
            'actor' => 'restaurant',
        ], $audit->after);

        $analytics = DB::table('analytics_events')
            ->where('subject_type', 'order')
            ->where('subject_id', $order->id)
            ->where('type', 'order_status_changed')
            ->latest('id')
            ->first();

        $this->assertNotNull($analytics);
        $this->assertEquals(
            ['from' => 'pending', 'to' => 'confirmed', 'action' => 'accepted'],
            json_decode((string) $analytics->metadata, true),
        );

        Mail::assertQueued(OrderStatusUpdate::class, static function (OrderStatusUpdate $mail) use ($order): bool {
            return $mail->order->id === $order->id && $mail->status === 'confirmed';
        });
    }

    public function test_acceptance_is_refused_when_the_order_is_not_pending(): void
    {
        $order = $this->makeOrder(['status' => 'confirmed']);

        Sanctum::actingAs($this->owner);

        $this->postJson('/api/v1/restaurant/orders/'.$order->id.'/accept')
            ->assertStatus(409)
            ->assertJsonPath('error.code', 'ORDER_INVALID_TRANSITION');
    }

    public function test_refuses_a_pending_order_with_a_reason(): void
    {
        $order = $this->makeOrder(['client_id' => $this->client->id]);

        Mail::fake();
        Sanctum::actingAs($this->owner);

        $this->postJson('/api/v1/restaurant/orders/'.$order->id.'/reject', [
            'reason' => 'Rupture de stock sur le plat principal.',
        ])
            ->assertOk()
            ->assertJsonPath('order.status', 'cancelled')
            ->assertJsonPath('order.cancellation_reason', 'Rupture de stock sur le plat principal.');

        $order->refresh();

        $this->assertSame('cancelled', $order->status);
        $this->assertNotNull($order->cancelled_at);
        $this->assertSame('Rupture de stock sur le plat principal.', $order->cancellation_reason);

        $event = $this->statusEvent($order, 'rejected');
        $this->assertSame('restaurant', $event->actor_type);
        $this->assertSame('Rupture de stock sur le plat principal.', $event->reason);

        $audit = $this->auditEvent($order, 'order_status_changed');
        $this->assertSame('rejected', $audit->after['action']);
        $this->assertSame('restaurant', $audit->after['actor']);
        $this->assertTrue($audit->after['reason_present']);
        $this->assertArrayNotHasKey('reason', $audit->after);
        $this->assertStringNotContainsString('Rupture de stock', (string) json_encode($audit->after));

        Mail::assertQueued(OrderStatusUpdate::class, static function (OrderStatusUpdate $mail) use ($order): bool {
            return $mail->order->id === $order->id && $mail->status === 'cancelled';
        });
    }

    public function test_rejection_requires_a_reason(): void
    {
        $order = $this->makeOrder();

        Sanctum::actingAs($this->owner);

        $this->postJson('/api/v1/restaurant/orders/'.$order->id.'/reject', [])
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'VALIDATION_FAILED')
            ->assertJsonStructure(['error' => ['details' => ['reason']]]);

        $this->assertSame('pending', $order->fresh()->status);
    }

    public function test_moves_an_accepted_order_through_preparation_ready_and_completed(): void
    {
        $order = $this->makeOrder(['status' => 'confirmed']);

        Sanctum::actingAs($this->owner);

        $this->postJson('/api/v1/restaurant/orders/'.$order->id.'/transition', [
            'status' => 'preparing',
        ])->assertOk()->assertJsonPath('order.status', 'preparing');

        $this->postJson('/api/v1/restaurant/orders/'.$order->id.'/transition', [
            'status' => 'ready',
        ])->assertOk()->assertJsonPath('order.status', 'ready');

        $this->postJson('/api/v1/restaurant/orders/'.$order->id.'/transition', [
            'status' => 'delivered',
        ])->assertOk()->assertJsonPath('order.status', 'delivered');

        $order->refresh();

        $this->assertSame('delivered', $order->status);
        $this->assertNotNull($order->prepared_at);
        $this->assertNotNull($order->delivered_at);
        $this->assertSame(
            ['preparing', 'ready', 'delivered'],
            DB::table('order_status_events')
                ->where('order_id', $order->id)
                ->orderBy('id')
                ->pluck('to_status')
                ->all(),
        );
    }

    public function test_refuses_an_invalid_transition(): void
    {
        $order = $this->makeOrder(['status' => 'preparing']);

        Sanctum::actingAs($this->owner);

        $this->postJson('/api/v1/restaurant/orders/'.$order->id.'/transition', [
            'status' => 'delivered',
        ])
            ->assertStatus(409)
            ->assertJsonPath('error.code', 'ORDER_INVALID_TRANSITION');

        $this->postJson('/api/v1/restaurant/orders/'.$order->id.'/transition', [
            'status' => 'confirmed',
        ])
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'VALIDATION_FAILED');

        $this->assertSame('preparing', $order->fresh()->status);
    }

    public function test_restaurant_can_cancel_after_acceptance_with_a_reason(): void
    {
        $order = $this->makeOrder(['status' => 'confirmed']);

        Sanctum::actingAs($this->owner);

        $this->postJson('/api/v1/restaurant/orders/'.$order->id.'/cancel', [
            'reason' => 'Le restaurant ferme exceptionnellement.',
        ])
            ->assertOk()
            ->assertJsonPath('order.status', 'cancelled');

        $order->refresh();

        $this->assertSame('cancelled', $order->status);
        $this->assertSame('Le restaurant ferme exceptionnellement.', $order->cancellation_reason);
        $this->statusEvent($order, 'cancelled');
    }

    public function test_restaurant_cannot_cancel_a_completed_order(): void
    {
        $order = $this->makeOrder(['status' => 'delivered']);

        Sanctum::actingAs($this->owner);

        $this->postJson('/api/v1/restaurant/orders/'.$order->id.'/cancel', [
            'reason' => 'Trop tard.',
        ])
            ->assertStatus(409)
            ->assertJsonPath('error.code', 'ORDER_INVALID_TRANSITION');
    }

    public function test_restaurant_cannot_read_or_act_on_another_restaurants_order(): void
    {
        $otherOwner = $this->trackAnalyticsUser(User::factory()->create([
            'role' => 'restaurant',
            'email' => 'other-owner-'.Str::uuid().'@example.test',
        ]));
        $otherRestaurant = $this->trackAnalyticsRestaurant(Restaurant::factory()->create([
            'owner_id' => $otherOwner->id,
            'onboarding_status' => 'approved',
            'is_active' => true,
            'is_verified' => true,
        ]));

        $order = $this->makeOrder();
        $foreign = $this->makeOrder(['restaurant_id' => $otherRestaurant->id]);

        Sanctum::actingAs($otherOwner);

        $this->getJson('/api/v1/restaurant/orders/'.$order->id)
            ->assertNotFound()
            ->assertJsonPath('error.code', 'ORDER_NOT_FOUND');

        $this->postJson('/api/v1/restaurant/orders/'.$order->id.'/accept')
            ->assertNotFound()
            ->assertJsonPath('error.code', 'ORDER_NOT_FOUND');

        $this->postJson('/api/v1/restaurant/orders/'.$order->id.'/reject', [
            'reason' => 'Hors périmètre.',
        ])
            ->assertNotFound()
            ->assertJsonPath('error.code', 'ORDER_NOT_FOUND');

        $this->postJson('/api/v1/restaurant/orders/'.$order->id.'/transition', [
            'status' => 'preparing',
        ])
            ->assertNotFound()
            ->assertJsonPath('error.code', 'ORDER_NOT_FOUND');

        $this->postJson('/api/v1/restaurant/orders/'.$order->id.'/cancel', [
            'reason' => 'Hors périmètre.',
        ])
            ->assertNotFound()
            ->assertJsonPath('error.code', 'ORDER_NOT_FOUND');

        $this->getJson('/api/v1/restaurant/orders')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $foreign->id);

        $this->assertSame('pending', $order->fresh()->status);
    }

    public function test_soft_deleted_restaurant_owner_cannot_read_or_act_on_its_orders(): void
    {
        $order = $this->makeOrder();
        $this->restaurant->delete();

        // La relation commande vers restaurant inclut les fiches supprimées
        // (historique admin et suivi public). La Policy doit rester fermée au
        // propriétaire d'une fiche supprimée, même si une future route part de
        // l'identifiant de commande sans résoudre d'abord la fiche du compte.
        $this->assertTrue(Gate::forUser($this->owner)->denies('view', $order->fresh()));
        $this->assertTrue(Gate::forUser($this->owner)->denies('updateStatus', $order->fresh()));

        Sanctum::actingAs($this->owner);

        $this->getJson('/api/v1/restaurant/orders/'.$order->id)
            ->assertNotFound();

        $this->postJson('/api/v1/restaurant/orders/'.$order->id.'/accept')
            ->assertNotFound();

        $this->assertSame('pending', $order->fresh()->status);
    }

    public function test_restaurant_order_routes_refuse_anonymous_client_and_admin_users(): void
    {
        $order = $this->makeOrder();

        $this->getJson('/api/v1/restaurant/orders')->assertUnauthorized();

        $admin = $this->trackAnalyticsUser(User::factory()->create([
            'role' => 'admin',
            'email_verified_at' => now(),
        ]));

        foreach ([$this->client, $admin] as $user) {
            Sanctum::actingAs($user);

            $this->getJson('/api/v1/restaurant/orders')->assertForbidden();
            $this->postJson('/api/v1/restaurant/orders/'.$order->id.'/accept')->assertForbidden();
        }

        $this->assertSame('pending', $order->fresh()->status);
    }

    public function test_restaurant_actions_are_rate_limited(): void
    {
        $order = $this->makeOrder(['status' => 'delivered']);

        Sanctum::actingAs($this->owner);

        for ($attempt = 0; $attempt < 30; $attempt++) {
            $this->postJson('/api/v1/restaurant/orders/'.$order->id.'/transition', [
                'status' => 'preparing',
            ])->assertStatus(409);
        }

        $this->postJson('/api/v1/restaurant/orders/'.$order->id.'/transition', [
            'status' => 'preparing',
        ])
            ->assertStatus(429)
            ->assertJsonPath('error.code', 'RATE_LIMITED');
    }

    public function test_restaurant_list_is_rate_limited(): void
    {
        Sanctum::actingAs($this->owner);

        for ($attempt = 0; $attempt < 60; $attempt++) {
            $this->getJson('/api/v1/restaurant/orders')->assertOk();
        }

        $this->getJson('/api/v1/restaurant/orders')
            ->assertStatus(429)
            ->assertJsonPath('error.code', 'RATE_LIMITED');
    }

    public function test_restaurant_order_routes_are_stateful_and_csrf_protected(): void
    {
        $names = [
            'api.v1.restaurant.orders.index',
            'api.v1.restaurant.orders.show',
            'api.v1.restaurant.orders.accept',
            'api.v1.restaurant.orders.reject',
            'api.v1.restaurant.orders.transition',
            'api.v1.restaurant.orders.cancel',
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

    public function test_guest_cancels_before_acceptance_with_reference_and_phone(): void
    {
        $order = $this->makeOrder();

        $this->postJson('/api/v1/orders/cancel', [
            'reference' => Str::lower($order->reference),
            'phone' => '+229 01 23 45 67 89',
            'reason' => 'Je change d\'avis.',
        ])
            ->assertOk()
            ->assertJsonPath('order.status', 'cancelled')
            ->assertJsonPath('order.cancellation_reason', 'Je change d\'avis.');

        $order->refresh();

        $this->assertSame('cancelled', $order->status);
        $this->statusEvent($order, 'cancelled');

        $audit = $this->auditEvent($order, 'order_status_changed');
        $this->assertSame('system', $audit->actor_type);
        $this->assertSame('cancelled', $audit->after['action']);
        $this->assertSame('client', $audit->after['actor']);
        $this->assertTrue($audit->after['reason_present']);
    }

    public function test_guest_cannot_cancel_after_acceptance(): void
    {
        $order = $this->makeOrder(['status' => 'confirmed']);

        $this->postJson('/api/v1/orders/cancel', [
            'reference' => $order->reference,
            'phone' => '+2290123456789',
        ])
            ->assertStatus(409)
            ->assertJsonPath('error.code', 'ORDER_CANCEL_TOO_LATE');

        $this->assertSame('confirmed', $order->fresh()->status);
    }

    public function test_guest_cancel_never_reaches_a_client_account_order(): void
    {
        $order = $this->makeOrder(['client_id' => $this->client->id]);

        $this->postJson('/api/v1/orders/cancel', [
            'reference' => $order->reference,
            'phone' => '+2290123456789',
        ])
            ->assertNotFound()
            ->assertJsonPath('error.code', 'ORDER_NOT_FOUND');

        $this->assertSame('pending', $order->fresh()->status);
    }

    public function test_guest_cannot_cancel_an_already_cancelled_order(): void
    {
        $order = $this->makeOrder(['status' => 'cancelled']);

        $this->postJson('/api/v1/orders/cancel', [
            'reference' => $order->reference,
            'phone' => '+2290123456789',
        ])
            ->assertStatus(409)
            ->assertJsonPath('error.code', 'ORDER_INVALID_TRANSITION');
    }

    public function test_guest_cancellation_rejects_a_too_short_reason(): void
    {
        $order = $this->makeOrder();

        $this->postJson('/api/v1/orders/cancel', [
            'reference' => $order->reference,
            'phone' => '+2290123456789',
            'reason' => 'ok',
        ])
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'VALIDATION_FAILED')
            ->assertJsonStructure(['error' => ['details' => ['reason']]]);

        $this->assertSame('pending', $order->fresh()->status);
    }

    public function test_guest_cancellation_hides_an_unknown_reference_or_a_wrong_phone(): void
    {
        $order = $this->makeOrder();

        $this->postJson('/api/v1/orders/cancel', [
            'reference' => 'NUD-20261127-UNKNOWN000',
            'phone' => '+2290123456789',
        ])
            ->assertNotFound()
            ->assertJsonPath('error.code', 'ORDER_NOT_FOUND');

        $this->postJson('/api/v1/orders/cancel', [
            'reference' => $order->reference,
            'phone' => '+2290197000000',
        ])
            ->assertNotFound()
            ->assertJsonPath('error.code', 'ORDER_NOT_FOUND');

        $this->assertSame('pending', $order->fresh()->status);
    }

    public function test_guest_cancellation_requires_json(): void
    {
        $this->post('/api/v1/orders/cancel', [])->assertStatus(415);
    }

    public function test_guest_cancellation_is_rate_limited(): void
    {
        for ($attempt = 0; $attempt < 10; $attempt++) {
            $this->postJson('/api/v1/orders/cancel', [
                'reference' => 'NUD-20261127-UNKNOWN000',
            ])->assertStatus(422);
        }

        $this->postJson('/api/v1/orders/cancel', [
            'reference' => 'NUD-20261127-UNKNOWN000',
        ])
            ->assertStatus(429)
            ->assertJsonPath('error.code', 'RATE_LIMITED');
    }

    public function test_acceptance_is_refused_after_the_deadline_even_before_the_scheduler_runs(): void
    {
        $order = $this->makeOrder();
        $order->forceFill(['created_at' => now()->subMinutes(11)])->saveQuietly();

        Sanctum::actingAs($this->owner);

        $this->postJson('/api/v1/restaurant/orders/'.$order->id.'/accept')
            ->assertStatus(409)
            ->assertJsonPath('error.code', 'ORDER_INVALID_TRANSITION');

        $this->assertSame('pending', $order->fresh()->status);
    }

    public function test_expiration_starts_exactly_at_ten_minutes(): void
    {
        $now = now()->startOfMinute();
        $this->travelTo($now);

        try {
            $atLimit = $this->makeOrder();
            $atLimit->forceFill(['created_at' => $now->copy()->subMinutes(10)])->saveQuietly();

            $justInside = $this->makeOrder();
            $justInside->forceFill([
                'created_at' => $now->copy()->subMinutes(10)->addSecond(),
            ])->saveQuietly();

            $this->artisan('orders:expire')->assertSuccessful();

            $this->assertSame('cancelled', $atLimit->fresh()->status);
            $this->assertSame('pending', $justInside->fresh()->status);
        } finally {
            $this->travelBack();
        }
    }

    public function test_pending_orders_expire_after_ten_minutes(): void
    {
        $clientOrder = $this->makeOrder([
            'client_id' => $this->client->id,
        ]);
        $clientOrder->forceFill(['created_at' => now()->subMinutes(11)])->saveQuietly();

        $recent = $this->makeOrder();

        // Une commande déjà acceptée ne doit jamais être annulée par
        // l'expiration, même si son horodatage de création est ancien.
        $accepted = $this->makeOrder(['status' => 'confirmed']);
        $accepted->forceFill(['created_at' => now()->subMinutes(11)])->saveQuietly();

        $preparing = $this->makeOrder(['status' => 'preparing']);
        $preparing->forceFill(['created_at' => now()->subMinutes(11)])->saveQuietly();

        Mail::fake();

        $this->artisan('orders:expire')->assertSuccessful();

        $clientOrder->refresh();

        $this->assertSame('cancelled', $clientOrder->status);
        $this->assertNotNull($clientOrder->cancelled_at);
        $this->assertSame(
            'Délai d\'acceptation dépassé.',
            $clientOrder->cancellation_reason,
        );

        $event = $this->statusEvent($clientOrder, 'expired');
        $this->assertSame('system', $event->actor_type);
        $this->assertSame('pending', $event->from_status);

        $audit = $this->auditEvent($clientOrder, 'order_status_changed');
        $this->assertSame('system', $audit->actor_type);
        $this->assertSame('expired', $audit->after['action']);
        $this->assertSame('system', $audit->after['actor']);

        $this->assertSame('pending', $recent->fresh()->status);
        $this->assertSame('confirmed', $accepted->fresh()->status);
        $this->assertSame('preparing', $preparing->fresh()->status);

        Mail::assertQueued(OrderStatusUpdate::class, static function (OrderStatusUpdate $mail) use ($clientOrder): bool {
            return $mail->order->id === $clientOrder->id && $mail->status === 'cancelled';
        });
    }

    public function test_unpaid_expiration_never_cancels_a_paid_order(): void
    {
        $order = $this->makeOrder([
            'payment_method' => 'mobile_money',
            'payment_status' => 'captured',
            'paid_at' => now(),
        ]);

        try {
            app(OrderLifecycle::class)->expire(
                $order,
                OrderLifecycle::PAYMENT_EXPIRED_REASON,
                requireUnpaid: true,
            );

            $this->fail('Une commande payée ne doit pas être annulée par une expiration impayée.');
        } catch (OrderRejected $exception) {
            $this->assertSame('ORDER_INVALID_TRANSITION', $exception->errorCode);
        }

        $order->refresh();

        $this->assertSame('pending', $order->status);
        $this->assertNull($order->cancelled_at);
    }

    public function test_amount_currency_is_escaped_in_emails(): void
    {
        Mail::fake();

        // La colonne currency est un char(3) : on prouve l'échappement avec
        // les trois caractères HTML dangereux, sans sortir du schéma.
        $currency = '<&>';

        $order = $this->makeOrder([
            'client_id' => $this->client->id,
            'currency' => $currency,
        ]);

        $restaurantMail = Mail::queued(RestaurantNewOrder::class)
            ->first(static fn (RestaurantNewOrder $mail): bool => $mail->order->id === $order->id);

        $clientMail = Mail::queued(OrderStatusUpdate::class)
            ->first(static fn (OrderStatusUpdate $mail): bool => $mail->order->id === $order->id
                && $mail->forRestaurant === false);

        $this->assertNotNull($restaurantMail);
        $this->assertNotNull($clientMail);
        $restaurantMail->assertSeeInHtml($currency);
        $restaurantMail->assertDontSeeInHtml($currency, false);
        $clientMail->assertSeeInHtml($currency);
        $clientMail->assertDontSeeInHtml($currency, false);
    }

    public function test_restaurant_receives_an_email_for_a_new_order_and_the_client_for_each_step(): void
    {
        Mail::fake();

        $order = $this->makeOrder(['client_id' => $this->client->id]);

        Mail::assertQueued(RestaurantNewOrder::class, static function (RestaurantNewOrder $mail) use ($order): bool {
            return $mail->order->id === $order->id;
        });

        Sanctum::actingAs($this->owner);

        $this->postJson('/api/v1/restaurant/orders/'.$order->id.'/accept')->assertOk();

        Mail::assertQueued(OrderStatusUpdate::class, static function (OrderStatusUpdate $mail) use ($order): bool {
            return $mail->order->id === $order->id
                && $mail->status === 'confirmed';
        });
    }

    public function test_emails_escape_customer_supplied_text(): void
    {
        Mail::fake();

        $name = '<script>alert(1)</script>';
        $note = '<img src=x onerror=alert(1)>';
        $order = $this->makeOrder([
            'client_id' => $this->client->id,
            'customer_name' => $name,
            'delivery_notes' => $note,
        ]);

        $mail = Mail::queued(RestaurantNewOrder::class)->first();

        $this->assertNotNull($mail);
        $mail->assertSeeInHtml($name);
        $mail->assertSeeInHtml($note);
        $mail->assertDontSeeInHtml($name, false);
        $mail->assertDontSeeInHtml($note, false);
    }

    public function test_status_email_escapes_the_cancellation_reason(): void
    {
        Mail::fake();

        $order = $this->makeOrder(['client_id' => $this->client->id]);
        $reason = '<script>alert(1)</script><img src=x onerror=alert(2)>';

        Sanctum::actingAs($this->owner);

        $this->postJson('/api/v1/restaurant/orders/'.$order->id.'/reject', [
            'reason' => $reason,
        ])->assertOk();

        $mail = Mail::queued(OrderStatusUpdate::class)
            ->first(static fn (OrderStatusUpdate $mail): bool => $mail->order->id === $order->id
                && $mail->status === 'cancelled'
                && $mail->forRestaurant === false);

        $this->assertNotNull($mail);
        $mail->assertSeeInHtml($reason);
        $mail->assertDontSeeInHtml($reason, false);
    }

    public function test_guest_cancellation_reason_is_escaped_in_the_restaurant_email(): void
    {
        Mail::fake();

        $order = $this->makeOrder();
        $reason = '<img src=x onerror=alert(1)>';

        $this->postJson('/api/v1/orders/cancel', [
            'reference' => $order->reference,
            'phone' => '+2290123456789',
            'reason' => $reason,
        ])->assertOk();

        $mail = Mail::queued(OrderStatusUpdate::class)
            ->first(static fn (OrderStatusUpdate $mail): bool => $mail->order->id === $order->id
                && $mail->status === 'cancelled'
                && $mail->forRestaurant === true);

        $this->assertNotNull($mail);
        $mail->assertSeeInHtml($reason);
        $mail->assertDontSeeInHtml($reason, false);
    }

    public function test_cancellation_reason_rejects_control_characters(): void
    {
        $order = $this->makeOrder();

        $this->postJson('/api/v1/orders/cancel', [
            'reference' => $order->reference,
            'phone' => '+2290123456789',
            'reason' => "Je change\0d'avis.",
        ])
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'VALIDATION_FAILED')
            ->assertJsonStructure(['error' => ['details' => ['reason']]]);

        $this->assertSame('pending', $order->fresh()->status);

        Sanctum::actingAs($this->owner);

        $this->postJson('/api/v1/restaurant/orders/'.$order->id.'/reject', [
            'reason' => "Rupture\0de stock.",
        ])
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'VALIDATION_FAILED')
            ->assertJsonStructure(['error' => ['details' => ['reason']]]);

        $this->assertSame('pending', $order->fresh()->status);
    }

    public function test_order_mailables_survive_queue_serialization(): void
    {
        $order = $this->makeOrder(['client_id' => $this->client->id]);

        $statusMail = new OrderStatusUpdate($order, 'cancelled');
        $newOrderMail = new RestaurantNewOrder($order);

        $restoredStatus = unserialize(serialize($statusMail));
        $restoredNewOrder = unserialize(serialize($newOrderMail));

        $this->assertInstanceOf(OrderStatusUpdate::class, $restoredStatus);
        $this->assertInstanceOf(RestaurantNewOrder::class, $restoredNewOrder);
        $this->assertSame($order->id, $restoredStatus->order->id);
        $this->assertSame($order->id, $restoredNewOrder->order->id);
        $this->assertSame('cancelled', $restoredStatus->status);
    }

    public function test_public_tracking_returns_the_timeline_without_internal_ids(): void
    {
        $order = $this->makeOrder([
            'status' => 'confirmed',
            'confirmed_at' => now(),
        ]);

        $this->postJson('/api/v1/orders/track', [
            'reference' => $order->reference,
            'phone' => '+2290123456789',
        ])
            ->assertOk()
            ->assertJsonPath('order.status', 'confirmed')
            ->assertJsonPath('order.timeline.0.status', 'pending')
            ->assertJsonPath('order.timeline.1.status', 'confirmed')
            ->assertJsonPath('order.timeline.1.action', 'accepted')
            ->assertJsonMissingPath('order.id')
            ->assertJsonMissingPath('order.client_id');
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
            'fulfillment_type' => 'pickup',
            'customer_name' => 'Awa Sossou',
            'delivery_address' => null,
            'delivery_phone' => '+2290123456789',
            'delivery_notes' => null,
            'payment_method' => 'cash',
            'payment_status' => 'pending',
            'subtotal' => 5000,
            'delivery_fee' => 0,
            'total' => 5000,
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

    private function statusEvent(Order $order, string $action): object
    {
        $event = DB::table('order_status_events')
            ->where('order_id', $order->id)
            ->where('action', $action)
            ->latest('id')
            ->first();

        $this->assertNotNull($event, 'Événement de statut absent : '.$action);

        return $event;
    }

    private function auditEvent(Order $order, string $type): AuditEvent
    {
        $event = AuditEvent::query()
            ->where('subject_type', 'order')
            ->where('subject_id', $order->id)
            ->where('type', $type)
            ->latest('id')
            ->first();

        $this->assertNotNull($event, 'Événement d\'audit absent : '.$type);

        return $event;
    }
}
