<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Audit\AuditActor;
use App\Audit\AuditEventType;
use App\Audit\AuditRecorder;
use App\Console\Commands\PruneAuditCommand;
use App\Console\Commands\PruneFailedAuditJobsCommand;
use App\Console\Commands\PruneFailedMailJobsCommand;
use App\Jobs\WriteAuditEvent;
use App\Models\AuditEvent;
use App\Models\Dish;
use App\Models\Order;
use App\Models\Restaurant;
use App\Models\User;
use App\Observers\OrderAuditObserver;
use App\Observers\OrderObserver;
use Carbon\CarbonInterface;
use Closure;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\Eloquent\MassAssignmentException;
use Illuminate\Database\QueryException;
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

    private User $admin;

    private Restaurant $restaurant;

    private Dish $dish;

    /** @var list<string> */
    private array $failedJobUuids = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->migrateAndSeedOnce();

        $this->owner = User::factory()->create([
            'role' => 'restaurant',
            'email' => 'audit-owner-'.Str::uuid().'@example.test',
        ]);
        $this->client = User::factory()->create([
            'role' => 'client',
            'email' => 'audit-client-'.Str::uuid().'@example.test',
        ]);
        $this->admin = User::factory()->create([
            'role' => 'admin',
            'email' => 'audit-admin-'.Str::uuid().'@example.test',
        ]);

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

        $this->deleteAuditEvents(function () use ($orderIds): void {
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
        });

        DB::table('analytics_events')
            ->where('restaurant_id', $this->restaurant->id)
            ->delete();

        DB::table('restaurant_daily_stats')
            ->where('restaurant_id', $this->restaurant->id)
            ->delete();

        DB::table('orders')->whereIn('id', $orderIds)->delete();

        DB::table('restaurants')->where('id', $this->restaurant->id)->delete();

        DB::table('users')
            ->whereIn('id', [$this->owner->id, $this->client->id, $this->admin->id])
            ->delete();

        DB::table('failed_jobs')
            ->whereIn('uuid', $this->failedJobUuids)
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

    public function test_menu_verification_locks_the_restaurant_row(): void
    {
        $queries = [];

        DB::listen(static function ($query) use (&$queries): void {
            $queries[] = strtolower($query->sql);
        });

        $this->postJson($this->signedActionPath('api.v1.r.verify'))->assertOk();

        $this->assertTrue(
            collect($queries)->contains(static fn (string $sql): bool => str_contains($sql, 'restaurants')
                && str_contains($sql, 'for update')),
            'La vérification du menu doit verrouiller la ligne du restaurant.',
        );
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

    public function test_dish_toggle_locks_the_dish_row(): void
    {
        $queries = [];

        DB::listen(static function ($query) use (&$queries): void {
            $queries[] = strtolower($query->sql);
        });

        $this->patchJson($this->signedActionPath('api.v1.r.toggle-dish', ['dish' => $this->dish->id]))
            ->assertOk();

        $this->assertTrue(
            collect($queries)->contains(static fn (string $sql): bool => str_contains($sql, 'dishes')
                && str_contains($sql, 'for update')),
            'La bascule doit verrouiller la ligne du plat.',
        );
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

    public function test_console_events_do_not_store_request_context(): void
    {
        app(AuditRecorder::class)->record(
            AuditEventType::AdminAction,
            $this->restaurant,
            after: ['source' => 'console'],
            actor: AuditActor::system(),
        );

        $event = $this->latestEvent('admin_action');

        $this->assertNull($event->request_id);
        $this->assertNull($event->ip_address);
        $this->assertNull($event->user_agent);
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
        } catch (MassAssignmentException|\LogicException) {
            // Attendu : le modèle n'est pas mass-assignable et reste append-only.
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

        // Le garde Eloquent ne suffit pas : le trigger PostgreSQL doit aussi
        // refuser les écritures brutes hors purge.
        foreach ([
            'update' => static fn () => DB::table('audit_events')->where('id', $event->id)->update(['type' => 'tampered']),
            'delete' => static fn () => DB::table('audit_events')->where('id', $event->id)->delete(),
            'truncate' => static fn () => DB::table('audit_events')->truncate(),
        ] as $operation => $callback) {
            try {
                $callback();
                $this->fail("Une opération brute '{$operation}' doit être refusée par le trigger.");
            } catch (QueryException $exception) {
                $this->assertStringContainsString('append-only', $exception->getMessage());
            }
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
                'access_token' => 'tok_test_123456',
                'client_secret' => 'shh-secret',
                'card_number' => '4242424242424242',
                'cvv' => '123',
                'email' => 'owner@example.test',
                'phone' => '+22900000099',
                'address' => '1 rue privee',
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
            'tok_test_123456',
            'shh-secret',
            '4242424242424242',
            '"123"',
            'Bearer abcdef',
            'owner@example.test',
            '+22900000099',
            '1 rue privee',
        ] as $secret) {
            $this->assertStringNotContainsString($secret, $raw);
        }

        $this->assertSame('Nouveau nom', $event->after['name']);
        $this->assertSame('[REDACTED]', $event->after['password']);
        $this->assertSame('[REDACTED]', $event->after['email']);
        $this->assertSame('[REDACTED]', $event->after['phone']);
        $this->assertSame('[REDACTED]', $event->after['address']);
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

    public function test_audit_event_model_refuses_direct_mass_assignment(): void
    {
        $this->expectException(MassAssignmentException::class);

        AuditEvent::create([
            'actor_type' => 'system',
            'actor_id' => null,
            'type' => 'admin_action',
            'subject_type' => 'restaurant',
            'subject_id' => $this->restaurant->id,
            'before' => null,
            'after' => ['password' => 'direct-secret'],
            'request_id' => null,
            'ip_address' => null,
            'user_agent' => null,
            'occurred_at' => now(),
        ]);
    }

    public function test_write_audit_event_redacts_direct_rows(): void
    {
        $now = now()->toDateTimeString();

        (new WriteAuditEvent([[
            'actor_type' => 'system',
            'actor_id' => null,
            'type' => 'admin_action',
            'subject_type' => 'restaurant',
            'subject_id' => $this->restaurant->id,
            'before' => null,
            'after' => json_encode(['password' => 'job-secret', 'safe' => 'conserve'], JSON_THROW_ON_ERROR),
            'request_id' => null,
            'ip_address' => null,
            'user_agent' => str_repeat('x', 300),
            'occurred_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ]]))->handle();

        $event = $this->latestEvent('admin_action');

        $this->assertSame('[REDACTED]', $event->after['password']);
        $this->assertSame('conserve', $event->after['safe']);
        $this->assertLessThanOrEqual(255, strlen((string) $event->user_agent));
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

    public function test_audit_event_is_not_dispatched_when_the_transaction_rolls_back(): void
    {
        Queue::fake();

        DB::beginTransaction();

        try {
            app(AuditRecorder::class)->record(
                AuditEventType::AdminAction,
                $this->restaurant,
                after: ['source' => 'rollback'],
                actor: AuditActor::system(),
            );
        } finally {
            DB::rollBack();
        }

        Queue::assertNothingPushed();
    }

    public function test_audit_job_writes_a_batch_in_one_query(): void
    {
        $now = now()->toDateTimeString();
        $requestId = 'batch-'.Str::uuid();

        (new WriteAuditEvent([
            $this->auditRow('first', $now, $requestId),
            $this->auditRow('second', $now, $requestId),
        ]))->handle();

        $this->assertSame(
            2,
            DB::table('audit_events')->where('request_id', $requestId)->count(),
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
    }

    public function test_payment_hooks_record_the_verified_amount_and_reference(): void
    {
        $order = Order::factory()->create([
            'client_id' => $this->client->id,
            'restaurant_id' => $this->restaurant->id,
            'status' => 'confirmed',
            'payment_status' => 'captured',
            'subtotal' => 5000,
            'total' => 5500,
            'currency' => 'XOF',
        ]);

        app(AuditRecorder::class)->paymentSucceeded($order, 'pending', 2500, 'XOF', 'fedapay-ref-123');
        app(AuditRecorder::class)->paymentRefunded($order, 'captured', 1000, 'XOF', 'refund-ref-456');

        $events = $this->eventsForSubject('order', $order->id)->groupBy('type');

        $success = $events->get('payment_succeeded')->first();
        $refund = $events->get('payment_refunded')->first();

        $this->assertSame(2500, $success->after['amount']);
        $this->assertSame('fedapay-ref-123', $success->after['provider_reference']);
        $this->assertSame(1000, $refund->after['amount']);
        $this->assertSame('refund-ref-456', $refund->after['provider_reference']);
    }

    public function test_audit_observer_is_registered_before_analytics_observer(): void
    {
        $listeners = Order::getEventDispatcher()
            ->getRawListeners()['eloquent.updated: '.Order::class] ?? [];

        $names = array_map(
            static fn ($listener): string => is_string($listener) ? $listener : get_class($listener),
            $listeners,
        );

        $audit = array_search(OrderAuditObserver::class.'@updated', $names, true);
        $analytics = array_search(OrderObserver::class.'@updated', $names, true);

        $this->assertNotFalse($audit);
        $this->assertNotFalse($analytics);
        $this->assertLessThan($analytics, $audit, 'L\'audit doit être exécuté avant l\'analytics.');
    }

    public function test_restaurant_changes_are_audited_with_before_and_after(): void
    {
        $this->restaurant->forceFill([
            'name' => 'Nom audite',
            'is_active' => false,
        ])->save();

        $event = $this->latestEvent('restaurant_updated');

        $this->assertSame('restaurant', $event->subject_type);
        $this->assertSame($this->restaurant->id, $event->subject_id);
        $this->assertSame('Nom audite', $event->after['name']);
        $this->assertNotSame('Nom audite', $event->before['name']);
        $this->assertFalse((bool) $event->after['is_active']);
    }

    public function test_restaurant_contact_pii_is_redacted(): void
    {
        $this->restaurant->update([
            'phone' => '+22900000099',
            'email' => 'owner@example.test',
            'address' => '1 rue privee',
        ]);

        $event = $this->latestEvent('restaurant_updated');

        $this->assertSame('[REDACTED]', $event->after['phone']);
        $this->assertSame('[REDACTED]', $event->after['email']);
        $this->assertSame('[REDACTED]', $event->after['address']);
        $this->assertSame('[REDACTED]', $event->before['phone']);
        $this->assertSame('[REDACTED]', $event->before['email']);
        $this->assertSame('[REDACTED]', $event->before['address']);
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

    public function test_failed_audit_jobs_are_pruned_without_touching_other_failed_jobs(): void
    {
        Carbon::setTestNow('2026-11-23 12:00:00');

        $oldAudit = $this->insertFailedJob(WriteAuditEvent::class, now()->subHours(49));
        $recentAudit = $this->insertFailedJob(WriteAuditEvent::class, now()->subHours(47));
        $oldOther = $this->insertFailedJob('App\\Jobs\\OtherJob', now()->subHours(49));

        $this->assertSame(0, Artisan::call('audit:prune-failed'));

        $this->assertDatabaseMissing('failed_jobs', ['uuid' => $oldAudit]);
        $this->assertDatabaseHas('failed_jobs', ['uuid' => $recentAudit]);
        $this->assertDatabaseHas('failed_jobs', ['uuid' => $oldOther]);
    }

    public function test_failed_audit_jobs_retention_cannot_be_shortened(): void
    {
        $this->assertFalse(
            (new PruneFailedAuditJobsCommand)->getDefinition()->hasOption('hours'),
            'La purge des jobs d\'audit en échec ne doit pas pouvoir raccourcir la rétention.',
        );
    }

    public function test_failed_mail_jobs_are_pruned_without_touching_other_failed_jobs(): void
    {
        Carbon::setTestNow('2026-11-23 12:00:00');

        $oldMail = $this->insertFailedJob('Illuminate\\Mail\\SendQueuedMailable', now()->subHours(49));
        $recentMail = $this->insertFailedJob('Illuminate\\Mail\\SendQueuedMailable', now()->subHours(47));
        $oldOther = $this->insertFailedJob('App\\Jobs\\OtherJob', now()->subHours(49));

        $this->assertSame(0, Artisan::call('mail:prune-failed'));

        $this->assertDatabaseMissing('failed_jobs', ['uuid' => $oldMail]);
        $this->assertDatabaseHas('failed_jobs', ['uuid' => $recentMail]);
        $this->assertDatabaseHas('failed_jobs', ['uuid' => $oldOther]);
    }

    public function test_failed_mail_jobs_retention_cannot_be_shortened(): void
    {
        $this->assertFalse(
            (new PruneFailedMailJobsCommand)->getDefinition()->hasOption('hours'),
            'La purge des emails en échec ne doit pas pouvoir raccourcir la rétention.',
        );
    }

    public function test_purge_is_scheduled_without_overlapping(): void
    {
        $events = collect(app(Schedule::class)->events());

        $prune = $events->first(
            fn ($event) => preg_match('/ audit:prune( |$)/', (string) $event->command) === 1,
        );

        $this->assertNotNull($prune, 'La purge du journal d\'audit doit être planifiée.');
        $this->assertSame('30 3 * * *', $prune->expression);
        $this->assertTrue($prune->withoutOverlapping);

        $failed = $events->first(
            fn ($event) => str_contains((string) $event->command, 'audit:prune-failed'),
        );

        $this->assertNotNull($failed, 'La purge des jobs d\'audit en échec doit être planifiée.');
        $this->assertSame('45 3 * * *', $failed->expression);
        $this->assertTrue($failed->withoutOverlapping);

        $failedMail = $events->first(
            fn ($event) => str_contains((string) $event->command, 'mail:prune-failed'),
        );

        $this->assertNotNull($failedMail, 'La purge des emails en échec doit être planifiée.');
        $this->assertSame('50 3 * * *', $failedMail->expression);
        $this->assertTrue($failedMail->withoutOverlapping);

        $this->assertFalse(
            $events->contains(fn ($event) => str_contains((string) $event->command, 'queue:prune-failed')),
            'La purge globale des jobs en échec ne doit pas être planifiée avec la purge d\'audit.',
        );
    }

    public function test_no_public_route_exposes_the_audit_journal(): void
    {
        foreach (Route::getRoutes() as $route) {
            $uri = strtolower($route->uri());

            if (str_starts_with($uri, 'api/')) {
                $this->assertStringNotContainsString('audit', $uri, 'Aucune route API ne doit exposer le journal d\'audit.');
                $this->assertStringNotContainsString('journal', $uri, 'Aucune route API ne doit exposer le journal d\'audit.');
            }

            $action = $route->getAction('uses');
            $class = null;
            $method = null;

            if (is_string($action) && str_contains($action, '@')) {
                [$class, $method] = explode('@', $action, 2);
            } elseif (is_string($action) && class_exists($action)) {
                $class = $action;
                $method = '__invoke';
            }

            if ($class === null || $method === null || ! class_exists($class) || ! method_exists($class, $method)) {
                continue;
            }

            $file = (new \ReflectionMethod($class, $method))->getFileName();

            if ($file === false) {
                continue;
            }

            $source = file_get_contents($file);

            if (! is_string($source) || (preg_match('/\bAuditEvent\b/', $source) !== 1
                && ! str_contains($source, 'audit_events'))) {
                continue;
            }

            $middleware = array_map(
                static fn ($middleware): string => is_string($middleware) ? $middleware : get_class($middleware),
                $route->gatherMiddleware(),
            );

            $hasAuth = collect($middleware)->contains(
                static fn (string $middleware): bool => str_starts_with($middleware, 'auth'),
            );
            $hasAdmin = collect($middleware)->contains(
                static fn (string $middleware): bool => str_contains($middleware, 'role:admin')
                    || (str_contains($middleware, 'permission:') && str_contains($middleware, 'admin')),
            );

            $this->assertTrue(
                $hasAuth && $hasAdmin,
                "La route {$route->uri()} lit le journal d'audit sans authentification admin.",
            );
        }

        $this->getJson('/api/v1/audit-events')->assertNotFound();
        $this->getJson('/api/v1/journal')->assertNotFound();
    }

    public function test_audit_event_serialization_hides_request_pii(): void
    {
        $this->postJson($this->signedActionPath('api.v1.r.verify'))->assertOk();

        $array = $this->latestEvent('menu_verified')->toArray();

        $this->assertArrayNotHasKey('ip_address', $array);
        $this->assertArrayNotHasKey('user_agent', $array);
    }

    public function test_admin_action_requires_an_admin_actor(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        app(AuditRecorder::class)->adminAction(
            $this->owner,
            $this->restaurant,
            'restaurant.approved',
        );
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
            $this->admin,
            $this->restaurant,
            'restaurant.approved',
            before: ['is_verified' => false],
            after: ['is_verified' => true],
        );
    }

    private function deleteAuditEvents(Closure $callback): void
    {
        DB::statement("SELECT set_config('nudutin.audit_prune', 'on', false)");

        try {
            $callback();
        } finally {
            DB::statement("SELECT set_config('nudutin.audit_prune', 'off', false)");
        }
    }

    private function insertFailedJob(string $class, CarbonInterface $failedAt): string
    {
        $uuid = (string) Str::uuid();

        DB::table('failed_jobs')->insert([
            'uuid' => $uuid,
            'connection' => 'redis',
            'queue' => 'default',
            'payload' => json_encode([
                'displayName' => $class,
                'job' => 'Illuminate\\Queue\\CallQueuedHandler@call',
                'data' => [],
            ], JSON_THROW_ON_ERROR),
            'exception' => 'RuntimeException: test',
            'failed_at' => $failedAt,
        ]);

        $this->failedJobUuids[] = $uuid;

        return $uuid;
    }

    /**
     * @return array<string, mixed>
     */
    private function auditRow(string $marker, string $now, string $requestId = 'batch-test'): array
    {
        return [
            'actor_type' => 'system',
            'actor_id' => null,
            'type' => 'admin_action',
            'subject_type' => 'restaurant',
            'subject_id' => $this->restaurant->id,
            'before' => null,
            'after' => json_encode(['marker' => $marker], JSON_THROW_ON_ERROR),
            'request_id' => $requestId,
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
