<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Http\Controllers\Api\V1\Admin\AdminErrorEventController;
use App\Http\Middleware\ApiCacheControl;
use App\Models\AuditEvent;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\SeedsTestDatabase;
use Tests\TestCase;

/**
 * Écran admin du journal d'erreurs, en lecture seule (ticket #58, ADR-022).
 *
 * `request` et `trace` sont masqués par défaut ; seule la route `reveal` les
 * rend, avec une trace d'audit écrite avant la réponse. Un client ou un
 * restaurateur reçoit 403 partout. Le texte stocké reste une donnée : l'API le
 * renvoie tel quel en JSON, l'échappement est du ressort du rendu web.
 */
class AdminErrorEventTest extends TestCase
{
    use SeedsTestDatabase;

    private const XSS = '<script>alert(1)</script><img src=x onerror=alert(2)>';

    private User $admin;

    private User $owner;

    private User $client;

    protected function setUp(): void
    {
        parent::setUp();

        $this->migrateAndSeedOnce();

        DB::table('error_events')->delete();

        $this->admin = User::factory()->create([
            'role' => 'admin',
            'email' => 'admin-errors-'.Str::uuid().'@example.test',
            'email_verified_at' => now(),
        ]);
        $this->owner = User::factory()->create([
            'role' => 'restaurant',
            'email' => 'admin-errors-owner-'.Str::uuid().'@example.test',
        ]);
        $this->client = User::factory()->create([
            'role' => 'client',
            'email' => 'admin-errors-client-'.Str::uuid().'@example.test',
        ]);
    }

    protected function tearDown(): void
    {
        DB::table('error_events')->delete();
        $this->admin->forceDelete();
        $this->owner->forceDelete();
        $this->client->forceDelete();

        parent::tearDown();
    }

    public function test_anonymous_client_and_restaurant_are_refused_without_audit(): void
    {
        $id = $this->insertError();

        $this->getJson('/api/v1/admin/errors')->assertUnauthorized();
        $this->getJson('/api/v1/admin/errors/'.$id)->assertUnauthorized();
        $this->postJson('/api/v1/admin/errors/'.$id.'/reveal')->assertUnauthorized();

        foreach ([$this->client, $this->owner] as $user) {
            Sanctum::actingAs($user);

            $this->getJson('/api/v1/admin/errors')->assertForbidden();
            $this->getJson('/api/v1/admin/errors/'.$id)->assertForbidden();
            $this->postJson('/api/v1/admin/errors/'.$id.'/reveal')->assertForbidden();
        }

        $this->assertSame(0, $this->auditCount());
    }

    public function test_admin_lists_errors_without_request_or_trace_and_audits_the_access(): void
    {
        $this->insertError([
            'message' => 'boom visible',
            'request' => '{"body":{"probe":"LEAK-REQ"}}',
            'trace' => '#0 LEAK-TRACE',
        ]);

        Sanctum::actingAs($this->admin);

        $response = $this->getJson('/api/v1/admin/errors')
            ->assertOk()
            ->assertHeader('Cache-Control', ApiCacheControl::PRIVATE_CACHE)
            ->assertJsonPath('data.0.message', 'boom visible')
            ->assertJsonPath('data.0.has_request', true)
            ->assertJsonPath('data.0.has_trace', true)
            ->assertJsonMissingPath('data.0.request')
            ->assertJsonMissingPath('data.0.trace')
            ->assertJsonPath('meta.total', 1);

        $body = (string) $response->getContent();
        $this->assertStringNotContainsString('LEAK-REQ', $body);
        $this->assertStringNotContainsString('LEAK-TRACE', $body);

        $event = $this->adminAudit('admin_error_events_listed')->first();
        $this->assertNotNull($event);
        $this->assertSame($this->admin->id, $event->actor_id);
    }

    public function test_list_paginates_and_filters(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->insertError(['message' => 'bulk '.$i]);
        }
        $this->insertError([
            'level' => 'critical',
            'type' => 'TypeError',
            'message' => 'needle in haystack',
            'request_id' => 'req-abc',
            'occurred_at' => now()->subDays(10)->toDateTimeString(),
        ]);

        Sanctum::actingAs($this->admin);

        $this->getJson('/api/v1/admin/errors?per_page=2&page=2')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.total', 6)
            ->assertJsonPath('meta.last_page', 3)
            ->assertJsonPath('meta.per_page', 2);

        $this->getJson('/api/v1/admin/errors?level=critical')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/admin/errors?type=TypeError')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/admin/errors?q=NEEDLE')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/admin/errors?request_id=req-abc')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/admin/errors?from='.now()->subDays(2)->format('Y-m-d'))->assertOk()->assertJsonCount(5, 'data');
        $this->getJson('/api/v1/admin/errors?to='.now()->subDays(5)->format('Y-m-d'))->assertOk()->assertJsonCount(1, 'data');

        // Les jokers saisis restent du texte.
        $this->getJson('/api/v1/admin/errors?q=%25')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_list_validation_rejects_bad_filters(): void
    {
        Sanctum::actingAs($this->admin);

        $this->getJson('/api/v1/admin/errors?level=fatal')->assertStatus(422);
        $this->getJson('/api/v1/admin/errors?per_page=1000')->assertStatus(422);
        $this->getJson('/api/v1/admin/errors?from=hier')->assertStatus(422);
        $this->getJson('/api/v1/admin/errors?q='.str_repeat('a', 201))->assertStatus(422);
    }

    public function test_list_audit_keeps_filter_names_but_never_their_values(): void
    {
        Sanctum::actingAs($this->admin);

        $this->getJson('/api/v1/admin/errors?q=jean.dupont&level=error')->assertOk();

        $event = $this->adminAudit('admin_error_events_listed')->firstOrFail();
        $this->assertSame(['level', 'q'], $event->after['filters']);
        $this->assertStringNotContainsString('jean.dupont', (string) json_encode($event->after));
    }

    public function test_detail_is_masked_and_audited(): void
    {
        $id = $this->insertError([
            'request' => '{"body":{"x":"LEAK-REQ"}}',
            'trace' => '#0 LEAK-TRACE',
        ]);

        Sanctum::actingAs($this->admin);

        $response = $this->getJson('/api/v1/admin/errors/'.$id)
            ->assertOk()
            ->assertJsonPath('error_event.id', $id)
            ->assertJsonPath('error_event.revealed', false)
            ->assertJsonPath('error_event.request', null)
            ->assertJsonPath('error_event.trace', null);

        $this->assertStringNotContainsString('LEAK', (string) $response->getContent());

        $event = $this->adminAudit('admin_error_event_viewed')->firstOrFail();
        $this->assertSame('error_event', $event->subject_type);
        $this->assertSame($id, $event->subject_id);
    }

    public function test_reveal_returns_request_and_trace_and_is_audited_before_the_response(): void
    {
        $id = $this->insertError([
            'request' => '{"method":"POST","body":{"x":"REQ-VALUE"}}',
            'trace' => '#0 TRACE-VALUE',
        ]);

        Queue::fake();
        Sanctum::actingAs($this->admin);

        $this->postJson('/api/v1/admin/errors/'.$id.'/reveal')
            ->assertOk()
            ->assertJsonPath('error_event.revealed', true)
            ->assertJsonPath('error_event.request.body.x', 'REQ-VALUE')
            ->assertJsonPath('error_event.trace', '#0 TRACE-VALUE');

        // Écrit sans file : la preuve existe avant la réponse.
        $event = $this->adminAudit('admin_error_event_revealed')->firstOrFail();
        $this->assertSame($id, $event->subject_id);
        $this->assertSame(['request', 'trace'], $event->after['fields']);
        $this->assertStringNotContainsString('REQ-VALUE', (string) json_encode($event->after));
    }

    public function test_reveal_is_refused_when_the_audit_cannot_be_written(): void
    {
        $id = $this->insertError([
            'request' => '{"a":"REQ-VALUE"}',
            'trace' => '#0 TRACE-VALUE',
        ]);

        // Un trigger de test fait échouer l'insertion de l'audit de révélation.
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION test_block_error_reveal_audit() RETURNS trigger AS $$
            BEGIN
                IF NEW.type = 'admin_error_event_revealed' THEN
                    RAISE EXCEPTION 'blocked' USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END; $$ LANGUAGE plpgsql;
            CREATE TRIGGER test_block_error_reveal_audit BEFORE INSERT ON audit_events
            FOR EACH ROW EXECUTE FUNCTION test_block_error_reveal_audit();
        SQL);

        try {
            Sanctum::actingAs($this->admin);

            $response = $this->postJson('/api/v1/admin/errors/'.$id.'/reveal');

            $this->assertSame(500, $response->status());
            $this->assertStringNotContainsString('REQ-VALUE', (string) $response->getContent());
            $this->assertStringNotContainsString('TRACE-VALUE', (string) $response->getContent());
        } finally {
            DB::unprepared('DROP TRIGGER IF EXISTS test_block_error_reveal_audit ON audit_events; DROP FUNCTION IF EXISTS test_block_error_reveal_audit();');
        }
    }

    public function test_policy_is_checked_before_the_row_is_loaded(): void
    {
        // Contrôleur appelé sans middleware : la Policy seule doit refuser, et
        // avant tout accès à la base (403 même pour un identifiant inconnu,
        // jamais 404 qui révélerait l'existence des lignes).
        $existing = $this->insertError(['message' => 'policy-order']);

        foreach ([['show', $existing], ['show', 999999], ['reveal', $existing], ['reveal', 999999]] as [$action, $id]) {
            $request = Request::create('/', 'GET');
            $request->setUserResolver(fn () => $this->owner);

            try {
                app(AdminErrorEventController::class)->{$action}($request, $id);
                $this->fail('La Policy doit refuser un non admin.');
            } catch (HttpResponseException $e) {
                $this->assertSame(403, $e->getResponse()->getStatusCode(), $action.' '.$id);
            }
        }
    }

    public function test_unknown_error_is_not_found_and_not_audited(): void
    {
        Sanctum::actingAs($this->admin);

        $this->getJson('/api/v1/admin/errors/999999')->assertNotFound();
        $this->postJson('/api/v1/admin/errors/999999/reveal')->assertNotFound();
        $this->getJson('/api/v1/admin/errors/abc')->assertNotFound();

        $this->assertSame(
            0,
            AuditEvent::query()->where('actor_id', $this->admin->id)->whereIn('type', ['admin_error_event_viewed', 'admin_error_event_revealed'])->count(),
        );
    }

    public function test_stored_xss_payloads_are_returned_as_inert_json_data(): void
    {
        $id = $this->insertError([
            'message' => self::XSS,
            'url' => 'https://x.test/?q='.self::XSS,
            'request' => json_encode(['body' => ['v' => self::XSS]]),
            'trace' => '#0 '.self::XSS,
        ]);

        Sanctum::actingAs($this->admin);

        $list = $this->getJson('/api/v1/admin/errors')->assertOk();
        $this->assertStringContainsString('application/json', (string) $list->headers->get('Content-Type'));
        $list->assertJsonPath('data.0.message', self::XSS);

        $revealed = $this->postJson('/api/v1/admin/errors/'.$id.'/reveal')->assertOk();
        $this->assertStringContainsString('application/json', (string) $revealed->headers->get('Content-Type'));
        $revealed->assertJsonPath('error_event.request.body.v', self::XSS);
        // Le contenu reste une chaîne JSON : jamais servi comme HTML.
        $this->assertStringNotContainsString('text/html', (string) $revealed->headers->get('Content-Type'));
    }

    public function test_admin_cannot_mutate_the_journal_through_the_api(): void
    {
        $id = $this->insertError();

        Sanctum::actingAs($this->admin);

        $this->deleteJson('/api/v1/admin/errors/'.$id)->assertStatus(405);
        $this->patchJson('/api/v1/admin/errors/'.$id, ['message' => 'x'])->assertStatus(405);
        $this->postJson('/api/v1/admin/errors', ['message' => 'x'])->assertStatus(405);

        $this->assertSame(1, DB::table('error_events')->count());
    }

    public function test_admin_error_reads_are_rate_limited(): void
    {
        $id = $this->insertError();

        Sanctum::actingAs($this->admin);

        for ($attempt = 0; $attempt < 30; $attempt++) {
            $this->getJson('/api/v1/admin/errors')->assertOk();
        }

        $this->getJson('/api/v1/admin/errors')
            ->assertStatus(429)
            ->assertJsonPath('error.code', 'RATE_LIMITED');
        $this->getJson('/api/v1/admin/errors/'.$id)
            ->assertStatus(429)
            ->assertJsonPath('error.code', 'RATE_LIMITED');
    }

    public function test_admin_error_reveals_are_rate_limited(): void
    {
        $id = $this->insertError();

        Sanctum::actingAs($this->admin);

        for ($attempt = 0; $attempt < 10; $attempt++) {
            $this->postJson('/api/v1/admin/errors/'.$id.'/reveal')->assertOk();
        }

        $this->postJson('/api/v1/admin/errors/'.$id.'/reveal')
            ->assertStatus(429)
            ->assertJsonPath('error.code', 'RATE_LIMITED');
    }

    public function test_routes_are_stateful_and_csrf_protected(): void
    {
        $excluded = app(ValidateCsrfToken::class)->getExcludedPaths();

        foreach (['index', 'show', 'reveal'] as $action) {
            $route = Route::getRoutes()->getByName('api.v1.admin.errors.'.$action);

            $this->assertNotNull($route);
            $this->assertContains(EnsureFrontendRequestsAreStateful::class, $route->gatherMiddleware());
            $this->assertFalse(collect($excluded)->contains(
                static fn (string $except): bool => Str::is($except, $route->uri()),
            ));
        }
    }

    public function test_targeted_anonymization_clears_the_user_link_and_is_audited(): void
    {
        $mine = $this->insertError(['user_id' => $this->client->id, 'message' => 'mine']);
        $other = $this->insertError(['user_id' => $this->owner->id, 'message' => 'other']);

        $this->artisan('errors:anonymize-user', ['user' => $this->client->id])->assertSuccessful();

        $this->assertNull(DB::table('error_events')->where('id', $mine)->value('user_id'));
        $this->assertSame($this->owner->id, (int) DB::table('error_events')->where('id', $other)->value('user_id'));
        // Le reste de la ligne est conservé : l'erreur survit, pas le lien.
        $this->assertSame('mine', DB::table('error_events')->where('id', $mine)->value('message'));

        $event = AuditEvent::query()->where('type', 'error_events_anonymized')->where('subject_id', $this->client->id)->firstOrFail();
        $this->assertSame($this->client->id, $event->subject_id);
        $this->assertSame(1, $event->after['count']);

        // Idempotent.
        $this->artisan('errors:anonymize-user', ['user' => $this->client->id])->assertSuccessful();
    }

    public function test_anonymization_rejects_an_invalid_user_id(): void
    {
        $this->artisan('errors:anonymize-user', ['user' => 'abc'])->assertFailed();
        $this->artisan('errors:anonymize-user', ['user' => '0'])->assertFailed();
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function insertError(array $overrides = []): int
    {
        return DB::table('error_events')->insertGetId($overrides + [
            'level' => 'error',
            'type' => 'RuntimeException',
            'exception' => 'RuntimeException',
            'message' => 'fixture',
            'file' => 'app/Fixture.php',
            'line' => 1,
            'trace' => null,
            'request' => null,
            'user_id' => null,
            'url' => null,
            'request_id' => null,
            'fingerprint' => hash('sha256', Str::uuid()->toString()),
            'occurred_at' => now()->toDateTimeString(),
            'created_at' => now()->toDateTimeString(),
            'updated_at' => now()->toDateTimeString(),
        ]);
    }

    private function auditCount(): int
    {
        return AuditEvent::query()
            ->whereIn('actor_id', [$this->client->id, $this->owner->id])
            ->where('type', 'like', 'admin_error_event%')
            ->count();
    }

    /**
     * Le journal d'audit est append-only : on filtre sur l'admin du test.
     */
    private function adminAudit(string $type): Builder
    {
        return AuditEvent::query()
            ->where('actor_id', $this->admin->id)
            ->where('type', $type);
    }
}
