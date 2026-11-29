<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Mail\RestaurantNewOrder;
use App\Models\AuditEvent;
use App\Models\Category;
use App\Models\Dish;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentEvent;
use App\Models\Restaurant;
use App\Models\User;
use App\Payments\FakePaymentProvider;
use App\Payments\PaymentInitiation;
use App\Payments\PaymentIntent;
use App\Payments\PaymentProvider;
use App\Payments\PaymentService;
use App\Payments\PaymentStatus;
use App\Payments\ProviderEvent;
use App\Payments\ProviderPaymentStatus;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CleansAnalyticsFixtures;
use Tests\Concerns\SeedsTestDatabase;
use Tests\TestCase;

/**
 * Paiement en ligne FedaPay sandbox (ticket #82, ADR-032, TDD).
 *
 * Le client choisit Mobile Money, le serveur crée une tentative avec le
 * montant et la devise de la commande, le retour navigateur relit le statut
 * auprès du provider et le webhook signé met à jour le paiement. Une commande
 * en ligne n'est visible du restaurant qu'après un paiement réussi.
 */
class OnlinePaymentTest extends TestCase
{
    use CleansAnalyticsFixtures;
    use SeedsTestDatabase;

    private const WEBHOOK_SECRET = 'test-payment-webhook-secret';

    private User $owner;

    private Restaurant $restaurant;

    private Dish $dish;

    /** @var list<int> */
    private array $orderIds = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->migrateAndSeedOnce();

        config([
            'payments.provider' => 'fake',
            'payments.fake.webhook_secret' => self::WEBHOOK_SECRET,
            'payments.checkout_ttl_minutes' => 30,
            'payments.webhook_tolerance_seconds' => 300,
        ]);

        $this->owner = $this->trackAnalyticsUser(User::factory()->create([
            'role' => 'restaurant',
            'email' => 'payment-owner-'.Str::uuid().'@example.test',
        ]));

        $this->restaurant = $this->trackAnalyticsRestaurant(Restaurant::factory()->create([
            'owner_id' => $this->owner->id,
            'name' => 'Chez Paiement',
            'onboarding_status' => 'approved',
            'is_active' => true,
            'is_verified' => true,
            'delivery_fee' => 500,
        ]));

        $category = Category::factory()->create([
            'restaurant_id' => $this->restaurant->id,
            'name' => 'Plats paiement',
        ]);

        $this->dish = Dish::factory()->create([
            'restaurant_id' => $this->restaurant->id,
            'category_id' => $category->id,
            'name' => 'Pâte rouge paiement',
            'price' => 2500,
            'is_available' => true,
        ]);
    }

    protected function tearDown(): void
    {
        $this->deleteAuditEvents();
        $this->cleanUpAnalyticsFixtures();

        parent::tearDown();
    }

    public function test_online_order_creation_returns_a_signed_payment_start_url_and_stays_invisible(): void
    {
        $order = $this->createOnlineOrder();

        $this->assertSame('mobile_money', $order->payment_method);
        $this->assertSame('pending', (string) $order->payment_status);
        $this->assertNull($order->paid_at);
        $this->assertSame(0, Payment::where('order_id', $order->id)->count());

        $startUrl = $this->startUrlFor($order);

        $this->assertStringContainsString('/api/v1/payments/start/'.$order->reference, $startUrl);

        Sanctum::actingAs($this->owner);

        $this->getJson('/api/v1/restaurant/orders')
            ->assertOk()
            ->assertJsonPath('meta.total', 0);

        $this->getJson('/api/v1/restaurant/orders/'.$order->id)
            ->assertNotFound()
            ->assertJsonPath('error.code', 'ORDER_NOT_FOUND');
    }

    public function test_initiation_uses_the_server_amount_and_currency_and_is_idempotent_while_pending(): void
    {
        $order = $this->createOnlineOrder([
            'items' => [['dish_id' => $this->dish->id, 'quantity' => 2]],
            'fulfillment_type' => 'restaurant_delivery',
            'delivery_address' => '12 rue des Palmiers, Cotonou',
        ]);

        $first = $this->postJson($this->startUrlFor($order))
            ->assertOk()
            ->assertJsonPath('payment.status', 'pending')
            ->assertJsonPath('payment.amount', 5500)
            ->assertJsonPath('payment.currency', 'XOF')
            ->assertJsonPath('order.reference', $order->reference);

        $paymentReference = (string) $first->json('payment.reference');

        $this->assertSame(1, Payment::where('order_id', $order->id)->count());

        $payment = Payment::where('order_id', $order->id)->firstOrFail();
        $this->assertSame($paymentReference, $payment->merchant_reference);
        $this->assertSame(5500, $payment->amount);
        $this->assertSame('XOF', $payment->currency);
        $this->assertNotNull($payment->provider_reference);
        $this->assertNotNull($payment->checkout_url);

        $second = $this->postJson($this->startUrlFor($order))
            ->assertOk()
            ->assertJsonPath('payment.reference', $paymentReference);

        $this->assertSame(1, Payment::where('order_id', $order->id)->count());
        $this->assertSame(
            $first->json('payment.checkout_url'),
            $second->json('payment.checkout_url'),
        );

        $this->assertDatabaseHas('audit_events', [
            'type' => 'payment_initiated',
            'subject_type' => 'order',
            'subject_id' => $order->id,
        ]);
    }

    public function test_approved_webhook_marks_the_order_paid_and_makes_it_visible_to_the_restaurant(): void
    {
        $order = $this->createOnlineOrder();
        $payment = $this->initiate($order);

        $response = $this->sendWebhook($this->approvedPayload($payment));

        $response->assertOk()->assertJsonPath('ok', true);

        $payment->refresh();
        $order->refresh();

        $this->assertSame('approved', $payment->status);
        $this->assertNotNull($payment->paid_at);
        $this->assertSame('captured', (string) $order->payment_status);
        $this->assertNotNull($order->paid_at);

        $this->assertSame(1, PaymentEvent::where('payment_id', $payment->id)->count());

        Sanctum::actingAs($this->owner);

        $this->getJson('/api/v1/restaurant/orders')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.reference', $order->reference)
            ->assertJsonPath('data.0.payment_status', 'captured');

        $this->assertDatabaseHas('audit_events', [
            'type' => 'payment_succeeded',
            'subject_type' => 'order',
            'subject_id' => $order->id,
        ]);
    }

    public function test_restaurant_email_waits_for_the_payment(): void
    {
        Mail::fake();

        $order = $this->createOnlineOrder();

        Mail::assertNotQueued(RestaurantNewOrder::class, static function (RestaurantNewOrder $mail) use ($order): bool {
            return $mail->order->id === $order->id;
        });

        $payment = $this->initiate($order);
        $this->sendWebhook($this->approvedPayload($payment))->assertOk();

        Mail::assertQueued(RestaurantNewOrder::class, static function (RestaurantNewOrder $mail) use ($order): bool {
            return $mail->order->id === $order->id;
        });
    }

    public function test_replayed_webhook_does_not_credit_the_order_twice(): void
    {
        $order = $this->createOnlineOrder();
        $payment = $this->initiate($order);
        $payload = $this->approvedPayload($payment);

        $this->sendWebhook($payload)->assertOk();
        $this->sendWebhook($payload)->assertOk();

        $order->refresh();
        $payment->refresh();

        $this->assertSame('approved', $payment->status);
        $this->assertSame(1, PaymentEvent::where('payment_id', $payment->id)->count());
        $this->assertSame(
            1,
            AuditEvent::where('type', 'payment_succeeded')
                ->where('subject_type', 'order')
                ->where('subject_id', $order->id)
                ->count(),
        );

        $this->assertSame(
            2,
            AuditEvent::where('type', 'payment_webhook_received')
                ->where('subject_type', 'order')
                ->where('subject_id', $order->id)
                ->count(),
        );
    }

    public function test_an_unprocessed_webhook_is_reprocessed_instead_of_being_acknowledged(): void
    {
        $order = $this->createOnlineOrder();
        $payment = $this->initiate($order);
        $payload = $this->approvedPayload($payment);

        // Simule un crash entre la réception et l'application : la ligne
        // d'idempotence existe, mais le paiement et la commande n'ont pas été
        // mis à jour.
        PaymentEvent::create([
            'payment_id' => $payment->id,
            'provider' => 'fake',
            'provider_event_id' => $payload['id'],
            'event_type' => 'transaction.approved',
            'provider_reference' => $payment->provider_reference,
            'merchant_reference' => $payment->merchant_reference,
            'status' => 'approved',
            'amount' => $payment->amount,
            'currency' => 'XOF',
            'payload' => ['id' => $payload['id']],
        ]);

        $this->sendWebhook($payload)->assertOk();

        $this->assertSame('approved', $payment->fresh()->status);
        $this->assertNotNull($order->fresh()->paid_at);
        $this->assertNotNull(
            PaymentEvent::where('payment_id', $payment->id)->firstOrFail()->processed_at,
        );
    }

    public function test_webhook_with_invalid_signature_is_rejected(): void
    {
        $order = $this->createOnlineOrder();
        $payment = $this->initiate($order);
        $payload = json_encode($this->approvedPayload($payment), JSON_THROW_ON_ERROR);

        $this->postRawWebhook($payload, 't='.time().',s=deadbeef')
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'PAYMENT_WEBHOOK_SIGNATURE_INVALID');

        $this->assertSame('pending', $payment->fresh()->status);
        $this->assertSame(0, PaymentEvent::where('payment_id', $payment->id)->count());
    }

    public function test_webhook_with_a_stale_timestamp_is_rejected(): void
    {
        $order = $this->createOnlineOrder();
        $payment = $this->initiate($order);
        $payload = json_encode($this->approvedPayload($payment), JSON_THROW_ON_ERROR);
        $signature = $this->signWebhook($payload, time() - 3600);

        $this->postRawWebhook($payload, $signature)
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'PAYMENT_WEBHOOK_SIGNATURE_INVALID');

        $this->assertSame('pending', $payment->fresh()->status);
    }

    public function test_webhook_with_an_inconsistent_amount_is_rejected_and_not_applied(): void
    {
        $order = $this->createOnlineOrder();
        $payment = $this->initiate($order);
        $payload = $this->approvedPayload(
            $payment,
            amount: intdiv((int) $payment->amount, 100) - 1,
        );

        $this->sendWebhook($payload)
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'PAYMENT_INVALID_AMOUNT');

        $this->assertSame('pending', $payment->fresh()->status);
        $this->assertNull($order->fresh()->paid_at);
        $this->assertDatabaseHas('payment_events', [
            'payment_id' => $payment->id,
            'event_type' => 'transaction.approved',
            'rejection_reason' => 'PAYMENT_INVALID_AMOUNT',
        ]);

        $this->assertDatabaseHas('audit_events', [
            'type' => 'payment_webhook_received',
            'subject_type' => 'order',
            'subject_id' => $order->id,
        ]);
    }

    public function test_approved_webhook_without_an_amount_is_rejected(): void
    {
        $order = $this->createOnlineOrder();
        $payment = $this->initiate($order);
        $payload = $this->approvedPayload($payment);
        unset($payload['object']['amount'], $payload['object']['currency']);

        $this->sendWebhook($payload)
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'PAYMENT_INVALID_AMOUNT');

        $this->assertSame('pending', $payment->fresh()->status);
        $this->assertNull($order->fresh()->paid_at);
    }

    public function test_approved_webhook_accepts_the_provider_currency_id(): void
    {
        $order = $this->createOnlineOrder();
        $payment = $this->initiate($order);
        $payload = $this->approvedPayload($payment);
        unset($payload['object']['currency']);
        $payload['object']['currency_id'] = 'XOF';

        $this->sendWebhook($payload)->assertOk();

        $this->assertSame('approved', $payment->fresh()->status);
        $this->assertNotNull($order->fresh()->paid_at);
    }

    public function test_webhook_with_an_inconsistent_currency_is_rejected_and_not_applied(): void
    {
        $order = $this->createOnlineOrder();
        $payment = $this->initiate($order);
        $payload = $this->approvedPayload($payment, currency: 'USD');

        $this->sendWebhook($payload)
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'PAYMENT_INVALID_AMOUNT');

        $this->assertSame('pending', $payment->fresh()->status);
        $this->assertNull($order->fresh()->paid_at);
    }

    public function test_payment_arriving_after_cancellation_is_flagged_for_refund_not_credited(): void
    {
        $order = $this->createOnlineOrder();
        $payment = $this->initiate($order);

        $this->postJson('/api/v1/orders/cancel', [
            'reference' => $order->reference,
            'phone' => '+2290123456789',
        ])->assertOk()->assertJsonPath('order.status', 'cancelled');

        $this->sendWebhook($this->approvedPayload($payment))->assertOk();

        $payment->refresh();
        $order->refresh();

        $this->assertSame('approved', $payment->status);
        $this->assertNotNull($payment->refund_required_at);
        $this->assertSame('cancelled', (string) $order->status);
        $this->assertSame('captured', (string) $order->payment_status);
        $this->assertNull($order->paid_at);

        $this->assertDatabaseHas('audit_events', [
            'type' => 'payment_refund_required',
            'subject_type' => 'order',
            'subject_id' => $order->id,
        ]);

        Sanctum::actingAs($this->owner);

        $this->getJson('/api/v1/restaurant/orders')
            ->assertOk()
            ->assertJsonPath('meta.total', 0);

        $this->getJson('/api/v1/restaurant/orders/'.$order->id)
            ->assertNotFound();
    }

    public function test_a_pending_attempt_without_provider_reference_is_replaced(): void
    {
        $order = $this->createOnlineOrder();
        $broken = $this->initiate($order);

        // Simule un crash entre la création locale et la réponse FedaPay.
        $broken->forceFill([
            'provider_reference' => null,
            'checkout_url' => null,
        ])->save();

        $response = $this->postJson($this->startUrlFor($order))->assertOk();
        $fresh = Payment::where('merchant_reference', $response->json('payment.reference'))->firstOrFail();

        $this->assertSame('declined', $broken->fresh()->status);
        $this->assertSame('pending', $fresh->status);
        $this->assertNotSame($broken->merchant_reference, $fresh->merchant_reference);
    }

    public function test_start_after_a_provider_decline_opens_a_clean_attempt(): void
    {
        $order = $this->createOnlineOrder();
        $declined = $this->initiate($order);

        app(FakePaymentProvider::class)->complete(
            (string) $declined->provider_reference,
            'declined',
        );

        $response = $this->postJson($this->startUrlFor($order))->assertOk();
        $fresh = Payment::where('merchant_reference', $response->json('payment.reference'))->firstOrFail();

        $this->assertSame('declined', $declined->fresh()->status);
        $this->assertSame('pending', $fresh->status);
        $this->assertNotSame($declined->merchant_reference, $fresh->merchant_reference);
    }

    public function test_retry_after_a_provider_decline_opens_a_clean_attempt(): void
    {
        $order = $this->createOnlineOrder();
        $declined = $this->initiate($order);

        app(FakePaymentProvider::class)->complete(
            (string) $declined->provider_reference,
            'declined',
        );

        $response = $this->postJson($this->retryUrlFor($declined))->assertOk();
        $fresh = Payment::where('merchant_reference', $response->json('payment.reference'))->firstOrFail();

        $this->assertSame('declined', $declined->fresh()->status);
        $this->assertSame('pending', $fresh->status);
        $this->assertNotSame($declined->merchant_reference, $fresh->merchant_reference);
    }

    public function test_declined_payment_keeps_the_order_pending_and_allows_a_new_attempt(): void
    {
        $order = $this->createOnlineOrder();
        $payment = $this->initiate($order);

        $this->sendWebhook($this->declinedPayload($payment))->assertOk();

        $payment->refresh();
        $this->assertSame('declined', $payment->status);
        $this->assertSame('failed', (string) $order->fresh()->payment_status);
        $this->assertSame('pending', (string) $order->fresh()->status);

        $this->assertDatabaseHas('audit_events', [
            'type' => 'payment_failed',
            'subject_type' => 'order',
            'subject_id' => $order->id,
        ]);

        $retry = $this->postJson($this->retryUrlFor($payment))
            ->assertOk()
            ->assertJsonPath('payment.status', 'pending');

        $this->assertNotSame(
            $payment->merchant_reference,
            (string) $retry->json('payment.reference'),
        );

        $this->assertSame(2, Payment::where('order_id', $order->id)->count());
        $this->assertSame(1, Payment::where('order_id', $order->id)->where('status', 'declined')->count());
        $this->assertSame(1, Payment::where('order_id', $order->id)->where('status', 'pending')->count());
    }

    public function test_a_late_approval_supersedes_a_newer_pending_attempt_without_double_credit(): void
    {
        $order = $this->createOnlineOrder();
        $first = $this->initiate($order);

        $this->sendWebhook($this->declinedPayload($first))->assertOk();

        $retry = $this->postJson($this->retryUrlFor($first->fresh()))
            ->assertOk();
        $second = Payment::where('merchant_reference', $retry->json('payment.reference'))
            ->firstOrFail();

        // Le webhook approuvé de la première tentative arrive après la
        // création de la seconde : la première fait foi, la seconde est
        // annulée, et la commande n'est créditée qu'une fois.
        $this->sendWebhook($this->approvedPayload($first))->assertOk();

        $this->assertSame('approved', $first->fresh()->status);
        $this->assertSame('cancelled', $second->fresh()->status);
        $this->assertSame('captured', (string) $order->fresh()->payment_status);
        $this->assertNotNull($order->fresh()->paid_at);
    }

    public function test_a_declined_payment_order_expires_after_the_payment_window(): void
    {
        $order = $this->createOnlineOrder();
        $payment = $this->initiate($order);

        $this->sendWebhook($this->declinedPayload($payment))->assertOk();

        $payment->forceFill(['expires_at' => now()->subMinute()])->save();

        $this->artisan('orders:expire')->assertSuccessful();

        $this->assertSame('declined', $payment->fresh()->status);
        $this->assertSame('cancelled', (string) $order->fresh()->status);
        $this->assertSame('Délai de paiement dépassé.', $order->fresh()->cancellation_reason);
    }

    public function test_expired_payment_cancels_the_unpaid_order(): void
    {
        $order = $this->createOnlineOrder();
        $payment = $this->initiate($order);

        $payment->forceFill(['expires_at' => now()->subMinute()])->save();

        $this->artisan('orders:expire')->assertSuccessful();

        $payment->refresh();
        $order->refresh();

        $this->assertSame('expired', $payment->status);
        $this->assertSame('cancelled', (string) $order->status);
        $this->assertSame('failed', (string) $order->payment_status);
        $this->assertSame('Délai de paiement dépassé.', $order->cancellation_reason);
    }

    public function test_paid_order_not_accepted_in_time_is_cancelled_and_flagged_for_refund(): void
    {
        $order = $this->createOnlineOrder();
        $payment = $this->initiate($order);

        $this->sendWebhook($this->approvedPayload($payment))->assertOk();

        $order->forceFill(['paid_at' => now()->subMinutes(11)])->save();

        $this->artisan('orders:expire')->assertSuccessful();

        $payment->refresh();
        $order->refresh();

        $this->assertSame('cancelled', (string) $order->status);
        $this->assertNotNull($payment->refund_required_at);
    }

    public function test_signed_status_url_refreshes_the_provider_status(): void
    {
        $order = $this->createOnlineOrder();
        $payment = $this->initiate($order);

        app(FakePaymentProvider::class)->complete((string) $payment->provider_reference, 'approved');

        $this->getJson($this->statusUrlFor($payment))
            ->assertOk()
            ->assertJsonPath('payment.status', 'approved')
            ->assertJsonPath('order.payment_status', 'captured');

        $this->assertNotNull($order->fresh()->paid_at);
    }

    public function test_signed_urls_reject_an_invalid_signature(): void
    {
        $order = $this->createOnlineOrder();
        $payment = $this->initiate($order);

        $this->postJson($this->startUrlFor($order).'tampered=1')
            ->assertForbidden()
            ->assertJsonPath('error.code', 'PAYMENT_LINK_INVALID');
        $this->getJson($this->statusUrlFor($payment).'tampered=1')
            ->assertForbidden()
            ->assertJsonPath('error.code', 'PAYMENT_LINK_INVALID');
        $this->postJson($this->retryUrlFor($payment).'tampered=1')
            ->assertForbidden()
            ->assertJsonPath('error.code', 'PAYMENT_LINK_INVALID');
    }

    public function test_a_cash_order_cannot_start_an_online_payment(): void
    {
        $order = $this->createCashOrder();

        $this->postJson($this->startUrlFor($order))
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'PAYMENT_METHOD_UNAVAILABLE');
    }

    public function test_a_cancelled_order_cannot_start_a_payment(): void
    {
        $order = $this->createOnlineOrder();

        $this->postJson('/api/v1/orders/cancel', [
            'reference' => $order->reference,
            'phone' => '+2290123456789',
        ])->assertOk();

        $this->postJson($this->startUrlFor($order))
            ->assertStatus(409)
            ->assertJsonPath('error.code', 'PAYMENT_ORDER_CANCELLED');
    }

    public function test_an_already_paid_order_cannot_start_another_payment(): void
    {
        $order = $this->createOnlineOrder();
        $payment = $this->initiate($order);

        $this->sendWebhook($this->approvedPayload($payment))->assertOk();

        $this->postJson($this->startUrlFor($order))
            ->assertStatus(409)
            ->assertJsonPath('error.code', 'PAYMENT_ALREADY_SUCCEEDED');
    }

    public function test_webhook_accepts_the_fedapay_entity_event_shape(): void
    {
        $order = $this->createOnlineOrder();
        $payment = $this->initiate($order);

        $payload = [
            'id' => 'evt_entity_'.Str::uuid(),
            'type' => 'transaction.approved',
            'object_id' => (int) $payment->provider_reference,
            'entity' => [
                'id' => (int) $payment->provider_reference,
                'merchant_reference' => $payment->merchant_reference,
                'amount' => intdiv((int) $payment->amount, 100),
                'currency' => ['iso' => 'XOF'],
                'status' => 'approved',
            ],
        ];

        $this->sendWebhook($payload)->assertOk();

        $this->assertSame('approved', $payment->fresh()->status);
        $this->assertNotNull($order->fresh()->paid_at);
    }

    public function test_webhook_payload_stored_has_no_personal_data_or_card_details(): void
    {
        $order = $this->createOnlineOrder();
        $payment = $this->initiate($order);

        $payload = $this->approvedPayload($payment);
        $payload['object']['customer'] = [
            'firstname' => 'ZzPiiPrenom',
            'lastname' => 'ZzPiiNom',
            'email' => 'zz-pii@example.test',
            'phone_number' => ['number' => '+22999999999', 'country' => 'bj'],
        ];
        $payload['object']['card'] = [
            'number' => '4242424242424242',
            'cvv' => '987654',
        ];
        // Forme `entity` de FedaPay : le sanitizer ne doit pas la recopier
        // brute à côté de l'objet expurgé.
        $payload['entity'] = [
            'id' => (int) $payment->provider_reference,
            'merchant_reference' => $payment->merchant_reference,
            'amount' => intdiv((int) $payment->amount, 100),
            'currency' => ['iso' => 'XOF'],
            'status' => 'approved',
            'customer' => [
                'firstname' => 'ZzEntityPrenom',
                'email' => 'zz-entity@example.test',
            ],
        ];

        $this->sendWebhook($payload)->assertOk();

        $stored = PaymentEvent::where('payment_id', $payment->id)->value('payload');
        $encoded = json_encode($stored, JSON_THROW_ON_ERROR);

        $this->assertStringNotContainsString('ZzPiiPrenom', $encoded);
        $this->assertStringNotContainsString('ZzPiiNom', $encoded);
        $this->assertStringNotContainsString('zz-pii@example.test', $encoded);
        $this->assertStringNotContainsString('ZzEntityPrenom', $encoded);
        $this->assertStringNotContainsString('zz-entity@example.test', $encoded);
        $this->assertStringNotContainsString('+22999999999', $encoded);
        $this->assertStringNotContainsString('4242424242424242', $encoded);
        $this->assertStringNotContainsString('987654', $encoded);
        $this->assertStringContainsString($payment->merchant_reference, $encoded);
    }

    public function test_payment_event_payload_is_append_only(): void
    {
        $order = $this->createOnlineOrder();
        $payment = $this->initiate($order);

        $this->sendWebhook($this->approvedPayload($payment))->assertOk();

        $event = PaymentEvent::where('payment_id', $payment->id)->firstOrFail();

        $this->expectException(QueryException::class);

        DB::table('payment_events')
            ->where('id', $event->id)
            ->update(['payload' => json_encode(['tampered' => true], JSON_THROW_ON_ERROR)]);
    }

    public function test_initiation_is_rate_limited(): void
    {
        $order = $this->createOnlineOrder();

        for ($attempt = 0; $attempt < 10; $attempt++) {
            $this->postJson($this->startUrlFor($order))->assertOk();
        }

        $this->postJson($this->startUrlFor($order))
            ->assertStatus(429)
            ->assertJsonPath('error.code', 'RATE_LIMITED');
    }

    public function test_retry_is_rate_limited(): void
    {
        $order = $this->createOnlineOrder();
        $payment = $this->initiate($order);

        for ($attempt = 0; $attempt < 10; $attempt++) {
            $this->postJson($this->retryUrlFor($payment))->assertOk();
        }

        $this->postJson($this->retryUrlFor($payment))
            ->assertStatus(429)
            ->assertJsonPath('error.code', 'RATE_LIMITED');
    }

    public function test_client_account_can_pay_an_online_order(): void
    {
        $client = $this->trackAnalyticsUser(User::factory()->create([
            'role' => 'client',
            'email' => 'payment-client-'.Str::uuid().'@example.test',
        ]));

        Sanctum::actingAs($client);

        $created = $this->postJson('/api/v1/client/orders', $this->orderPayload('mobile_money'))
            ->assertCreated();

        $order = Order::where('reference', $created->json('order.reference'))->firstOrFail();
        $this->orderIds[] = $order->id;

        $payment = $this->initiate($order);

        $this->sendWebhook($this->approvedPayload($payment))->assertOk();

        $this->getJson('/api/v1/client/orders/'.$order->reference)
            ->assertOk()
            ->assertJsonPath('order.payment_status', 'captured')
            ->assertJsonPath('order.payment.status', 'approved');
    }

    public function test_webhook_with_a_malformed_signature_header_is_rejected(): void
    {
        $order = $this->createOnlineOrder();
        $payment = $this->initiate($order);

        $this->postRawWebhook('{}', 't=123,s')
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'PAYMENT_WEBHOOK_SIGNATURE_INVALID');

        $this->assertSame('pending', $payment->fresh()->status);
    }

    public function test_webhook_with_an_invalid_payload_is_rejected(): void
    {
        $payload = '{not-json';

        $this->postRawWebhook($payload, $this->signWebhook($payload))
            ->assertStatus(400)
            ->assertJsonPath('error.code', 'PAYMENT_WEBHOOK_PAYLOAD_INVALID');
    }

    public function test_webhook_for_an_unknown_payment_is_acknowledged_without_effect(): void
    {
        $order = $this->createOnlineOrder();
        $payment = $this->initiate($order);
        $payload = $this->approvedPayload($payment);
        $payload['object']['merchant_reference'] = 'PAY-UNKNOWN-'.Str::upper(Str::random(10));
        $payload['object']['id'] = 987654321;

        $this->sendWebhook($payload)->assertOk();

        $this->assertSame('pending', $payment->fresh()->status);
        $this->assertNull($order->fresh()->paid_at);
        $this->assertDatabaseHas('payment_events', [
            'payment_id' => null,
            'rejection_reason' => 'PAYMENT_UNKNOWN_PAYMENT',
        ]);
    }

    public function test_status_url_returns_404_for_an_unknown_payment(): void
    {
        $url = URL::temporarySignedRoute(
            'api.v1.payments.status',
            now()->addHours(2),
            ['payment' => 'PAY-UNKNOWN-'.Str::upper(Str::random(10))],
        );

        $this->getJson($url)
            ->assertNotFound()
            ->assertJsonPath('error.code', 'PAYMENT_NOT_FOUND');
    }

    public function test_an_expired_signed_url_is_rejected(): void
    {
        $order = $this->createOnlineOrder();
        $url = URL::temporarySignedRoute(
            'api.v1.payments.start',
            now()->subMinute(),
            ['order' => $order->reference],
        );

        $this->postJson($url)
            ->assertForbidden()
            ->assertJsonPath('error.code', 'PAYMENT_LINK_INVALID');
    }

    public function test_status_is_rate_limited(): void
    {
        $order = $this->createOnlineOrder();
        $payment = $this->initiate($order);
        $url = $this->statusUrlFor($payment);

        for ($attempt = 0; $attempt < 60; $attempt++) {
            $this->getJson($url)->assertOk();
        }

        $this->getJson($url)
            ->assertStatus(429)
            ->assertJsonPath('error.code', 'RATE_LIMITED');
    }

    public function test_webhook_is_rate_limited(): void
    {
        Log::spy();

        for ($attempt = 0; $attempt < 120; $attempt++) {
            $this->postRawWebhook('{}', 't=123,s=deadbeef')
                ->assertUnauthorized();
        }

        $this->postRawWebhook('{}', 't=123,s=deadbeef')
            ->assertStatus(429)
            ->assertJsonPath('error.code', 'RATE_LIMITED');
    }

    public function test_an_invalid_signed_url_is_logged(): void
    {
        Log::spy();

        $order = $this->createOnlineOrder();

        $this->postJson($this->startUrlFor($order).'tampered=1')
            ->assertForbidden()
            ->assertJsonPath('error.code', 'PAYMENT_LINK_INVALID');

        Log::shouldHaveReceived('warning')
            ->withArgs(function (string $message, array $context): bool {
                return $message === 'payments.link_signature_invalid'
                    && array_key_exists('request_id', $context);
            })
            ->once();
    }

    public function test_an_invalid_webhook_signature_is_logged(): void
    {
        Log::spy();

        $this->postRawWebhook('{}', 't=123,s=deadbeef')
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'PAYMENT_WEBHOOK_SIGNATURE_INVALID');

        Log::shouldHaveReceived('warning')
            ->withArgs(function (string $message, array $context): bool {
                return $message === 'payments.webhook_signature_invalid'
                    && array_key_exists('request_id', $context);
            })
            ->once();
    }

    public function test_retry_refreshes_an_expired_attempt_before_creating_a_new_one(): void
    {
        $order = $this->createOnlineOrder();
        $first = $this->initiate($order);

        app(PaymentService::class)->expire($first);
        FakePaymentProvider::complete((string) $first->provider_reference, 'approved');

        $response = $this->postJson($this->retryUrlFor($first->fresh()))
            ->assertOk()
            ->assertJsonPath('payment.reference', $first->merchant_reference)
            ->assertJsonPath('payment.status', 'approved')
            ->assertJsonPath('order.payment_status', 'captured');

        $this->assertSame(1, Payment::where('order_id', $order->id)->count());
        $this->assertNotNull($order->fresh()->paid_at);
        $this->assertSame($response->json('payment.reference'), $first->merchant_reference);
    }

    public function test_start_refreshes_an_expired_attempt_before_creating_a_new_one(): void
    {
        $order = $this->createOnlineOrder();
        $first = $this->initiate($order);

        app(PaymentService::class)->expire($first);
        FakePaymentProvider::complete((string) $first->provider_reference, 'approved');

        $this->postJson($this->startUrlFor($order))
            ->assertOk()
            ->assertJsonPath('payment.reference', $first->merchant_reference)
            ->assertJsonPath('payment.status', 'approved');

        $this->assertSame(1, Payment::where('order_id', $order->id)->count());
        $this->assertNotNull($order->fresh()->paid_at);
    }

    public function test_two_provider_approved_attempts_flag_the_second_charge_for_refund(): void
    {
        $order = $this->createOnlineOrder();
        $first = $this->initiate($order);

        app(PaymentService::class)->expire($first);

        $retry = $this->postJson($this->retryUrlFor($first->fresh()))->assertOk();
        $second = Payment::where('merchant_reference', $retry->json('payment.reference'))
            ->firstOrFail();

        $this->assertNotSame($first->id, $second->id);

        FakePaymentProvider::complete((string) $second->provider_reference, 'approved');
        FakePaymentProvider::complete((string) $first->provider_reference, 'approved');

        // La seconde charge arrive avant le webhook tardif de la première.
        $this->sendWebhook($this->approvedPayload($second))->assertOk();
        $this->sendWebhook($this->approvedPayload($first))->assertOk();

        $this->assertSame('approved', $second->fresh()->status);
        $this->assertSame('expired', $first->fresh()->status);
        $this->assertNotNull($first->fresh()->refund_required_at);
        $this->assertSame('captured', (string) $order->fresh()->payment_status);
        $this->assertSame(2, Payment::where('order_id', $order->id)->count());
        $this->assertSame(
            1,
            Payment::where('order_id', $order->id)
                ->where('status', PaymentStatus::Approved->value)
                ->count(),
        );
        $this->assertSame(
            1,
            AuditEvent::where('type', 'payment_succeeded')
                ->where('subject_type', 'order')
                ->where('subject_id', $order->id)
                ->count(),
        );
        $this->assertDatabaseHas('audit_events', [
            'type' => 'payment_refund_required',
            'subject_type' => 'order',
            'subject_id' => $order->id,
        ]);

        $refundOutcome = AuditEvent::where('type', 'payment_webhook_received')
            ->where('subject_type', 'order')
            ->where('subject_id', $order->id)
            ->get()
            ->first(static fn (AuditEvent $event): bool => ($event->after['outcome'] ?? null) === 'refund_required');

        $this->assertNotNull($refundOutcome);
    }

    public function test_an_online_order_without_a_payment_attempt_expires_after_the_payment_window(): void
    {
        $order = $this->createOnlineOrder();

        $this->assertSame(0, Payment::where('order_id', $order->id)->count());

        $order->forceFill(['created_at' => now()->subMinutes(31)])->save();

        $this->artisan('orders:expire')->assertSuccessful();

        $this->assertSame('cancelled', (string) $order->fresh()->status);
        $this->assertSame(
            'Délai de paiement dépassé.',
            $order->fresh()->cancellation_reason,
        );
    }

    public function test_a_late_declined_webhook_does_not_audit_a_payment_failure(): void
    {
        $order = $this->createOnlineOrder();
        $payment = $this->initiate($order);

        $this->sendWebhook($this->approvedPayload($payment))->assertOk();
        $this->assertSame('approved', $payment->fresh()->status);

        $this->sendWebhook($this->declinedPayload($payment))->assertOk();

        $this->assertSame('approved', $payment->fresh()->status);
        $this->assertSame(
            0,
            AuditEvent::where('type', 'payment_failed')
                ->where('subject_type', 'order')
                ->where('subject_id', $order->id)
                ->count(),
        );

        $ignoredOutcome = AuditEvent::where('type', 'payment_webhook_received')
            ->where('subject_type', 'order')
            ->where('subject_id', $order->id)
            ->get()
            ->first(static fn (AuditEvent $event): bool => ($event->after['outcome'] ?? null) === 'ignored');

        $this->assertNotNull($ignoredOutcome);
    }

    public function test_approved_status_without_amount_is_not_applied_on_refresh(): void
    {
        $order = $this->createOnlineOrder();
        $payment = $this->initiate($order);

        $this->app->instance(PaymentProvider::class, new class implements PaymentProvider
        {
            public function name(): string
            {
                return 'fake';
            }

            public function initiate(PaymentIntent $intent): PaymentInitiation
            {
                throw new \LogicException('initiate ne doit pas être appelé.');
            }

            public function fetch(string $providerReference): ProviderPaymentStatus
            {
                return new ProviderPaymentStatus(
                    providerReference: $providerReference,
                    status: PaymentStatus::Approved,
                    amount: null,
                    currency: null,
                    merchantReference: null,
                );
            }

            public function parseWebhook(string $payload, ?string $signature): ProviderEvent
            {
                throw new \LogicException('parseWebhook ne doit pas être appelé.');
            }
        });

        $this->getJson($this->statusUrlFor($payment))
            ->assertOk()
            ->assertJsonPath('payment.status', 'pending');

        $this->assertSame('pending', $payment->fresh()->status);
        $this->assertNull($order->fresh()->paid_at);
    }

    public function test_payment_event_cannot_be_deleted(): void
    {
        $event = $this->createWebhookEvent();

        $this->expectException(QueryException::class);

        DB::table('payment_events')->where('id', $event->id)->delete();
    }

    public function test_payment_event_cannot_be_truncated(): void
    {
        $this->createWebhookEvent();

        $this->expectException(QueryException::class);

        DB::statement('TRUNCATE payment_events');
    }

    public function test_payment_event_proof_fields_cannot_be_updated(): void
    {
        $event = $this->createWebhookEvent();

        $this->expectException(QueryException::class);

        DB::table('payment_events')
            ->where('id', $event->id)
            ->update(['provider_event_id' => 'tampered-event']);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function createOnlineOrder(array $overrides = []): Order
    {
        return $this->createOrder('mobile_money', $overrides);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function createCashOrder(array $overrides = []): Order
    {
        return $this->createOrder('cash', $overrides);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function createOrder(string $paymentMethod, array $overrides = []): Order
    {
        $payload = array_replace($this->orderPayload($paymentMethod), $overrides);

        $response = $this->postJson('/api/v1/orders', $payload)->assertCreated();

        $order = Order::where('reference', $response->json('order.reference'))->firstOrFail();
        $this->orderIds[] = $order->id;

        return $order;
    }

    /**
     * @return array<string, mixed>
     */
    private function orderPayload(string $paymentMethod): array
    {
        return [
            'restaurant_id' => $this->restaurant->id,
            'fulfillment_type' => 'pickup',
            'customer_name' => 'Awa Sossou',
            'customer_phone' => '+229 01 23 45 67 89',
            'delivery_address' => null,
            'delivery_notes' => null,
            'payment_method' => $paymentMethod,
            'idempotency_key' => (string) Str::uuid(),
            'items' => [
                ['dish_id' => $this->dish->id, 'quantity' => 1],
            ],
        ];
    }

    private function initiate(Order $order): Payment
    {
        $response = $this->postJson($this->startUrlFor($order))->assertOk();

        return Payment::where('merchant_reference', $response->json('payment.reference'))->firstOrFail();
    }

    private function createWebhookEvent(): PaymentEvent
    {
        $order = $this->createOnlineOrder();
        $payment = $this->initiate($order);

        $this->sendWebhook($this->approvedPayload($payment))->assertOk();

        return PaymentEvent::where('payment_id', $payment->id)->firstOrFail();
    }

    private function startUrlFor(Order $order): string
    {
        return URL::temporarySignedRoute(
            'api.v1.payments.start',
            now()->addHours(2),
            ['order' => $order->reference],
        );
    }

    private function statusUrlFor(Payment $payment): string
    {
        return URL::temporarySignedRoute(
            'api.v1.payments.status',
            now()->addHours(2),
            ['payment' => $payment->merchant_reference],
        );
    }

    private function retryUrlFor(Payment $payment): string
    {
        return URL::temporarySignedRoute(
            'api.v1.payments.retry',
            now()->addHours(2),
            ['payment' => $payment->merchant_reference],
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function approvedPayload(Payment $payment, ?int $amount = null, string $currency = 'XOF'): array
    {
        return [
            'id' => 'evt_'.Str::uuid(),
            'name' => 'transaction.approved',
            'object_id' => (int) $payment->provider_reference,
            'object' => [
                'id' => (int) $payment->provider_reference,
                'merchant_reference' => $payment->merchant_reference,
                'amount' => $amount ?? intdiv((int) $payment->amount, 100),
                'currency' => ['iso' => $currency],
                'status' => 'approved',
                'approved_at' => now()->toIso8601String(),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function declinedPayload(Payment $payment): array
    {
        return [
            'id' => 'evt_'.Str::uuid(),
            'name' => 'transaction.declined',
            'object_id' => (int) $payment->provider_reference,
            'object' => [
                'id' => (int) $payment->provider_reference,
                'merchant_reference' => $payment->merchant_reference,
                'amount' => intdiv((int) $payment->amount, 100),
                'currency' => ['iso' => $payment->currency],
                'status' => 'declined',
                'declined_at' => now()->toIso8601String(),
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function sendWebhook(array $payload): TestResponse
    {
        $body = json_encode($payload, JSON_THROW_ON_ERROR);

        return $this->postRawWebhook($body, $this->signWebhook($body));
    }

    private function postRawWebhook(string $body, string $signature): TestResponse
    {
        return $this->call(
            'POST',
            '/api/v1/webhooks/fedapay',
            [],
            [],
            [],
            [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_ACCEPT' => 'application/json',
                'HTTP_X_FEDAPAY_SIGNATURE' => $signature,
            ],
            $body,
        );
    }

    private function signWebhook(string $body, ?int $timestamp = null): string
    {
        $timestamp ??= time();

        return 't='.$timestamp.',s='.hash_hmac(
            'sha256',
            $timestamp.'.'.$body,
            self::WEBHOOK_SECRET,
        );
    }

    private function deleteAuditEvents(): void
    {
        $orderIds = Order::withTrashed()
            ->whereIn('id', $this->orderIds)
            ->pluck('id')
            ->all();

        if ($orderIds === []) {
            return;
        }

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
}
