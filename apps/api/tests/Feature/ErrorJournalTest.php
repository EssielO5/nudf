<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Console\Commands\PruneErrorsCommand;
use App\Jobs\WriteErrorEvent;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Bus\Dispatcher;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\QueryException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\Concerns\SeedsTestDatabase;
use Tests\TestCase;

/**
 * Journal d'erreurs (ticket #56, ADR-021).
 *
 * Une exception non gérée crée un événement expurgé et borné, la réponse
 * client reste générique, les erreurs répétées sont échantillonnées et la
 * purge respecte la rétention de 90 jours.
 */
class ErrorJournalTest extends TestCase
{
    use SeedsTestDatabase;

    private const PROBE = '/api/v1/__test/failure';

    protected function setUp(): void
    {
        parent::setUp();

        $this->migrateAndSeedOnce();

        // Le journal n'est pas transactionnel : chaque test part d'une table
        // vide pour que les comptages et l'échantillonnage restent isolés.
        DB::table('error_events')->delete();

        Route::middleware('api')->post(self::PROBE, function (Request $request): never {
            throw new RuntimeException((string) $request->input('message', 'Unhandled failure'));
        });

        Route::middleware('api')->get('/api/v1/__test/http-failure', function (): never {
            abort(500, 'internal SQL detail');
        });

        Route::middleware('api')->get('/api/v1/__test/custom-response', function (): never {
            throw new HttpResponseException(response()->json(['ok' => true], 418));
        });
    }

    public function test_controlled_exception_creates_an_error_event(): void
    {
        report(new RuntimeException('controlled failure'));

        $event = $this->latestEvent();

        $this->assertSame('error', $event->level);
        $this->assertSame('RuntimeException', $event->type);
        $this->assertSame(RuntimeException::class, $event->exception);
        $this->assertStringContainsString('controlled failure', $event->message);
        $this->assertStringEndsWith('tests/Feature/ErrorJournalTest.php', $event->file);
        $this->assertGreaterThan(0, $event->line);
        $this->assertNotEmpty($event->trace);
        $this->assertStringContainsString('ErrorJournalTest', $event->trace);

        // Hors requête HTTP, aucun faux contexte console ne doit entrer.
        $this->assertNull($event->request);
        $this->assertNull($event->url);
        $this->assertNull($event->request_id);
        $this->assertNull($event->user_id);
    }

    public function test_query_exception_does_not_store_bound_values(): void
    {
        $previous = new \PDOException('duplicate key: (name)=(Jane Doe)');
        $exception = new QueryException(
            'pgsql',
            'insert into users (name, email) values (?, ?)',
            ['Jane Doe', 'jane@example.test'],
            $previous,
        );

        report($exception);

        $event = $this->latestEvent();

        $this->assertStringNotContainsString('Jane Doe', $event->message);
        $this->assertStringNotContainsString('jane@example.test', $event->message);
        $this->assertStringContainsString('insert into users (name, email) values (?, ?)', $event->message);
    }

    public function test_binary_exception_message_does_not_break_the_journal(): void
    {
        report(new RuntimeException("binary \xFF payload"));

        $event = $this->latestEvent();

        $this->assertStringContainsString('binary', $event->message);
        $this->assertStringNotContainsString("\xFF", $event->message);
    }

    public function test_unhandled_exception_creates_an_event_and_returns_a_generic_response(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->postJson(self::PROBE, [
            'message' => 'http failure',
        ]);

        $response->assertStatus(500);

        $event = $this->latestEvent();

        $this->assertSame('error', $event->level);
        $this->assertSame(RuntimeException::class, $event->exception);
        $this->assertStringContainsString('http failure', $event->message);
        $this->assertSame($user->id, $event->user_id);
        $this->assertSame('POST', $this->requestContext($event)['method']);
        $this->assertStringContainsString(self::PROBE, $event->url);
        $this->assertSame($response->headers->get('X-Request-Id'), $event->request_id);
    }

    public function test_client_response_never_exposes_the_trace_even_with_debug_enabled(): void
    {
        config(['app.debug' => true]);

        $response = $this->postJson(self::PROBE, [
            'message' => 'secret diagnostic detail',
        ]);

        $response->assertStatus(500);
        $response->assertExactJson([
            'error' => [
                'code' => 'INTERNAL_ERROR',
                'message' => 'Erreur interne. Réessayez.',
                'details' => [],
            ],
        ]);

        $body = (string) $response->getContent();

        foreach (['secret diagnostic detail', 'RuntimeException', 'trace', '.php', 'ErrorJournalTest'] as $needle) {
            $this->assertStringNotContainsString($needle, $body);
        }
    }

    public function test_http_500_message_is_not_exposed(): void
    {
        $response = $this->getJson('/api/v1/__test/http-failure');

        $response->assertStatus(500);
        $response->assertJsonPath('error.code', 'INTERNAL_ERROR');
        $response->assertJsonPath('error.message', 'Erreur interne. Réessayez.');
        $this->assertStringNotContainsString('internal SQL detail', (string) $response->getContent());
    }

    public function test_custom_http_response_is_not_replaced_by_the_generic_500(): void
    {
        $this->getJson('/api/v1/__test/custom-response')
            ->assertStatus(418)
            ->assertJson(['ok' => true]);
    }

    public function test_queue_failure_does_not_change_the_response(): void
    {
        $this->mock(Dispatcher::class, function ($mock): void {
            $mock->shouldReceive('dispatch')->andThrow(new RuntimeException('queue down'));
        });

        $response = $this->postJson(self::PROBE, ['message' => 'queue outage']);

        $response->assertStatus(500);
        $response->assertJsonPath('error.code', 'INTERNAL_ERROR');
        $this->assertSame(0, $this->eventCount());
    }

    public function test_default_file_log_receives_only_sanitized_error_context(): void
    {
        $entries = [];

        Log::listen(function (MessageLogged $event) use (&$entries): void {
            $entries[] = $event;
        });

        $this->postJson(self::PROBE, [
            'message' => 'password=SuperSecret! token=tok_live_123 email=jane@example.test',
        ])->assertStatus(500);

        $unhandled = collect($entries)->first(
            fn (MessageLogged $event): bool => $event->message === 'errors.unhandled',
        );

        $this->assertNotNull($unhandled, 'Le fichier de log doit recevoir une entrée errors.unhandled.');
        $this->assertSame('error', $unhandled->level);

        $payload = collect($entries)
            ->map(fn (MessageLogged $event): string => $event->message.' '.json_encode($event->context))
            ->implode("\n");

        foreach (['SuperSecret!', 'tok_live_123', 'jane@example.test'] as $secret) {
            $this->assertStringNotContainsString($secret, $payload, "Secret dans le log fichier : {$secret}");
        }
    }

    public function test_sensitive_fields_are_redacted_from_the_journal(): void
    {
        $message = 'login failed password=SuperSecret! token=tok_live_123 '
            .'card=4111 1111 1111 1111 email=jane@example.test '
            .'phone=+229 00 00 00 00 Authorization: Bearer abc.def.ghi';

        $this->postJson(
            self::PROBE.'?token=query-token&signature=query-signature&email=query%40example.test&safe=ok',
            [
                'message' => $message,
                'password' => 'SuperSecret!',
                'token' => 'tok_live_123',
                'card_number' => '4111111111111111',
                'email' => 'jane@example.test',
                'phone' => '+229 00 00 00 00',
                'address' => '1 rue privee',
                'name' => 'Jane Doe',
                'nested' => ['secret' => 'nested-secret', 'name' => 'Nested Name'],
                'safe' => 'visible-value',
            ],
        )->assertStatus(500);

        $event = $this->latestEvent();
        $payload = implode("\n", [$event->message, $event->trace, (string) $event->request, (string) $event->url]);

        foreach ([
            'SuperSecret!',
            'tok_live_123',
            '4111 1111 1111 1111',
            'jane@example.test',
            'abc.def.ghi',
            'query-token',
            'query-signature',
            'nested-secret',
            '+229 00 00 00 00',
            '1 rue privee',
            'Jane Doe',
            'Nested Name',
        ] as $secret) {
            $this->assertStringNotContainsString($secret, $payload, "Secret encore présent : {$secret}");
        }

        $context = $this->requestContext($event);

        $this->assertSame('[REDACTED]', $context['body']['password']);
        $this->assertSame('[REDACTED]', $context['body']['token']);
        $this->assertSame('[REDACTED]', $context['body']['card_number']);
        $this->assertSame('[REDACTED]', $context['body']['email']);
        $this->assertSame('[REDACTED]', $context['body']['phone']);
        $this->assertSame('[REDACTED]', $context['body']['address']);
        $this->assertSame('[REDACTED]', $context['body']['name']);
        $this->assertSame('[REDACTED]', $context['body']['nested']['secret']);
        $this->assertSame('[REDACTED]', $context['body']['nested']['name']);
        $this->assertSame('visible-value', $context['body']['safe']);
        $this->assertSame('[REDACTED]', $context['query']['token']);
        $this->assertSame('[REDACTED]', $context['query']['signature']);
        $this->assertSame('[REDACTED]', $context['query']['email']);
        $this->assertSame('ok', $context['query']['safe']);
        $this->assertStringNotContainsString('query-token', (string) $event->url);
    }

    public function test_trace_does_not_store_call_arguments(): void
    {
        try {
            $this->traceWithSecrets('hunter2', 'tok_live_123');
        } catch (RuntimeException $exception) {
            report($exception);
        }

        $event = $this->latestEvent();

        $this->assertStringNotContainsString('hunter2', (string) $event->trace);
        $this->assertStringNotContainsString('tok_live_123', (string) $event->trace);
        $this->assertStringContainsString('traceWithSecrets', (string) $event->trace);
    }

    public function test_oversized_url_is_truncated_without_dropping_the_event(): void
    {
        $this->postJson(
            self::PROBE.'?q='.str_repeat('a', 2000),
            ['message' => 'long url'],
        )->assertStatus(500);

        $event = $this->latestEvent();

        $this->assertLessThanOrEqual(1000, mb_strlen((string) $event->url));
        $this->assertStringContainsString('[truncated]', (string) $event->url);
    }

    public function test_job_can_insert_a_batch_of_errors_in_one_query(): void
    {
        $queries = [];

        DB::listen(function (QueryExecuted $query) use (&$queries): void {
            if (str_contains(strtolower($query->sql), 'insert into')
                && str_contains($query->sql, 'error_events')) {
                $queries[] = $query->sql;
            }
        });

        (new WriteErrorEvent([
            $this->batchRow(str_repeat('c', 64), 'first batch'),
            $this->batchRow(str_repeat('d', 64), 'second batch'),
        ]))->handle();

        $this->assertSame(2, $this->eventCount());
        $this->assertCount(1, $queries, 'Les erreurs d\'un lot doivent être insérées en une requête.');
    }

    public function test_job_reapplies_redaction_and_bounds_when_dispatched_directly(): void
    {
        $job = new WriteErrorEvent([[
            'level' => 'error',
            'type' => 'RuntimeException',
            'exception' => RuntimeException::class,
            'message' => 'password=hunter2 email=direct@example.test',
            'file' => 'app/Direct.php',
            'line' => 10,
            'trace' => 'token=direct-token',
            'request' => json_encode(['body' => ['password' => 'hunter2', 'safe' => 'ok']], JSON_THROW_ON_ERROR),
            'user_id' => null,
            'url' => 'https://api.example.test/callback?token=direct-token',
            'request_id' => null,
            'fingerprint' => str_repeat('b', 64),
            'occurred_at' => now()->toDateTimeString(),
            'created_at' => now()->toDateTimeString(),
            'updated_at' => now()->toDateTimeString(),
        ]]);

        $job->handle();

        $event = $this->latestEvent();
        $payload = implode("\n", [$event->message, $event->trace, (string) $event->request, (string) $event->url]);

        foreach (['hunter2', 'direct@example.test', 'direct-token'] as $secret) {
            $this->assertStringNotContainsString($secret, $payload, "Secret encore présent : {$secret}");
        }

        $this->assertStringContainsString('[REDACTED]', (string) $event->request);
        $this->assertSame('ok', $this->requestContext($event)['body']['safe']);
    }

    public function test_repeated_errors_are_sampled_within_the_window(): void
    {
        report($this->repeatedFailure());
        report($this->repeatedFailure());

        $this->assertSame(1, $this->eventCount());

        Carbon::setTestNow(Carbon::now()->addSeconds(61));

        report($this->repeatedFailure());

        $this->assertSame(2, $this->eventCount());
    }

    public function test_expected_http_errors_are_not_journaled(): void
    {
        $this->getJson('/api/v1/route-inconnue')->assertNotFound();

        $this->assertSame(0, $this->eventCount());
    }

    public function test_purge_only_removes_errors_older_than_ninety_days(): void
    {
        Carbon::setTestNow('2026-11-25 12:00:00');

        $old = $this->insertError(now()->subDays(91));
        $boundary = $this->insertError(now()->subDays(90));
        $recent = $this->insertError(now()->subDays(89));

        $this->assertSame(0, Artisan::call('errors:prune'));

        $this->assertDatabaseMissing('error_events', ['id' => $old]);
        $this->assertDatabaseHas('error_events', ['id' => $boundary]);
        $this->assertDatabaseHas('error_events', ['id' => $recent]);
    }

    public function test_purge_is_idempotent_and_cannot_shorten_retention(): void
    {
        Carbon::setTestNow('2026-11-25 12:00:00');

        $old = $this->insertError(now()->subDays(120));

        $this->assertSame(0, Artisan::call('errors:prune'));
        $this->assertStringContainsString('1 erreur', trim(Artisan::output()));

        $this->assertSame(0, Artisan::call('errors:prune'));
        $this->assertStringContainsString('0 erreur', trim(Artisan::output()));

        $this->assertDatabaseMissing('error_events', ['id' => $old]);
        $this->assertFalse(
            (new PruneErrorsCommand)->getDefinition()->hasOption('days'),
            'La purge des erreurs ne doit pas pouvoir raccourcir la rétention.',
        );
    }

    public function test_purge_is_scheduled_without_overlapping(): void
    {
        $prune = collect(app(Schedule::class)->events())->first(
            fn ($event) => preg_match('/ errors:prune( |$)/', (string) $event->command) === 1,
        );

        $this->assertNotNull($prune, 'La purge du journal d\'erreurs doit être planifiée.');
        $this->assertSame('0 4 * * *', $prune->expression);
        $this->assertTrue($prune->withoutOverlapping);
    }

    public function test_error_table_has_the_required_indexes(): void
    {
        $indexes = array_column(
            DB::select("SELECT indexname FROM pg_indexes WHERE schemaname = 'public' AND tablename = 'error_events'"),
            'indexname',
        );

        foreach ([
            'idx_error_events_occurred_at',
            'idx_error_events_level',
            'idx_error_events_type',
        ] as $index) {
            $this->assertContains($index, $indexes, "Index manquant : {$index}.");
        }
    }

    public function test_the_request_only_dispatches_the_job_and_never_inserts_synchronously(): void
    {
        $journalQueries = [];

        DB::listen(function (QueryExecuted $query) use (&$journalQueries): void {
            if (str_contains(strtolower($query->sql), 'error_events')) {
                $journalQueries[] = $query->sql;
            }
        });

        Queue::fake();

        $this->postJson(self::PROBE, ['message' => 'queued failure'])
            ->assertStatus(500);

        Queue::assertPushed(WriteErrorEvent::class);
        $this->assertSame([], $journalQueries, 'La requête ne doit pas toucher la table error_events.');
        $this->assertSame(0, $this->eventCount());
    }

    public function test_no_public_route_exposes_the_error_journal(): void
    {
        foreach (Route::getRoutes() as $route) {
            $this->assertStringNotContainsString(
                'error',
                strtolower($route->uri()),
                'Une route ne doit pas exposer le journal d\'erreurs.',
            );
        }

        $this->getJson('/api/v1/error-events')->assertNotFound();
    }

    private function repeatedFailure(): RuntimeException
    {
        return new RuntimeException('repeated failure');
    }

    private function traceWithSecrets(string $password, string $token): never
    {
        throw new RuntimeException('trace failure');
    }

    /**
     * @return array<string, mixed>
     */
    private function batchRow(string $fingerprint, string $message): array
    {
        return [
            'level' => 'error',
            'type' => 'RuntimeException',
            'exception' => RuntimeException::class,
            'message' => $message,
            'file' => 'app/Batch.php',
            'line' => 1,
            'trace' => null,
            'request' => null,
            'user_id' => null,
            'url' => null,
            'request_id' => null,
            'fingerprint' => $fingerprint,
            'occurred_at' => now()->toDateTimeString(),
            'created_at' => now()->toDateTimeString(),
            'updated_at' => now()->toDateTimeString(),
        ];
    }

    private function latestEvent(): object
    {
        $event = DB::table('error_events')->orderByDesc('id')->first();

        $this->assertNotNull($event, 'Aucun événement d\'erreur n\'a été écrit.');

        return $event;
    }

    private function eventCount(): int
    {
        return DB::table('error_events')->count();
    }

    /**
     * @return array<string, mixed>
     */
    private function requestContext(object $event): array
    {
        $this->assertIsString($event->request);

        $decoded = json_decode($event->request, true);

        $this->assertIsArray($decoded);

        return $decoded;
    }

    private function insertError(CarbonInterface $occurredAt): int
    {
        return DB::table('error_events')->insertGetId([
            'level' => 'error',
            'type' => 'RuntimeException',
            'exception' => RuntimeException::class,
            'message' => 'prune fixture',
            'file' => 'app/Fixture.php',
            'line' => 1,
            'trace' => null,
            'request' => null,
            'user_id' => null,
            'url' => null,
            'request_id' => null,
            'fingerprint' => hash('sha256', Str::uuid()->toString()),
            'occurred_at' => $occurredAt->toDateTimeString(),
            'created_at' => $occurredAt->toDateTimeString(),
            'updated_at' => $occurredAt->toDateTimeString(),
        ]);
    }
}
