<?php

namespace Tests\Feature;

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
 * Purge des événements bruts (ticket #48, revue securite).
 *
 * La retention par defaut est de 90 jours. Les agregats
 * `restaurant_daily_stats` ne sont jamais supprimes par la purge.
 */
class AnalyticsPruneTest extends TestCase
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
                'slug' => Str::slug('prune-'.Str::random(10)),
            ]),
        );
    }

    protected function tearDown(): void
    {
        $this->cleanUpAnalyticsFixtures();
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_prune_removes_old_events_and_keeps_recent_events_and_aggregates(): void
    {
        Carbon::setTestNow('2026-11-22 12:00:00');

        $this->insertEvent(now()->subDays(100));
        $this->insertEvent(now()->subDays(89));

        // Simule un agregat historique calcule avant le resserrage de la
        // retention : l'evenement ancien doit avoir sa ligne conservee.
        config(['analytics.retention_days' => 200]);
        Artisan::call('analytics:aggregate');

        $this->assertSame(2, $this->statsCount());

        config(['analytics.retention_days' => 90]);

        $this->assertSame(0, Artisan::call('analytics:prune'));

        $this->assertSame(1, $this->eventCount());
        $this->assertSame(2, $this->statsCount());
    }

    public function test_prune_uses_the_configured_retention_by_default(): void
    {
        Carbon::setTestNow('2026-11-22 12:00:00');
        config(['analytics.retention_days' => 7]);

        $this->insertEvent(now()->subDays(10));
        $this->insertEvent(now()->subDays(2));

        $this->assertSame(0, Artisan::call('analytics:prune'));

        $this->assertSame(1, $this->eventCount());
    }

    public function test_prune_accepts_a_custom_retention(): void
    {
        Carbon::setTestNow('2026-11-22 12:00:00');

        $this->insertEvent(now()->subDays(10));

        $this->assertSame(0, Artisan::call('analytics:prune', ['--days' => '5']));

        $this->assertSame(0, $this->eventCount());
    }

    public function test_prune_rejects_an_invalid_retention(): void
    {
        $this->assertSame(1, Artisan::call('analytics:prune', ['--days' => 'abc']));
    }

    public function test_prune_is_idempotent(): void
    {
        Carbon::setTestNow('2026-11-22 12:00:00');

        $this->insertEvent(now()->subDays(100));

        $this->assertSame(0, Artisan::call('analytics:prune'));
        $this->assertSame(0, Artisan::call('analytics:prune'));

        $this->assertSame(0, $this->eventCount());
    }

    private function insertEvent(Carbon $occurredAt): void
    {
        DB::table('analytics_events')->insert([
            'restaurant_id' => $this->restaurant->id,
            'type' => 'restaurant_viewed',
            'subject_type' => null,
            'subject_id' => null,
            'metadata' => null,
            'occurred_at' => $occurredAt,
            'created_at' => $occurredAt,
            'updated_at' => $occurredAt,
        ]);
    }

    private function eventCount(): int
    {
        return DB::table('analytics_events')
            ->where('restaurant_id', $this->restaurant->id)
            ->count();
    }

    private function statsCount(): int
    {
        return DB::table('restaurant_daily_stats')
            ->where('restaurant_id', $this->restaurant->id)
            ->count();
    }
}
