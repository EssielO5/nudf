<?php

namespace Tests\Feature;

use App\Analytics\AnalyticsRecorder;
use App\Models\Order;
use App\Models\Restaurant;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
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

    protected function setUp(): void
    {
        parent::setUp();

        $this->migrateAndSeedOnce();

        $owner = $this->trackAnalyticsUser(
            User::factory()->create(['role' => 'restaurant']),
        );

        $this->restaurant = $this->trackAnalyticsRestaurant(
            Restaurant::factory()->create([
                'owner_id' => $owner->id,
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

    public function test_analytics_events_never_store_personal_data(): void
    {
        Carbon::setTestNow('2026-11-20 12:00:00');

        $this->getJson('/api/v1/restaurants/'.$this->restaurant->slug)->assertOk();
        $this->postJson('/api/v1/restaurants/'.$this->restaurant->slug.'/click', [
            'target' => 'address',
        ])->assertOk();

        $order = $this->paidOrder(1800);
        $order->update(['status' => 'cancelled']);
        $order->update(['payment_status' => 'refunded']);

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

        $events = DB::table('analytics_events')
            ->where('restaurant_id', $this->restaurant->id)
            ->get();

        $this->assertNotEmpty($events);

        foreach ($events as $event) {
            $metadata = json_decode((string) ($event->metadata ?? 'null'), true);

            if ($metadata === null) {
                continue;
            }

            $this->assertIsArray($metadata);

            foreach (array_keys($metadata) as $key) {
                $this->assertNotContains($key, $forbiddenKeys);
                $this->assertContains($key, $allowedMetadataKeys);
            }
        }

        $this->assertStringNotContainsString('@', (string) DB::table('analytics_events')
            ->where('restaurant_id', $this->restaurant->id)
            ->pluck('metadata')
            ->implode(' '));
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
