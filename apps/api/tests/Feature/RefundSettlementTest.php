<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Audit\AuditEventType;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Refund;
use App\Models\Restaurant;
use App\Models\User;
use App\Payments\PaymentInitiation;
use App\Payments\PaymentIntent;
use App\Payments\PaymentMethod;
use App\Payments\PaymentProvider;
use App\Payments\PaymentRejected;
use App\Payments\ProviderEvent;
use App\Payments\ProviderPaymentStatus;
use App\Payments\ProviderRefundResult;
use App\Payments\RefundIntent;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CleansAnalyticsFixtures;
use Tests\Concerns\SeedsTestDatabase;
use Tests\TestCase;

/**
 * Remboursements et reversements restaurant (ticket #84, ADR-019).
 *
 * Le remboursement est une décision admin : MTN passe par FedaPay, les autres
 * moyens sont marqués manuels. Un reversement enregistre le brut, les frais
 * du prestataire et le net. Toutes les actions sont auditées, sans donnée
 * carte ni PII.
 */
class RefundSettlementTest extends TestCase
{
    use CleansAnalyticsFixtures;
    use SeedsTestDatabase;

    private User $admin;

    private User $owner;

    private Restaurant $restaurant;

    /** @var list<int> */
    private array $orderIds = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->migrateAndSeedOnce();

        config([
            'payments.provider' => 'fake',
            'payments.fake.webhook_secret' => 'test-refund-webhook-secret',
            'payments.fees.mtn_mobile_money' => 1.8,
            'payments.fees.moov_money' => 1.8,
            'payments.fees.celtiis_cash' => 1.8,
            'payments.fees.card' => 3.6,
            'payments.fees.other' => 1.8,
        ]);

        $this->admin = $this->trackAnalyticsUser(User::factory()->create([
            'role' => 'admin',
            'email' => 'refund-admin-'.Str::uuid().'@example.test',
            'email_verified_at' => now(),
        ]));

        $this->owner = $this->trackAnalyticsUser(User::factory()->create([
            'role' => 'restaurant',
            'email' => 'refund-owner-'.Str::uuid().'@example.test',
        ]));

        $this->restaurant = $this->trackAnalyticsRestaurant(Restaurant::factory()->create([
            'owner_id' => $this->owner->id,
            'name' => 'Chez Remboursement',
            'onboarding_status' => 'approved',
            'is_active' => true,
            'is_verified' => true,
        ]));
    }

    protected function tearDown(): void
    {
        $this->deleteAuditEvents();
        $this->cleanUpAnalyticsFixtures();

        parent::tearDown();
    }

    public function test_an_mtn_refund_is_requested_and_completed_through_the_provider(): void
    {
        $order = $this->makePaidOrder();
        $payment = $this->makePayment($order, PaymentMethod::MtnMobileMoney, 2500);

        Sanctum::actingAs($this->admin);

        $response = $this->postJson($this->refundUrl($payment), [
            'amount' => 2500,
            'reason' => 'Commande annulée avant préparation.',
            'idempotency_key' => 'refund-mtn-'.Str::uuid(),
        ]);

        $response
            ->assertCreated()
            ->assertJsonPath('refund.payment_reference', $payment->merchant_reference)
            ->assertJsonPath('refund.amount', 2500)
            ->assertJsonPath('refund.currency', 'XOF')
            ->assertJsonPath('refund.method', 'mtn_mobile_money')
            ->assertJsonPath('refund.channel', 'automatic')
            ->assertJsonPath('refund.status', 'completed')
            ->assertJsonPath('refund.reason', 'Commande annulée avant préparation.')
            ->assertJsonPath('refund.provider_reference', fn (mixed $value): bool => is_string($value) && $value !== '')
            ->assertJsonMissingPath('refund.idempotency_key');

        $refund = Refund::where('payment_id', $payment->id)->firstOrFail();

        $this->assertSame(2500, $refund->amount);
        $this->assertSame('completed', (string) $refund->status);
        $this->assertSame('automatic', (string) $refund->channel);
        $this->assertSame($this->admin->id, (int) $refund->requested_by);
        $this->assertSame($this->admin->id, (int) $refund->processed_by);
        $this->assertNotNull($refund->processed_at);

        $this->assertSame('refunded', (string) $payment->fresh()->status);
        $this->assertSame('refunded', (string) $order->fresh()->payment_status);

        $this->assertDatabaseHas('audit_events', [
            'type' => AuditEventType::RefundRequested->value,
            'subject_type' => 'refund',
            'subject_id' => $refund->id,
        ]);
        $this->assertDatabaseHas('audit_events', [
            'type' => AuditEventType::RefundApproved->value,
            'subject_type' => 'refund',
            'subject_id' => $refund->id,
        ]);
        $this->assertDatabaseHas('audit_events', [
            'type' => AuditEventType::RefundProcessed->value,
            'subject_type' => 'refund',
            'subject_id' => $refund->id,
        ]);
        $this->assertDatabaseHas('audit_events', [
            'type' => AuditEventType::PaymentRefunded->value,
            'subject_type' => 'order',
            'subject_id' => $order->id,
        ]);
    }

    public function test_moov_celtiis_and_card_refunds_are_manual_and_closed_by_an_admin(): void
    {
        Sanctum::actingAs($this->admin);

        foreach ([
            PaymentMethod::MoovMoney,
            PaymentMethod::CeltiisCash,
            PaymentMethod::Card,
        ] as $method) {
            $order = $this->makePaidOrder(['total' => 3000]);
            $payment = $this->makePayment($order, $method, 3000);

            $response = $this->postJson($this->refundUrl($payment), [
                'amount' => 3000,
                'reason' => 'Remboursement manuel demandé au support.',
                'idempotency_key' => 'refund-manual-'.Str::uuid(),
            ]);

            $response
                ->assertCreated()
                ->assertJsonPath('refund.method', $method->value)
                ->assertJsonPath('refund.channel', 'manual')
                ->assertJsonPath('refund.status', 'manual')
                ->assertJsonPath('refund.provider_reference', null);

            $refund = Refund::where('payment_id', $payment->id)->firstOrFail();

            $this->assertSame('manual', (string) $refund->status);
            $this->assertSame('approved', (string) $payment->fresh()->status);

            $this->patchJson('/api/v1/admin/refunds/'.$refund->id, [
                'status' => 'completed',
                'provider_reference' => 'BANK-REF-'.strtoupper(Str::random(8)),
            ])
                ->assertOk()
                ->assertJsonPath('refund.status', 'completed')
                ->assertJsonPath('refund.provider_reference', fn (mixed $value): bool => is_string($value) && $value !== '');

            $this->assertSame('refunded', (string) $payment->fresh()->status);
            $this->assertSame('refunded', (string) $order->fresh()->payment_status);

            // Un remboursement terminé ne peut plus changer de statut.
            $this->patchJson('/api/v1/admin/refunds/'.$refund->id, [
                'status' => 'failed',
            ])
                ->assertStatus(409)
                ->assertJsonPath('error.code', 'REFUND_INVALID_TRANSITION');

            $this->assertDatabaseHas('audit_events', [
                'type' => AuditEventType::RefundRequested->value,
                'subject_type' => 'refund',
                'subject_id' => $refund->id,
            ]);
            $this->assertDatabaseHas('audit_events', [
                'type' => AuditEventType::RefundProcessed->value,
                'subject_type' => 'refund',
                'subject_id' => $refund->id,
            ]);
        }
    }

    public function test_a_refund_cannot_exceed_the_paid_amount(): void
    {
        $order = $this->makePaidOrder();
        $payment = $this->makePayment($order, PaymentMethod::MoovMoney, 2500);

        Sanctum::actingAs($this->admin);

        $this->postJson($this->refundUrl($payment), [
            'amount' => 2600,
            'reason' => 'Montant trop élevé.',
            'idempotency_key' => 'refund-too-high-'.Str::uuid(),
        ])
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'REFUND_AMOUNT_EXCEEDS_PAYMENT')
            ->assertJsonPath('error.details.remaining', 2500);

        $this->assertSame(0, Refund::where('payment_id', $payment->id)->count());

        $this->postJson($this->refundUrl($payment), [
            'amount' => 1000,
            'reason' => 'Remboursement partiel.',
            'idempotency_key' => 'refund-partial-'.Str::uuid(),
        ])->assertCreated();

        $this->postJson($this->refundUrl($payment), [
            'amount' => 1600,
            'reason' => 'Solde demandé.',
            'idempotency_key' => 'refund-rest-'.Str::uuid(),
        ])
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'REFUND_AMOUNT_EXCEEDS_PAYMENT')
            ->assertJsonPath('error.details.remaining', 1500);
    }

    public function test_a_replayed_refund_request_does_not_refund_twice(): void
    {
        $order = $this->makePaidOrder();
        $payment = $this->makePayment($order, PaymentMethod::MoovMoney, 2500);
        $key = 'refund-replay-'.Str::uuid();

        Sanctum::actingAs($this->admin);

        $first = $this->postJson($this->refundUrl($payment), [
            'amount' => 2500,
            'reason' => 'Remboursement rejoué.',
            'idempotency_key' => $key,
        ])->assertCreated();

        $second = $this->postJson($this->refundUrl($payment), [
            'amount' => 2500,
            'reason' => 'Remboursement rejoué.',
            'idempotency_key' => $key,
        ])->assertOk();

        $this->assertSame(
            $first->json('refund.reference'),
            $second->json('refund.reference'),
        );
        $this->assertSame(1, Refund::where('payment_id', $payment->id)->count());

        $this->postJson($this->refundUrl($payment), [
            'amount' => 1000,
            'reason' => 'Autre montant.',
            'idempotency_key' => $key,
        ])
            ->assertStatus(409)
            ->assertJsonPath('error.code', 'REFUND_IDEMPOTENCY_CONFLICT');

        $this->assertSame(1, Refund::where('payment_id', $payment->id)->count());
    }

    public function test_a_refund_requires_a_successful_payment(): void
    {
        $order = $this->makePaidOrder();
        $pending = $this->makePayment($order, PaymentMethod::MtnMobileMoney, 2500, 'pending');

        Sanctum::actingAs($this->admin);

        $this->postJson($this->refundUrl($pending), [
            'amount' => 2500,
            'reason' => 'Paiement non abouti.',
            'idempotency_key' => 'refund-pending-'.Str::uuid(),
        ])
            ->assertStatus(409)
            ->assertJsonPath('error.code', 'PAYMENT_NOT_REFUNDABLE');

        $this->assertSame(0, Refund::where('payment_id', $pending->id)->count());
    }

    public function test_card_data_is_rejected_by_the_refund_endpoint(): void
    {
        $order = $this->makePaidOrder();
        $payment = $this->makePayment($order, PaymentMethod::Card, 2500);

        Sanctum::actingAs($this->admin);

        $this->postJson($this->refundUrl($payment), [
            'amount' => 2500,
            'reason' => 'Tentative avec carte.',
            'idempotency_key' => 'refund-card-'.Str::uuid(),
            'card_number' => '4242424242424242',
            'cvv' => '123',
        ])
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'VALIDATION_FAILED');

        // Un numéro de carte glissé dans le motif libre est aussi refusé :
        // aucune donnée carte ne doit atteindre `refunds.reason`.
        $this->postJson($this->refundUrl($payment), [
            'amount' => 2500,
            'reason' => 'Carte 4242 4242 4242 4242 du client.',
            'idempotency_key' => 'refund-card-reason-'.Str::uuid(),
        ])
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'VALIDATION_FAILED');

        $this->assertSame(0, Refund::where('payment_id', $payment->id)->count());
    }

    public function test_the_client_sees_the_refund_status_without_sensitive_fields(): void
    {
        $client = $this->trackAnalyticsUser(User::factory()->create([
            'role' => 'client',
            'email' => 'refund-client-'.Str::uuid().'@example.test',
        ]));

        $order = $this->makePaidOrder([
            'client_id' => $client->id,
            'status' => 'delivered',
        ]);
        $payment = $this->makePayment($order, PaymentMethod::MoovMoney, 2500);

        Sanctum::actingAs($this->admin);

        $created = $this->postJson($this->refundUrl($payment), [
            'amount' => 2500,
            'reason' => 'Commande annulée par le restaurant.',
            'idempotency_key' => 'refund-client-'.Str::uuid(),
        ])->assertCreated();

        $refund = Refund::where('payment_id', $payment->id)->firstOrFail();

        $this->patchJson('/api/v1/admin/refunds/'.$refund->id, [
            'status' => 'completed',
            'provider_reference' => 'BANK-CLIENT-REF',
        ])->assertOk();

        Sanctum::actingAs($client);

        $this->getJson('/api/v1/client/orders/'.$order->reference)
            ->assertOk()
            ->assertJsonPath('order.refunds.0.reference', $created->json('refund.reference'))
            ->assertJsonPath('order.refunds.0.amount', 2500)
            ->assertJsonPath('order.refunds.0.currency', 'XOF')
            ->assertJsonPath('order.refunds.0.status', 'completed')
            ->assertJsonMissingPath('order.refunds.0.provider_reference')
            ->assertJsonMissingPath('order.refunds.0.reason')
            ->assertJsonMissingPath('order.refunds.0.idempotency_key');

        $this->getJson('/api/v1/client/orders/'.$order->reference.'/refunds')
            ->assertOk()
            ->assertJsonPath('data.0.reference', $created->json('refund.reference'))
            ->assertJsonPath('data.0.status', 'completed')
            ->assertJsonMissingPath('data.0.provider_reference');
    }

    public function test_a_guest_tracking_response_shows_the_refund_status(): void
    {
        $order = $this->makePaidOrder();
        $payment = $this->makePayment($order, PaymentMethod::MoovMoney, 2500);

        Sanctum::actingAs($this->admin);

        $this->postJson($this->refundUrl($payment), [
            'amount' => 2500,
            'reason' => 'Commande annulée avant préparation.',
            'idempotency_key' => 'refund-guest-'.Str::uuid(),
        ])->assertCreated();

        $this->postJson('/api/v1/orders/track', [
            'reference' => $order->reference,
            'phone' => '+2290198000084',
        ])
            ->assertOk()
            ->assertJsonPath('order.refunds.0.status', 'manual')
            ->assertJsonPath('order.refunds.0.amount', 2500);
    }

    public function test_refund_actions_are_reserved_to_admins(): void
    {
        $order = $this->makePaidOrder();
        $payment = $this->makePayment($order, PaymentMethod::MoovMoney, 2500);

        $payload = [
            'amount' => 2500,
            'reason' => 'Tentative non admin.',
            'idempotency_key' => 'refund-forbidden-'.Str::uuid(),
        ];

        $this->postJson($this->refundUrl($payment), $payload)->assertUnauthorized();

        $client = $this->trackAnalyticsUser(User::factory()->create([
            'role' => 'client',
            'email' => 'refund-forbidden-'.Str::uuid().'@example.test',
        ]));

        Sanctum::actingAs($client);
        $this->postJson($this->refundUrl($payment), $payload)
            ->assertForbidden()
            ->assertJsonPath('error.code', 'AUTH_FORBIDDEN');

        Sanctum::actingAs($this->owner);
        $this->postJson($this->refundUrl($payment), $payload)
            ->assertForbidden()
            ->assertJsonPath('error.code', 'AUTH_FORBIDDEN');
    }

    public function test_refund_requests_are_rate_limited(): void
    {
        $order = $this->makePaidOrder();
        $payment = $this->makePayment($order, PaymentMethod::MoovMoney, 2500);

        Sanctum::actingAs($this->admin);

        for ($attempt = 0; $attempt < 10; $attempt++) {
            $this->postJson($this->refundUrl($payment), [
                'amount' => 0,
                'reason' => 'Requête invalide.',
                'idempotency_key' => 'refund-rate-'.$attempt,
            ])->assertStatus(422);
        }

        $this->postJson($this->refundUrl($payment), [
            'amount' => 0,
            'reason' => 'Requête invalide.',
            'idempotency_key' => 'refund-rate-final',
        ])
            ->assertStatus(429)
            ->assertJsonPath('error.code', 'RATE_LIMITED');
    }

    public function test_a_settlement_records_gross_fees_and_net(): void
    {
        $mtn = $this->makePayment($this->makePaidOrder(), PaymentMethod::MtnMobileMoney, 1_000_000);
        $card = $this->makePayment($this->makePaidOrder(), PaymentMethod::Card, 500_000);
        $moov = $this->makePayment($this->makePaidOrder(), PaymentMethod::MoovMoney, 200_000);

        Sanctum::actingAs($this->admin);

        $this->postJson('/api/v1/admin/settlements', [
            'restaurant_id' => $this->restaurant->id,
            'period_start' => now()->subDay()->toDateString(),
            'period_end' => now()->addDay()->toDateString(),
        ])
            ->assertCreated()
            ->assertJsonPath('settlement.gross_amount', 1_700_000)
            ->assertJsonPath('settlement.fee_amount', 39_600)
            ->assertJsonPath('settlement.net_amount', 1_660_400)
            ->assertJsonPath('settlement.payment_count', 3)
            ->assertJsonPath('settlement.currency', 'XOF');

        $this->assertNotNull($mtn->fresh()->settlement_id);
        $this->assertNotNull($card->fresh()->settlement_id);
        $this->assertNotNull($moov->fresh()->settlement_id);

        $settlementId = (int) $mtn->fresh()->settlement_id;

        $this->assertDatabaseHas('audit_events', [
            'type' => AuditEventType::SettlementRecorded->value,
            'subject_type' => 'settlement',
            'subject_id' => $settlementId,
        ]);

        // Les paiements déjà reversés ne peuvent pas l'être une seconde fois.
        $this->postJson('/api/v1/admin/settlements', [
            'restaurant_id' => $this->restaurant->id,
            'period_start' => now()->subDay()->toDateString(),
            'period_end' => now()->addDay()->toDateString(),
        ])
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'SETTLEMENT_EMPTY');
    }

    public function test_settlement_fees_come_from_configuration(): void
    {
        config(['payments.fees.mtn_mobile_money' => 2.5]);

        $this->makePayment($this->makePaidOrder(), PaymentMethod::MtnMobileMoney, 1_000_000);

        Sanctum::actingAs($this->admin);

        $this->postJson('/api/v1/admin/settlements', [
            'restaurant_id' => $this->restaurant->id,
            'period_start' => now()->subDay()->toDateString(),
            'period_end' => now()->addDay()->toDateString(),
        ])
            ->assertCreated()
            ->assertJsonPath('settlement.gross_amount', 1_000_000)
            ->assertJsonPath('settlement.fee_amount', 25_000)
            ->assertJsonPath('settlement.net_amount', 975_000);
    }

    public function test_settlement_actions_are_reserved_to_admins_and_rate_limited(): void
    {
        $payload = [
            'restaurant_id' => $this->restaurant->id,
            'period_start' => now()->subDay()->toDateString(),
            'period_end' => now()->addDay()->toDateString(),
        ];

        $this->postJson('/api/v1/admin/settlements', $payload)->assertUnauthorized();

        $client = $this->trackAnalyticsUser(User::factory()->create([
            'role' => 'client',
            'email' => 'settlement-forbidden-'.Str::uuid().'@example.test',
        ]));

        Sanctum::actingAs($client);
        $this->postJson('/api/v1/admin/settlements', $payload)
            ->assertForbidden()
            ->assertJsonPath('error.code', 'AUTH_FORBIDDEN');

        // Sans paiement à reverser, chaque requête répond 422 tout en
        // consommant le quota admin.
        Sanctum::actingAs($this->admin);

        for ($attempt = 0; $attempt < 10; $attempt++) {
            $this->postJson('/api/v1/admin/settlements', $payload)
                ->assertStatus(422);
        }

        $this->postJson('/api/v1/admin/settlements', $payload)
            ->assertStatus(429)
            ->assertJsonPath('error.code', 'RATE_LIMITED');
    }

    public function test_a_manual_refund_can_be_marked_failed_and_frees_the_amount(): void
    {
        $order = $this->makePaidOrder();
        $payment = $this->makePayment($order, PaymentMethod::MoovMoney, 2500);

        Sanctum::actingAs($this->admin);

        $created = $this->postJson($this->refundUrl($payment), [
            'amount' => 2500,
            'reason' => 'Remboursement manuel à refuser.',
            'idempotency_key' => 'refund-fail-'.Str::uuid(),
        ])->assertCreated();

        $refund = Refund::where('payment_id', $payment->id)->firstOrFail();

        $this->patchJson('/api/v1/admin/refunds/'.$refund->id, [
            'status' => 'failed',
        ])
            ->assertOk()
            ->assertJsonPath('refund.status', 'failed')
            ->assertJsonPath('refund.failure_reason', 'REFUND_MANUAL_FAILED');

        $this->assertSame('approved', (string) $payment->fresh()->status);
        $this->assertDatabaseHas('audit_events', [
            'type' => AuditEventType::RefundFailed->value,
            'subject_type' => 'refund',
            'subject_id' => $refund->id,
        ]);

        // L'échec libère le montant : une nouvelle demande reste possible.
        $this->postJson($this->refundUrl($payment), [
            'amount' => 2500,
            'reason' => 'Nouvelle tentative après échec.',
            'idempotency_key' => 'refund-retry-'.Str::uuid(),
        ])->assertCreated();
    }

    public function test_a_provider_failure_is_traced_and_keeps_the_payment_approved(): void
    {
        $order = $this->makePaidOrder();
        $payment = $this->makePayment($order, PaymentMethod::MtnMobileMoney, 2500);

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
                throw new \LogicException('fetch ne doit pas être appelé.');
            }

            public function refund(RefundIntent $intent): ProviderRefundResult
            {
                throw new PaymentRejected(
                    'REFUND_PROVIDER_FAILED',
                    'Le prestataire a refusé le remboursement.',
                    502,
                );
            }

            public function parseWebhook(string $payload, ?string $signature): ProviderEvent
            {
                throw new \LogicException('parseWebhook ne doit pas être appelé.');
            }
        });

        Sanctum::actingAs($this->admin);

        $this->postJson($this->refundUrl($payment), [
            'amount' => 2500,
            'reason' => 'Tentative automatique.',
            'idempotency_key' => 'refund-provider-fail-'.Str::uuid(),
        ])
            ->assertCreated()
            ->assertJsonPath('refund.status', 'manual')
            ->assertJsonPath('refund.failure_reason', 'REFUND_PROVIDER_FAILED');

        $refund = Refund::where('payment_id', $payment->id)->firstOrFail();

        $this->assertSame('approved', (string) $payment->fresh()->status);
        $this->assertSame(0, $payment->refundableAmount());
        $this->assertDatabaseHas('audit_events', [
            'type' => AuditEventType::RefundFailed->value,
            'subject_type' => 'refund',
            'subject_id' => $refund->id,
        ]);
    }

    public function test_a_refund_amount_must_be_a_whole_franc(): void
    {
        $order = $this->makePaidOrder();
        $payment = $this->makePayment($order, PaymentMethod::MoovMoney, 2500);

        Sanctum::actingAs($this->admin);

        $this->postJson($this->refundUrl($payment), [
            'amount' => 2501,
            'reason' => 'Montant avec sous-unité.',
            'idempotency_key' => 'refund-subunit-'.Str::uuid(),
        ])
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'VALIDATION_FAILED')
            ->assertJsonStructure(['error' => ['details' => ['amount']]]);

        $this->assertSame(0, Refund::where('payment_id', $payment->id)->count());
    }

    public function test_a_settlement_skips_cancelled_orders_and_open_refunds(): void
    {
        $settled = $this->makePayment(
            $this->makePaidOrder(),
            PaymentMethod::MtnMobileMoney,
            1_000_000,
        );

        // Commande annulée : l'argent doit repartir, pas au restaurant.
        $cancelled = $this->makePayment(
            $this->makePaidOrder(['status' => 'cancelled']),
            PaymentMethod::MtnMobileMoney,
            400_000,
        );

        // Remboursement encore manuel : le paiement reste approuvé mais ne
        // doit pas être reversé tant que la demande est ouverte.
        $openOrder = $this->makePaidOrder();
        $open = $this->makePayment($openOrder, PaymentMethod::MoovMoney, 300_000);

        Sanctum::actingAs($this->admin);

        $this->postJson($this->refundUrl($open), [
            'amount' => 300_000,
            'reason' => 'Remboursement en cours.',
            'idempotency_key' => 'refund-open-'.Str::uuid(),
        ])->assertCreated();

        $this->postJson('/api/v1/admin/settlements', [
            'restaurant_id' => $this->restaurant->id,
            'period_start' => now()->subDay()->toDateString(),
            'period_end' => now()->addDay()->toDateString(),
        ])
            ->assertCreated()
            ->assertJsonPath('settlement.gross_amount', 1_000_000)
            ->assertJsonPath('settlement.payment_count', 1);

        $this->assertNotNull($settled->fresh()->settlement_id);
        $this->assertNull($cancelled->fresh()->settlement_id);
        $this->assertNull($open->fresh()->settlement_id);
    }

    public function test_unknown_payment_refund_or_restaurant_returns_404(): void
    {
        Sanctum::actingAs($this->admin);

        $this->postJson('/api/v1/admin/payments/999999/refunds', [
            'amount' => 2500,
            'reason' => 'Paiement inconnu.',
            'idempotency_key' => 'refund-missing-'.Str::uuid(),
        ])
            ->assertNotFound()
            ->assertJsonPath('error.code', 'PAYMENT_NOT_FOUND');

        $this->patchJson('/api/v1/admin/refunds/999999', [
            'status' => 'completed',
        ])
            ->assertNotFound()
            ->assertJsonPath('error.code', 'REFUND_NOT_FOUND');

        $this->postJson('/api/v1/admin/settlements', [
            'restaurant_id' => 999999,
            'period_start' => now()->subDay()->toDateString(),
            'period_end' => now()->toDateString(),
        ])
            ->assertNotFound()
            ->assertJsonPath('error.code', 'RESTAURANT_NOT_FOUND');
    }

    public function test_a_settled_payment_cannot_be_refunded(): void
    {
        $payment = $this->makePayment(
            $this->makePaidOrder(),
            PaymentMethod::MtnMobileMoney,
            1_000_000,
        );

        Sanctum::actingAs($this->admin);

        $this->postJson('/api/v1/admin/settlements', [
            'restaurant_id' => $this->restaurant->id,
            'period_start' => now()->subDay()->toDateString(),
            'period_end' => now()->addDay()->toDateString(),
        ])->assertCreated();

        $this->postJson($this->refundUrl($payment), [
            'amount' => 1_000_000,
            'reason' => 'Remboursement après reversement.',
            'idempotency_key' => 'refund-settled-'.Str::uuid(),
        ])
            ->assertStatus(409)
            ->assertJsonPath('error.code', 'PAYMENT_ALREADY_SETTLED');

        $this->assertSame(0, Refund::where('payment_id', $payment->id)->count());
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function makePaidOrder(array $overrides = []): Order
    {
        $order = Order::factory()->create(array_replace([
            'restaurant_id' => $this->restaurant->id,
            'client_id' => null,
            'status' => 'delivered',
            'fulfillment_type' => 'pickup',
            'customer_name' => 'Awa Remboursement',
            'delivery_phone' => '+2290198000084',
            'delivery_address' => null,
            'delivery_notes' => null,
            'payment_method' => 'mobile_money',
            'payment_status' => 'captured',
            'subtotal' => 2500,
            'delivery_fee' => 0,
            'total' => 2500,
            'currency' => 'XOF',
            'paid_at' => now(),
        ], $overrides));

        $this->orderIds[] = $order->id;

        return $order;
    }

    private function makePayment(
        Order $order,
        PaymentMethod $method,
        int $amount,
        string $status = 'approved',
    ): Payment {
        return Payment::create([
            'order_id' => $order->id,
            'provider' => 'fake',
            'merchant_reference' => 'PAY-REF-'.Str::upper(Str::random(10)),
            'provider_reference' => 'FAKE-'.Str::upper(Str::random(12)),
            'status' => $status,
            'method' => $method->value,
            'amount' => $amount,
            'currency' => 'XOF',
            'paid_at' => $status === 'approved' ? now() : null,
        ]);
    }

    private function refundUrl(Payment $payment): string
    {
        return '/api/v1/admin/payments/'.$payment->id.'/refunds';
    }

    private function deleteAuditEvents(): void
    {
        if ($this->orderIds === []) {
            return;
        }

        DB::statement("SELECT set_config('nudutin.audit_prune', 'on', false)");

        try {
            DB::table('audit_events')
                ->whereIn('subject_type', ['order', 'refund', 'settlement'])
                ->where(function ($query): void {
                    $query->where(function ($orders): void {
                        $orders->where('subject_type', 'order')
                            ->whereIn('subject_id', $this->orderIds);
                    })->orWhereIn('subject_type', ['refund', 'settlement']);
                })
                ->delete();
        } finally {
            DB::statement("SELECT set_config('nudutin.audit_prune', 'off', false)");
        }
    }
}
