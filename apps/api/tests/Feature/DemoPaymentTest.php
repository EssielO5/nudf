<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Dish;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Restaurant;
use App\Models\User;
use App\Payments\DemoPaymentProvider;
use App\Payments\PaymentMethod;
use App\Payments\PaymentProvider;
use App\Payments\PaymentService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CleansAnalyticsFixtures;
use Tests\Concerns\SeedsTestDatabase;
use Tests\TestCase;

/**
 * Mode démo : paiement simulé, validé tout de suite côté serveur (TDD).
 *
 * `PAYMENT_PROVIDER=demo` rend le parcours testable de bout en bout sans
 * argent ni réseau. Le paiement suit le même chemin qu'un vrai : tentative,
 * statut approuvé, `paid_at`, audit. Aucun checkout externe n'existe.
 */
class DemoPaymentTest extends TestCase
{
    use CleansAnalyticsFixtures;
    use SeedsTestDatabase;

    private User $owner;

    private Restaurant $restaurant;

    private Dish $dish;

    /** @var list<int> */
    private array $orderIds = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->migrateAndSeedOnce();

        config(['payments.provider' => 'demo']);
        $this->app->forgetInstance(PaymentProvider::class);
        $this->app->forgetInstance(PaymentService::class);

        $this->owner = $this->trackAnalyticsUser(User::factory()->create([
            'role' => 'restaurant',
            'email' => 'demo-owner-'.Str::uuid().'@example.test',
        ]));

        $this->restaurant = $this->trackAnalyticsRestaurant(Restaurant::factory()->create([
            'owner_id' => $this->owner->id,
            'onboarding_status' => 'approved',
            'is_active' => true,
            'is_verified' => true,
        ]));

        $category = Category::factory()->create(['restaurant_id' => $this->restaurant->id]);

        $this->dish = Dish::factory()->create([
            'restaurant_id' => $this->restaurant->id,
            'category_id' => $category->id,
            'price' => 2500,
            'is_available' => true,
        ]);
    }

    protected function tearDown(): void
    {
        $orderIds = Order::withTrashed()->whereIn('id', $this->orderIds)->pluck('id')->all();

        if ($orderIds !== []) {
            DB::statement("SELECT set_config('nudutin.audit_prune', 'on', false)");

            try {
                DB::table('audit_events')
                    ->where('subject_type', 'order')
                    ->whereIn('subject_id', $orderIds)
                    ->delete();
            } finally {
                DB::statement("SELECT set_config('nudutin.audit_prune', 'off', false)");
            }
        }

        $this->cleanUpAnalyticsFixtures();

        parent::tearDown();
    }

    public function test_the_demo_provider_is_resolved_when_configured(): void
    {
        $this->assertInstanceOf(DemoPaymentProvider::class, app(PaymentProvider::class));
        $this->assertSame('demo', app(PaymentProvider::class)->name());
    }

    public function test_starting_a_payment_validates_it_immediately_without_checkout(): void
    {
        Http::preventStrayRequests();
        Http::fake();

        $order = $this->createOrder('mobile_money');

        $response = $this->postJson($this->startUrlFor($order))
            ->assertOk()
            ->assertJsonPath('payment.status', 'approved')
            ->assertJsonPath('payment.amount', (int) $order->total)
            ->assertJsonPath('payment.currency', 'XOF')
            ->assertJsonPath('payment.checkout_url', null)
            ->assertJsonPath('order.reference', $order->reference);

        $this->assertNotNull($response->json('payment.status_url'));
        $this->assertNotNull($response->json('payment.retry_url'));

        Http::assertNothingSent();

        $payment = Payment::where('order_id', $order->id)->firstOrFail();
        $this->assertSame('demo', $payment->provider);
        $this->assertSame('demo', $payment->method);
        $this->assertSame('approved', (string) $payment->status);
        $this->assertNotNull($payment->paid_at);
        $this->assertSame((int) $order->total, $payment->amount);

        $fresh = $order->fresh();
        $this->assertNotNull($fresh->paid_at);
        $this->assertTrue($fresh->isPaymentSuccessful());

        foreach (['payment_initiated', 'payment_succeeded'] as $type) {
            $this->assertDatabaseHas('audit_events', [
                'type' => $type,
                'subject_type' => 'order',
                'subject_id' => $order->id,
            ]);
        }
    }

    public function test_a_demo_paid_order_becomes_visible_to_the_restaurant(): void
    {
        $order = $this->createOrder('mobile_money');

        $this->postJson($this->startUrlFor($order))->assertOk();

        Sanctum::actingAs($this->owner);

        $this->getJson('/api/v1/restaurant/orders/'.$order->id)
            ->assertOk()
            ->assertJsonPath('order.reference', $order->reference);
    }

    public function test_starting_twice_does_not_validate_twice(): void
    {
        $order = $this->createOrder('mobile_money');

        $this->postJson($this->startUrlFor($order))->assertOk();
        $this->postJson($this->startUrlFor($order))
            ->assertStatus(409)
            ->assertJsonPath('error.code', 'PAYMENT_ALREADY_SUCCEEDED');

        $this->assertSame(1, Payment::where('order_id', $order->id)->count());
        $this->assertSame(1, DB::table('audit_events')
            ->where('type', 'payment_succeeded')
            ->where('subject_type', 'order')
            ->where('subject_id', $order->id)
            ->count());
        $this->assertSame(1, DB::table('audit_events')
            ->where('type', 'payment_initiated')
            ->where('subject_type', 'order')
            ->where('subject_id', $order->id)
            ->count());
    }

    public function test_retry_on_a_demo_paid_order_is_refused(): void
    {
        $order = $this->createOrder('mobile_money');

        $paid = $this->postJson($this->startUrlFor($order))->assertOk();

        $this->postJson($paid->json('payment.retry_url'))
            ->assertStatus(409)
            ->assertJsonPath('error.code', 'PAYMENT_ALREADY_SUCCEEDED');

        $this->assertSame(1, Payment::where('order_id', $order->id)->count());
    }

    public function test_the_status_route_reads_the_approved_payment(): void
    {
        $order = $this->createOrder('mobile_money');
        $paid = $this->postJson($this->startUrlFor($order))->assertOk();

        $this->getJson($paid->json('payment.status_url'))
            ->assertOk()
            ->assertJsonPath('payment.status', 'approved')
            ->assertJsonPath('order.payment_status', 'captured');
    }

    public function test_cash_orders_are_not_payable_online_in_demo(): void
    {
        $order = $this->createOrder('cash');

        $this->postJson($this->startUrlFor($order))
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'PAYMENT_METHOD_UNAVAILABLE');

        $this->assertSame(0, Payment::where('order_id', $order->id)->count());
    }

    public function test_an_unsigned_start_url_is_refused(): void
    {
        $order = $this->createOrder('mobile_money');

        $this->postJson('/api/v1/payments/start/'.$order->reference)->assertForbidden();

        $this->assertSame(0, Payment::where('order_id', $order->id)->count());
    }

    public function test_an_unknown_order_is_not_found(): void
    {
        $url = URL::temporarySignedRoute(
            'api.v1.payments.start',
            now()->addHour(),
            ['order' => 'CMD-INCONNUE'],
        );

        $this->postJson($url)
            ->assertNotFound()
            ->assertJsonPath('error.code', 'ORDER_NOT_FOUND');
    }

    public function test_a_cancelled_order_cannot_be_demo_paid(): void
    {
        $order = $this->createOrder('mobile_money');
        $order->forceFill(['status' => 'cancelled'])->save();

        $this->postJson($this->startUrlFor($order))
            ->assertStatus(409)
            ->assertJsonPath('error.code', 'PAYMENT_ORDER_CANCELLED');
    }

    public function test_the_demo_provider_refuses_webhooks(): void
    {
        $this->postJson('/api/v1/webhooks/fedapay', ['name' => 'transaction.approved'])
            ->assertStatus(401)
            ->assertJsonPath('error.code', 'PAYMENT_WEBHOOK_SIGNATURE_INVALID');
    }

    public function test_a_demo_paid_order_is_refunded_manually_never_automatically(): void
    {
        $this->assertFalse(PaymentMethod::Demo->supportsAutomaticRefund());
        $this->assertSame(0.0, PaymentMethod::Demo->feePercent());
    }

    public function test_public_config_exposes_the_demo_flag_only(): void
    {
        $this->getJson('/api/v1/config')
            ->assertOk()
            ->assertExactJson(['payment' => ['demo_mode' => true]]);

        config(['payments.provider' => 'fedapay']);

        $this->getJson('/api/v1/config')
            ->assertOk()
            ->assertExactJson(['payment' => ['demo_mode' => false]]);
    }

    private function createOrder(string $paymentMethod): Order
    {
        $response = $this->postJson('/api/v1/orders', [
            'restaurant_id' => $this->restaurant->id,
            'fulfillment_type' => 'pickup',
            'customer_name' => 'Awa Sossou',
            'customer_phone' => '+229 01 23 45 67 89',
            'delivery_address' => null,
            'delivery_notes' => null,
            'payment_method' => $paymentMethod,
            'idempotency_key' => (string) Str::uuid(),
            'items' => [['dish_id' => $this->dish->id, 'quantity' => 1]],
        ])->assertCreated();

        $order = Order::where('reference', $response->json('order.reference'))->firstOrFail();
        $this->orderIds[] = $order->id;

        return $order;
    }

    private function startUrlFor(Order $order): string
    {
        return URL::temporarySignedRoute(
            'api.v1.payments.start',
            now()->addHours(2),
            ['order' => $order->reference],
        );
    }
}
