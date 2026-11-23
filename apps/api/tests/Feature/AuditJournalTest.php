<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Audit\AuditActor;
use App\Audit\AuditEventType;
use App\Audit\AuditRecorder;
use App\Console\Commands\PruneAuditCommand;
use App\Jobs\WriteAuditEvent;
use App\Models\AuditEvent;
use App\Models\Dish;
use App\Models\Order;
use App\Models\Restaurant;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Tests\Concerns\SeedsTestDatabase;
use Tests\TestCase;

/**
 * Journal d'audit métier (ticket #55, ADR-021).
 *
 * Le journal est append-only, porte l'acteur et le contexte de requête, ne
 * contient aucun secret, et se purge au-delà de 12 mois.
 */
class AuditJournalTest extends TestCase
{
    use SeedsTestDatabase;

    private User $owner;

    private User $client;

    private Restaurant $restaurant;

    private Dish $dish;

    protected function setUp(): void
    {
        parent::setUp();

        $this->migrateAndSeedOnce();

        $this->owner = User::factory()->create(['role' => 'restaurant']);
        $this->client = User::factory()->create(['role' => 'client']);

        $this->restaurant = Restaurant::factory()->create([
            'owner_id' => $this->owner->id,
            'slug' => Str::slug('audit-'.Str::random(10)),
            'menu_updated_at' => now()->subDays(3),
        ]);

        $this->dish = Dish::factory()->create([
            'restaurant_id' => $this->restaurant->id,
            'category_id' => null,
            'is_available' => true,
        ]);
    }

    protected function tearDown(): void
    {
        $orderIds = DB::table('orders')
            ->where('restaurant_id', $this->restaurant->id)
            ->pluck('id')
            ->all();

        DB::table('audit_events')
            ->where(function ($query) use ($orderIds): void {
                $query->where(function ($query): void {
                    $query->where('subject_type', 'restaurant')
                        ->where('subject_id', $this->restaurant->id);
                })->orWhere(function ($query): void {
                    $query->where('subject_type', 'dish')
                        ->where('subject_id', $this->dish->id);
                })->orWhere(function ($query) use ($orderIds): void {
                    $query->where('subject_type', 'order')
                        ->whereIn('subject_id', $orderIds);
                });
            })
            ->delete();

        DB::table('analytics_events')
            ->where('restaurant_id', $this->restaurant->id)
            ->delete();

        DB::table('restaurant_daily_stats')
            ->where('restaurant_id', $this->restaurant->id)
            ->delete();

        DB::table('orders')->whereIn('id', $orderIds)->delete();

        DB::table('restaurants')->where('id', $this->restaurant->id)->delete();

        DB::table('users')
            ->whereIn('id', [$this->owner->id, $this->client->id])
            ->delete();

        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_menu_verification_creates_an_audit_event(): void
    {
        $before = $this->restaurant->menu_updated_at?->toIso8601String();

        $this->postJson($this->signedActionPath('api.v1.r.verify'))
            ->assertOk();

        $event = $this->latestEvent('menu_verified');

        $this->assertSame('magic_link', $event->actor_type);
        $this->assertSame($this->restaurant->id, $event->actor_id);
        $this->assertSame('restaurant', $event->subject_type);
        $this->assertSame($this->restaurant->id, $event->subject_id);
        $this->assertSame(['menu_updated_at' => $before], $event->before);
        $this->assertNotNull($event->after['menu_updated_at'] ?? null);
        $this->assertNotSame($before, $event->after['menu_updated_at']);
        $this->assertNotNull($event->occurred_at);
    }

    public function test_dish_availability_toggle_records_before_and_after(): void
    {
        $this->assertTrue($this->dish->is_available);

        $this->patchJson($this->signedActionPath('api.v1.r.toggle-dish', ['dish' => $this->dish->id]))
            ->assertOk()
            ->assertJsonPath('dish.is_available', false);

        $event = $this->latestEvent('dish_availability_toggled', 'dish', $this->dish->id);

        $this->assertSame('dish', $event->subject_type);
        $this->assertSame($this->dish->id, $event->subject_id);
        $this->assertSame(['is_available' => true], $event->before);
        $this->assertSame(['is_available' => false], $event->after);
    }

    public function test_event_contains_the_actor_and_the_request_context(): void
    {
        $requestId = 'audit-test-request-42';

        $response = $this->withHeaders([
            'X-Request-Id' => $requestId,
            'User-Agent' => 'Nudutin audit test',
        ])->postJson($this->signedActionPath('api.v1.r.verify'));

        $response->assertOk()->assertHeader('X-Request-Id', $requestId);

        $event = $this->latestEvent('menu_verified');

        $this->assertSame($requestId, $event->request_id);
        $this->assertSame('127.0.0.1', $event->ip_address);
        $this->assertSame('Nudutin audit test', $event->user_agent);
    }

    public function test_an_invalid_request_id_is_replaced_instead_of_stored(): void
    {
        $this->withHeaders([
            'X-Request-Id' => str_repeat('x', 65),
        ])->postJson($this->signedActionPath('api.v1.r.verify'))->assertOk();

        $event = $this->latestEvent('menu_verified');

        $this->assertNotSame(str_repeat('x', 65), $event->request_id);
        $this->assertNotNull($event->request_id);
        $this->assertLessThanOrEqual(64, strlen((string) $event->request_id));
    }

    public function test_append_only_refuses_updates_and_deletes(): void
    {
        $this->recordAdminAction();
        $event = $this->latestEvent('admin_action');

        try {
            $event->update(['type' => 'tampered']);
            $this->fail('Une mise à jour du journal d\'audit doit être refusée.');
        } catch (\LogicException) {
            // Attendu : le journal est append-only.
        }

        try {
            $event->delete();
            $this->fail('Une suppression du journal d\'audit doit être refusée.');
        } catch (\LogicException) {
            // Attendu : le journal est append-only.
        }

        try {
            $event->forceDelete();
            $this->fail('Une suppression forcée du journal d\'audit doit être refusée.');
        } catch (\LogicException) {
            // Attendu : le journal est append-only.
        }

        try {
            AuditEvent::query()->update(['type' => 'tampered']);
            $this->fail('Une mise à jour massive du journal d\'audit doit être refusée.');
        } catch (\LogicException) {
            // Attendu : le builder refuse les écritures massives.
        }

        try {
            AuditEvent::query()->upsert([['id' => $event->id, 'type' => 'tampered']], ['id']);
            $this->fail('Un upsert du journal d\'audit doit être refusé.');
        } catch (\LogicException) {
            // Attendu : le builder refuse les écritures massives.
        }

        try {
            AuditEvent::query()->increment('id');
            $this->fail('Un incrément du journal d\'audit doit être refusé.');
        } catch (\LogicException) {
            // Attendu : le builder refuse les écritures massives.
        }

        try {
            AuditEvent::query()->decrement('id');
            $this->fail('Un décrément du journal d\'audit doit être refusé.');
        } catch (\LogicException) {
            // Attendu : le builder refuse les écritures massives.
        }

        try {
            AuditEvent::query()->truncate();
            $this->fail('Une troncature du journal d\'audit doit être refusée.');
        } catch (\LogicException) {
            // Attendu : le builder refuse les écritures massives.
        }

        try {
            AuditEvent::query()->delete();
            $this->fail('Une suppression massive du journal d\'audit doit être refusée.');
        } catch (\LogicException) {
            // Attendu : le builder refuse les écritures massives.
        }

        try {
            AuditEvent::query()->forceDelete();
            $this->fail('Une suppression forcée massive du journal d\'audit doit être refusée.');
        } catch (\LogicException) {
            // Attendu : le builder refuse les écritures massives.
        }

        $this->assertDatabaseHas('audit_events', [
            'id' => $event->id,
            'type' => 'admin_action',
        ]);
    }

    public function test_sensitive_payload_fields_are_redacted(): void
    {
        app(AuditRecorder::class)->record(
            AuditEventType::AdminAction,
            $this->restaurant,
            before: [],
            after: [
                'name' => 'Nouveau nom',
                'password' => 'super-secret-password',
                'password_confirmation' => 'super-secret-password',
                'access_token' => 'tok_live_123456',
                'client_secret' => 'shh-secret',
                'card_number' => '4242424242424242',
                'cvv' => '123',
                'nested' => [
                    'authorization' => 'Bearer abcdef',
                    'safe' => 'conserve',
                ],
            ],
            actor: AuditActor::user($this->owner),
        );

        $event = $this->latestEvent('admin_action');
        $raw = json_encode($event->fresh()->after, JSON_THROW_ON_ERROR);

        foreach ([
            'super-secret-password',
            'tok_live_123456',
            'shh-secret',
            '4242424242424242',
            '"123"',
            'Bearer abcdef',
        ] as $secret) {
            $this->assertStringNotContainsString($secret, $raw);
        }

        $this->assertSame('Nouveau nom', $event->after['name']);
        $this->assertSame('[REDACTED]', $event->after['password']);
        $this->assertSame('[REDACTED]', $event->after['nested']['authorization']);
        $this->assertSame('conserve', $event->after['nested']['safe']);
        $this->assertSame('user', $event->actor_type);
        $this->assertSame($this->owner->id, $event->actor_id);
    }

    public function test_oversized_payload_is_replaced_by_a_bounded_marker(): void
    {
        config(['audit.max_payload_bytes' => 100]);

        app(AuditRecorder::class)->record(
            AuditEventType::AdminAction,
            $this->restaurant,
            after: ['blob' => str_repeat('x', 500)],
            actor: AuditActor::system(),
        );

        $event = $this->latestEvent('admin_action');

        $this->assertTrue($event->after['_truncated'] ?? false);
        $this->assertArrayNotHasKey('blob', $event->after);
        $this->assertLessThan(200, strlen(json_encode($event->after, JSON_THROW_ON_ERROR)));
    }

    public function test_audit_events_are_written_through_the_queue_after_commit(): void
    {
        Queue::fake();

        $this->postJson($this->signedActionPath('api.v1.r.verify'))
            ->assertOk();

        Queue::assertPushed(
            WriteAuditEvent::class,
            fn (WriteAuditEvent $job): bool => ($job->rows[0]['type'] ?? null) === 'menu_verified',
        );

        $this->assertDatabaseMissing('audit_events', [
            'type' => 'menu_verified',
            'subject_type' => 'restaurant',
            'subject_id' => $this->restaurant->id,
        ]);
    }

    public function test_audit_job_writes_a_batch_in_one_query(): void
    {
        $now = now()->toDateTimeString();

        (new WriteAuditEvent([
            $this->auditRow('first', $now),
            $this->auditRow('second', $now),
        ]))->handle();

        $this->assertSame(
            2,
            DB::table('audit_events')->where('request_id', 'batch-test')->count(),
        );
    }

    public function test_order_lifecycle_hooks_record_status_and_payment_events_without_pii(): void
    {
        $order = Order::factory()->create([
            'client_id' => $this->client->id,
            'restaurant_id' => $this->restaurant->id,
            'status' => 'pending',
            'payment_status' => 'pending',
            'subtotal' => 5000,
            'total' => 5500,
            'currency' => 'XOF',
            'delivery_address' => '42 rue privee du client',
            'delivery_phone' => '+22900000042',
            'delivery_notes' => 'Note privee du client',
        ]);

        $order->update(['status' => 'confirmed']);
        $order->update(['payment_status' => 'captured']);
        $order->update(['payment_status' => 'refunded']);

        $orders = $this->eventsForSubject('order', $order->id)->groupBy('type');

        $this->assertTrue($orders->has('order_created'));
        $this->assertTrue($orders->has('order_status_changed'));
        $this->assertTrue($orders->has('payment_succeeded'));
        $this->assertTrue($orders->has('payment_refunded'));

        $statusEvent = $orders->get('order_status_changed')->first();
        $this->assertSame(['status' => 'pending'], $statusEvent->before);
        $this->assertSame(['status' => 'confirmed'], $statusEvent->after);

        $paymentEvent = $orders->get('payment_succeeded')->first();
        $this->assertSame(['payment_status' => 'pending'], $paymentEvent->before);
        $this->assertEquals([
            'payment_status' => 'captured',
            'amount' => 5500,
            'currency' => 'XOF',
        ], $paymentEvent->after);

        $raw = json_encode($this->eventsForSubject('order', $order->id)->all(), JSON_THROW_ON_ERROR);

        $this->assertStringNotContainsString('42 rue privee du client', $raw);
        $this->assertStringNotContainsString('+22900000042', $raw);
        $this->assertStringNotContainsString('Note privee du client', $raw);

        $order->forceDelete();
    }

    public function test_restaurant_changes_are_audited_with_before_and_after(): void
    {
        $this->restaurant->update([
            'name' => 'Nom audite',
            'is_active' => false,
        ]);

        $event = $this->latestEvent('restaurant_updated');

        $this->assertSame('restaurant', $event->subject_type);
        $this->assertSame($this->restaurant->id, $event->subject_id);
        $this->assertSame('Nom audite', $event->after['name']);
        $this->assertNotSame('Nom audite', $event->before['name']);
        $this->assertFalse((bool) $event->after['is_active']);
    }

    public function test_purge_only_removes_events_older_than_twelve_months(): void
    {
        Carbon::setTestNow('2026-11-23 12:00:00');

        $old = $this->insertEvent(now()->subMonths(13));
        $boundary = $this->insertEvent(now()->subMonths(12));
        $recent = $this->insertEvent(now()->subMonths(11));

        $this->assertSame(0, Artisan::call('audit:prune'));

        $this->assertDatabaseMissing('audit_events', ['id' => $old]);
        $this->assertDatabaseHas('audit_events', ['id' => $boundary]);
        $this->assertDatabaseHas('audit_events', ['id' => $recent]);
    }

    public function test_purge_is_idempotent(): void
    {
        Carbon::setTestNow('2026-11-23 12:00:00');

        $old = $this->insertEvent(now()->subMonths(13));

        $this->assertSame(0, Artisan::call('audit:prune'));
        $this->assertStringContainsString('1 événement', trim(Artisan::output()));

        $this->assertSame(0, Artisan::call('audit:prune'));
        $this->assertStringContainsString('0 événement', trim(Artisan::output()));

        $this->assertDatabaseMissing('audit_events', ['id' => $old]);
    }

    public function test_prune_cannot_shorten_the_configured_retention(): void
    {
        $this->assertFalse(
            (new PruneAuditCommand)->getDefinition()->hasOption('months'),
            'La purge d\'audit ne doit pas pouvoir raccourcir la rétention.',
        );
    }

    public function test_purge_is_scheduled_without_overlapping(): void
    {
        $event = collect(app(Schedule::class)->events())
            ->first(fn ($event) => str_contains((string) $event->command, 'audit:prune'));

        $this->assertNotNull($event, 'La purge du journal d\'audit doit être planifiée.');
        $this->assertSame('30 3 * * *', $event->expression);
        $this->assertTrue($event->withoutOverlapping);
    }

    public function test_no_public_route_exposes_the_audit_journal(): void
    {
        foreach (Route::getRoutes() as $route) {
            $this->assertStringNotContainsString(
                'audit',
                strtolower($route->uri()),
                'Aucune route ne doit exposer le journal d\'audit.',
            );
        }

        $this->getJson('/api/v1/audit-events')->assertNotFound();
    }

    private function signedActionPath(string $route, array $parameters = []): string
    {
        $url = URL::signedRoute($route, [
            'restaurant' => $this->restaurant->slug,
            ...$parameters,
        ], now()->addDay());

        return parse_url($url, PHP_URL_PATH).'?'.parse_url($url, PHP_URL_QUERY);
    }

    private function latestEvent(string $type, string $subjectType = 'restaurant', ?int $subjectId = null): AuditEvent
    {
        return AuditEvent::where('subject_type', $subjectType)
            ->where('subject_id', $subjectId ?? $this->restaurant->id)
            ->where('type', $type)
            ->latest('id')
            ->firstOrFail();
    }

    /**
     * @return Collection<int, AuditEvent>
     */
    private function eventsForSubject(string $type, int $id): Collection
    {
        return AuditEvent::where('subject_type', $type)
            ->where('subject_id', $id)
            ->orderBy('id')
            ->get();
    }

    private function recordAdminAction(): void
    {
        app(AuditRecorder::class)->adminAction(
            $this->owner,
            $this->restaurant,
            'restaurant.approved',
            before: ['is_verified' => false],
            after: ['is_verified' => true],
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function auditRow(string $marker, string $now): array
    {
        return [
            'actor_type' => 'system',
            'actor_id' => null,
            'type' => 'admin_action',
            'subject_type' => 'restaurant',
            'subject_id' => $this->restaurant->id,
            'before' => null,
            'after' => json_encode(['marker' => $marker], JSON_THROW_ON_ERROR),
            'request_id' => 'batch-test',
            'ip_address' => null,
            'user_agent' => null,
            'occurred_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ];
    }

    private function insertEvent(CarbonInterface $occurredAt): int
    {
        return (int) DB::table('audit_events')->insertGetId([
            'actor_type' => 'system',
            'actor_id' => null,
            'type' => 'menu_verified',
            'subject_type' => 'restaurant',
            'subject_id' => $this->restaurant->id,
            'before' => null,
            'after' => null,
            'request_id' => null,
            'ip_address' => null,
            'user_agent' => null,
            'occurred_at' => $occurredAt,
            'created_at' => $occurredAt,
            'updated_at' => $occurredAt,
        ]);
    }
}
