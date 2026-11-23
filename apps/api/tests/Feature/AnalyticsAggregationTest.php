<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Restaurant;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Concerns\CleansAnalyticsFixtures;
use Tests\Concerns\SeedsTestDatabase;
use Tests\TestCase;

/**
 * Agrégats quotidiens par restaurant (ticket #48, TDD : écrits AVANT le code).
 *
 * L'agrégation est idempotente et recalculable depuis les événements : une
 * commande annulée ou remboursée corrige la journée d'origine.
 */
class AnalyticsAggregationTest extends TestCase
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
                'slug' => Str::slug('aggregate-'.Str::random(10)),
            ]),
        );
    }

    protected function tearDown(): void
    {
        $this->cleanUpAnalyticsFixtures();
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_daily_aggregation_builds_views_clicks_orders_and_revenue(): void
    {
        Carbon::setTestNow('2026-11-18 12:00:00');

        $this->getJson('/api/v1/restaurants/'.$this->restaurant->slug)->assertOk();
        $this->getJson('/api/v1/restaurants/'.$this->restaurant->slug)->assertOk();
        $this->postJson('/api/v1/restaurants/'.$this->restaurant->slug.'/click', [
            'target' => 'phone',
        ])->assertOk();

        $this->paidOrder(2500);

        $this->assertSame(0, Artisan::call('analytics:aggregate'));

        $row = $this->statsOn('2026-11-18');

        $this->assertNotNull($row);
        $this->assertSame(2, (int) $row->views);
        $this->assertSame(1, (int) $row->clicks);
        $this->assertSame(1, (int) $row->orders);
        $this->assertSame(2500, (int) $row->revenue);
    }

    public function test_daily_aggregation_keeps_restaurants_separate(): void
    {
        Carbon::setTestNow('2026-11-18 12:00:00');

        $otherOwner = $this->trackAnalyticsUser(
            User::factory()->create(['role' => 'restaurant']),
        );
        $other = $this->trackAnalyticsRestaurant(
            Restaurant::factory()->create([
                'owner_id' => $otherOwner->id,
                'slug' => Str::slug('other-aggregate-'.Str::random(10)),
            ]),
        );

        $this->getJson('/api/v1/restaurants/'.$this->restaurant->slug)->assertOk();
        $this->getJson('/api/v1/restaurants/'.$this->restaurant->slug)->assertOk();
        $this->getJson('/api/v1/restaurants/'.$other->slug)->assertOk();
        $this->postJson('/api/v1/restaurants/'.$other->slug.'/click', [
            'target' => 'phone',
        ])->assertOk();

        Artisan::call('analytics:aggregate');

        $mine = $this->statsOn('2026-11-18');
        $theirs = DB::table('restaurant_daily_stats')
            ->where('restaurant_id', $other->id)
            ->where('date', '2026-11-18')
            ->first();

        $this->assertSame(2, (int) $mine->views);
        $this->assertSame(0, (int) $mine->clicks);
        $this->assertSame(1, (int) $theirs->views);
        $this->assertSame(1, (int) $theirs->clicks);
    }

    public function test_daily_aggregation_ignores_days_older_than_retention(): void
    {
        Carbon::setTestNow('2026-11-22 12:00:00');
        config(['analytics.retention_days' => 90]);

        $oldDate = now()->subDays(100)->toDateString();

        DB::table('analytics_events')->insert([
            'restaurant_id' => $this->restaurant->id,
            'type' => 'restaurant_viewed',
            'subject_type' => null,
            'subject_id' => null,
            'metadata' => null,
            'occurred_at' => now()->subDays(100),
            'created_at' => now()->subDays(100),
            'updated_at' => now()->subDays(100),
        ]);

        Artisan::call('analytics:aggregate');

        $this->assertNull($this->statsOn($oldDate));
    }

    public function test_daily_aggregation_is_idempotent(): void
    {
        Carbon::setTestNow('2026-11-18 12:00:00');

        $this->getJson('/api/v1/restaurants/'.$this->restaurant->slug)->assertOk();
        $this->paidOrder(3200);

        Artisan::call('analytics:aggregate');
        $first = $this->statsOn('2026-11-18');

        Artisan::call('analytics:aggregate');
        $second = $this->statsOn('2026-11-18');

        $this->assertNotNull($first);
        $this->assertNotNull($second);
        $this->assertSame(1, (int) $second->views);
        $this->assertSame(1, (int) $second->orders);
        $this->assertSame(3200, (int) $second->revenue);
        $this->assertSame((int) $first->views, (int) $second->views);
        $this->assertSame((int) $first->clicks, (int) $second->clicks);
        $this->assertSame((int) $first->orders, (int) $second->orders);
        $this->assertSame((int) $first->revenue, (int) $second->revenue);
        $this->assertSame(
            1,
            DB::table('restaurant_daily_stats')
                ->where('restaurant_id', $this->restaurant->id)
                ->where('date', '2026-11-18')
                ->count(),
        );
    }

    public function test_cancelled_order_without_refund_keeps_revenue(): void
    {
        Carbon::setTestNow('2026-11-18 12:00:00');
        $order = $this->paidOrder(2500);

        Artisan::call('analytics:aggregate');

        $this->assertSame(1, (int) $this->statsOn('2026-11-18')->orders);
        $this->assertSame(2500, (int) $this->statsOn('2026-11-18')->revenue);

        // Annulation seule : la commande sort du compteur, mais l'argent
        // encaisse reste dans le chiffre d'affaires tant qu'il n'est pas
        // rembourse.
        Carbon::setTestNow('2026-11-20 09:00:00');
        $order->update(['status' => 'cancelled']);

        Artisan::call('analytics:aggregate');

        $corrected = $this->statsOn('2026-11-18');

        $this->assertSame(0, (int) $corrected->orders);
        $this->assertSame(2500, (int) $corrected->revenue);
    }

    public function test_cancelled_and_refunded_order_clears_orders_and_revenue(): void
    {
        Carbon::setTestNow('2026-11-18 12:00:00');
        $order = $this->paidOrder(2500);

        Artisan::call('analytics:aggregate');

        $this->assertSame(1, (int) $this->statsOn('2026-11-18')->orders);
        $this->assertSame(2500, (int) $this->statsOn('2026-11-18')->revenue);

        Carbon::setTestNow('2026-11-20 09:00:00');
        $order->update([
            'status' => 'cancelled',
            'payment_status' => 'refunded',
        ]);

        Artisan::call('analytics:aggregate');

        $corrected = $this->statsOn('2026-11-18');

        $this->assertSame(0, (int) $corrected->orders);
        $this->assertSame(0, (int) $corrected->revenue);
    }

    public function test_refunded_payment_removes_revenue_without_double_counting(): void
    {
        Carbon::setTestNow('2026-11-18 12:00:00');
        $order = $this->paidOrder(4100);

        Artisan::call('analytics:aggregate');
        $this->assertSame(4100, (int) $this->statsOn('2026-11-18')->revenue);

        $order->update(['payment_status' => 'refunded']);

        Artisan::call('analytics:aggregate');

        $row = $this->statsOn('2026-11-18');

        $this->assertSame(1, (int) $row->orders);
        $this->assertSame(0, (int) $row->revenue);
    }

    public function test_daily_aggregation_uses_cotonou_day_boundaries(): void
    {
        // 23 h 30 UTC = 00 h 30 à Cotonou le lendemain.
        Carbon::setTestNow('2026-11-18 23:30:00');

        $this->getJson('/api/v1/restaurants/'.$this->restaurant->slug)->assertOk();

        Artisan::call('analytics:aggregate');

        $this->assertNull($this->statsOn('2026-11-18'));
        $this->assertNotNull($this->statsOn('2026-11-19'));
        $this->assertSame(1, (int) $this->statsOn('2026-11-19')->views);
    }

    public function test_aggregate_command_rejects_an_invalid_date(): void
    {
        $this->assertSame(1, Artisan::call('analytics:aggregate', ['--date' => '2026-13-40']));
    }

    private function statsOn(string $date): ?object
    {
        return DB::table('restaurant_daily_stats')
            ->where('restaurant_id', $this->restaurant->id)
            ->where('date', $date)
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
