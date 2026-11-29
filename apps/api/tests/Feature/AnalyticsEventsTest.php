<?php

namespace Tests\Feature;

use App\Analytics\AnalyticsRecorder;
use App\Models\AnalyticsEvent;
use App\Models\Order;
use App\Models\Restaurant;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CleansAnalyticsFixtures;
use Tests\Concerns\SeedsTestDatabase;
use Tests\TestCase;

/**
 * Journal d'événements d'analyse (ticket #48, TDD : écrits AVANT le code).
 *
 * Chaque événement porte le restaurant, son type, sa date et des métadonnées
 * utiles. Aucune donnée personnelle, adresse IP ou token n'est conservé.
 */
class AnalyticsEventsTest extends TestCase
{
    use CleansAnalyticsFixtures;
    use SeedsTestDatabase;

    private Restaurant $restaurant;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->migrateAndSeedOnce();

        $this->owner = $this->trackAnalyticsUser(
            User::factory()->create(['role' => 'restaurant']),
        );

        $this->restaurant = $this->trackAnalyticsRestaurant(
            Restaurant::factory()->create([
                'owner_id' => $this->owner->id,
                'slug' => Str::slug('analytics-'.Str::random(10)),
            ]),
        );
    }

    protected function tearDown(): void
    {
        $this->cleanUpAnalyticsFixtures();
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_public_view_records_an_event_for_the_restaurant(): void
    {
        Carbon::setTestNow('2026-11-20 10:30:00');

        $this->getJson('/api/v1/restaurants/'.$this->restaurant->slug)->assertOk();

        $event = $this->eventOfType('restaurant_viewed');

        $this->assertNotNull($event);
        $this->assertSame($this->restaurant->id, (int) $event->restaurant_id);
        $this->assertSame('2026-11-20', Carbon::parse($event->occurred_at)->toDateString());
        $this->assertNull($event->metadata);
    }

    public function test_analytics_events_refuse_application_update_and_delete(): void
    {
        $this->getJson('/api/v1/restaurants/'.$this->restaurant->slug)->assertOk();

        $event = AnalyticsEvent::query()
            ->where('restaurant_id', $this->restaurant->id)
            ->firstOrFail();

        try {
            $event->update(['type' => 'contact_clicked']);
            $this->fail('Une mise à jour applicative aurait dû être refusée.');
        } catch (\LogicException $exception) {
            $this->assertStringContainsString('append-only', $exception->getMessage());
        }

        try {
            $event->delete();
            $this->fail('Une suppression applicative aurait dû être refusée.');
        } catch (\LogicException $exception) {
            $this->assertStringContainsString('append-only', $exception->getMessage());
        }

        $this->assertDatabaseHas('analytics_events', [
            'id' => $event->id,
            'type' => 'restaurant_viewed',
        ]);
    }

    public function test_contact_click_records_an_event_with_its_target(): void
    {
        $this->postJson('/api/v1/restaurants/'.$this->restaurant->slug.'/click', [
            'target' => 'phone',
        ])->assertOk()->assertJson(['ok' => true]);

        $event = $this->eventOfType('contact_clicked');

        $this->assertNotNull($event);
        $this->assertSame(['target' => 'phone'], json_decode((string) $event->metadata, true));
    }

    public function test_cart_item_added_records_an_event_for_the_future_cart(): void
    {
        app(AnalyticsRecorder::class)->cartItemAdded($this->restaurant, 42, 2);

        $event = $this->eventOfType('cart_item_added');

        $this->assertNotNull($event);
        $this->assertEquals(
            ['dish_id' => 42, 'quantity' => 2],
            json_decode((string) $event->metadata, true),
        );
    }

    public function test_order_lifecycle_records_created_paid_and_status_events(): void
    {
        $order = $this->paidOrder(2500);

        $created = $this->eventOfType('order_created');
        $paid = $this->eventOfType('payment_succeeded');

        $this->assertNotNull($created);
        $this->assertSame($order->id, (int) $created->subject_id);
        $this->assertSame('order', $created->subject_type);
        $this->assertSame(2500, json_decode((string) $created->metadata, true)['total']);

        $this->assertNotNull($paid);
        $this->assertSame(2500, json_decode((string) $paid->metadata, true)['amount']);

        $order->update(['status' => 'cancelled']);

        $changed = $this->eventOfType('order_status_changed');

        $this->assertNotNull($changed);
        // `jsonb` ne garantit pas l'ordre des clés : on compare la valeur.
        $this->assertEquals(
            ['from' => 'pending', 'to' => 'cancelled'],
            json_decode((string) $changed->metadata, true),
        );

        $order->update(['payment_status' => 'refunded']);

        $refunded = $this->eventOfType('payment_refunded');

        $this->assertNotNull($refunded);
        $this->assertSame(2500, json_decode((string) $refunded->metadata, true)['amount']);
    }

    public function test_payment_status_change_is_recorded_for_a_failure(): void
    {
        $order = Order::factory()->create([
            'restaurant_id' => $this->restaurant->id,
            'status' => 'pending',
            'payment_status' => 'pending',
            'subtotal' => 4500,
            'delivery_fee' => 0,
            'total' => 4500,
            'currency' => 'XOF',
        ]);

        $order->update(['payment_status' => 'failed']);

        $event = $this->eventOfType('payment_status_changed');

        $this->assertNotNull($event);
        $this->assertSame($order->id, (int) $event->subject_id);
        $this->assertEquals(
            [
                'from' => 'pending',
                'to' => 'failed',
                'amount' => 4500,
                'currency' => 'XOF',
            ],
            json_decode((string) $event->metadata, true),
        );

        $raw = json_encode($event, JSON_THROW_ON_ERROR);
        $this->assertStringNotContainsString('+229', $raw);
        $this->assertStringNotContainsString('@', $raw);
    }

    public function test_payment_succeeded_is_recorded_once_per_order(): void
    {
        $order = $this->paidOrder(2500);

        $order->update(['payment_status' => 'captured']);

        $this->assertSame(
            1,
            DB::table('analytics_events')
                ->where('restaurant_id', $this->restaurant->id)
                ->where('type', 'payment_succeeded')
                ->where('subject_id', $order->id)
                ->count(),
        );
    }

    public function test_analytics_events_and_stats_never_expose_personal_data(): void
    {
        Carbon::setTestNow('2026-11-20 12:00:00');

        $this->getJson('/api/v1/restaurants/'.$this->restaurant->slug)->assertOk();
        $this->postJson('/api/v1/restaurants/'.$this->restaurant->slug.'/click', [
            'target' => 'address',
        ])->assertOk();
        app(AnalyticsRecorder::class)->cartItemAdded($this->restaurant, 42, 2);

        $order = $this->paidOrder(1800);
        $order->update(['status' => 'cancelled']);
        $order->update(['payment_status' => 'refunded']);

        // Aucune colonne PII ne doit apparaitre dans le journal.
        $this->assertEqualsCanonicalizing(
            [
                'id',
                'restaurant_id',
                'type',
                'subject_type',
                'subject_id',
                'metadata',
                'occurred_at',
                'created_at',
                'updated_at',
            ],
            Schema::getColumnListing('analytics_events'),
        );

        $forbiddenKeys = [
            'name',
            'email',
            'phone',
            'ip',
            'ip_address',
            'address',
            'token',
            'user_agent',
            'delivery_address',
            'delivery_phone',
            'client_id',
        ];
        $allowedMetadataKeys = [
            'target',
            'total',
            'amount',
            'currency',
            'from',
            'to',
            'dish_id',
            'quantity',
        ];

        $emailPattern = '/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/i';
        $ipPattern = '/\b(?:\d{1,3}\.){3}\d{1,3}\b/';
        $phonePattern = '/\+?\d[\d\s().\-]{7,}\d/';

        $events = DB::table('analytics_events')
            ->where('restaurant_id', $this->restaurant->id)
            ->get();

        $this->assertNotEmpty($events);

        foreach ($events as $event) {
            // Toutes les colonnes sont scannees, pas seulement les cles de
            // metadata : une future colonne ip_address serait detectee.
            foreach ((array) $event as $column => $value) {
                if ($value === null) {
                    continue;
                }

                $string = (string) $value;

                $this->assertDoesNotMatchRegularExpression(
                    $emailPattern,
                    $string,
                    'Email detecte dans '.$column,
                );
                $this->assertDoesNotMatchRegularExpression(
                    $ipPattern,
                    $string,
                    'Adresse IP detectee dans '.$column,
                );
            }

            $metadata = json_decode((string) ($event->metadata ?? 'null'), true);

            if ($metadata === null) {
                continue;
            }

            $this->assertIsArray($metadata);

            foreach (array_keys($metadata) as $key) {
                $this->assertNotContains($key, $forbiddenKeys);
                $this->assertContains($key, $allowedMetadataKeys);
            }

            array_walk_recursive($metadata, function ($value) use ($phonePattern): void {
                if (is_scalar($value)) {
                    $this->assertDoesNotMatchRegularExpression(
                        $phonePattern,
                        (string) $value,
                        'Telephone detecte dans metadata',
                    );
                }
            });
        }

        Artisan::call('analytics:aggregate');

        Sanctum::actingAs($this->owner);

        $response = $this->getJson('/api/v1/restaurant/dashboard/stats');
        $response->assertOk();

        $payload = $response->json();

        // Le contrat exact ne laisse aucune place a un champ PII additionnel.
        $this->assertSame(
            ['restaurant', 'period', 'from', 'to', 'currency', 'plan', 'totals', 'daily'],
            array_keys($payload),
        );
        $this->assertSame(
            [
                'id',
                'name',
                'slug',
                'onboarding_status',
                'is_active',
                'is_public',
                'menu_updated_at',
                'freshness_days',
            ],
            array_keys($payload['restaurant']),
        );
        $this->assertSame(
            ['code', 'name', 'price', 'currency', 'period', 'is_free', 'billing', 'status'],
            array_keys($payload['plan']),
        );
        $this->assertSame(['views', 'clicks', 'orders', 'revenue'], array_keys($payload['totals']));
        $this->assertSame(
            ['date', 'views', 'clicks', 'orders', 'revenue'],
            array_keys($payload['daily'][0]),
        );

        $this->assertNoForbiddenKeys($payload, [
            'email',
            'phone',
            'address',
            'ip',
            'ip_address',
            'token',
            'user_agent',
            'delivery_address',
            'delivery_phone',
            'client_id',
            'user_id',
            'customer_id',
            'owner',
            'owner_id',
            'payment_id',
            'card_number',
            'billing_address',
        ]);

        $this->assertDoesNotMatchRegularExpression(
            $emailPattern,
            (string) $response->getContent(),
            'Email detecte dans la reponse de statistiques',
        );
        $this->assertDoesNotMatchRegularExpression(
            $ipPattern,
            (string) $response->getContent(),
            'Adresse IP detectee dans la reponse de statistiques',
        );
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  list<string>  $forbidden
     */
    private function assertNoForbiddenKeys(array $payload, array $forbidden, string $path = ''): void
    {
        foreach ($payload as $key => $value) {
            if (is_string($key)) {
                $current = $path === '' ? $key : $path.'.'.$key;
                $this->assertNotContains($key, $forbidden, 'Cle PII exposee: '.$current);
            }

            if (is_array($value)) {
                $this->assertNoForbiddenKeys(
                    $value,
                    $forbidden,
                    $path === '' ? (string) $key : $path.'.'.$key,
                );
            }
        }
    }

    private function eventOfType(string $type): ?object
    {
        return DB::table('analytics_events')
            ->where('restaurant_id', $this->restaurant->id)
            ->where('type', $type)
            ->orderByDesc('id')
            ->first();
    }

    private function paidOrder(int $total): Order
    {
        $client = $this->trackAnalyticsUser(
            User::factory()->create(['role' => 'client']),
        );

        $order = Order::factory()->create([
            'restaurant_id' => $this->restaurant->id,
            'client_id' => $client->id,
            'status' => 'pending',
            'subtotal' => $total,
            'delivery_fee' => 0,
            'total' => $total,
            'currency' => 'XOF',
            'payment_status' => 'pending',
        ]);

        $order->update(['payment_status' => 'captured']);

        return $order;
    }
}
