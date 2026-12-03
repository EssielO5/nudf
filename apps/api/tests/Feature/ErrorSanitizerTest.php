<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Observability\ErrorSanitizer;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Tests\TestCase;

/**
 * Expurgation du journal d'erreurs (ticket #56, revue sécurité).
 *
 * Les tests couvrent les clés structurées, le texte libre, les bornes de
 * contexte et les faux positifs des clés courtes (`lat`, `pin`, `pan`).
 */
class ErrorSanitizerTest extends TestCase
{
    public function test_geolocation_keys_are_redacted(): void
    {
        $sanitized = ErrorSanitizer::payload([
            'lat' => 6.3654,
            'lng' => 2.4183,
            'latitude' => '6.3654',
            'longitude' => '2.4183',
            'location' => ['lat' => 6.3654, 'lng' => 2.4183],
            'geo' => '6.3654,2.4183',
            'coordinates' => [6.3654, 2.4183],
            'safe' => 'ok',
        ]);

        foreach ([
            'lat',
            'lng',
            'latitude',
            'longitude',
            'location',
            'geo',
            'coordinates',
        ] as $key) {
            $this->assertSame(ErrorSanitizer::REDACTED, $sanitized[$key], "Clé non expurgée : {$key}");
        }

        $this->assertSame('ok', $sanitized['safe']);
    }

    public function test_short_sensitive_keys_do_not_over_redact_normal_words(): void
    {
        $payload = [
            'template' => 'a',
            'latest' => 'b',
            'relation' => 'c',
            'shipment' => 'd',
            'company' => 'e',
            'hotel' => 'f',
            'safe' => 'ok',
        ];

        $this->assertSame($payload, ErrorSanitizer::payload($payload));
    }

    public function test_secret_aliases_and_nested_pin_are_redacted(): void
    {
        $sanitized = ErrorSanitizer::payload([
            'pin' => '1234',
            'nested' => ['pin' => '5678'],
            'pan' => '4111111111111111',
            'security_code' => '123',
            'account_number' => '12345678',
            'safe' => 'ok',
        ]);

        $this->assertSame(ErrorSanitizer::REDACTED, $sanitized['pin']);
        $this->assertSame(ErrorSanitizer::REDACTED, $sanitized['nested']['pin']);
        $this->assertSame(ErrorSanitizer::REDACTED, $sanitized['pan']);
        $this->assertSame(ErrorSanitizer::REDACTED, $sanitized['security_code']);
        $this->assertSame(ErrorSanitizer::REDACTED, $sanitized['account_number']);
        $this->assertSame('ok', $sanitized['safe']);
    }

    public function test_free_text_pii_and_secrets_are_redacted(): void
    {
        $cases = [
            'address=1 rue privee' => 'address='.ErrorSanitizer::REDACTED,
            'name=Jane Doe' => 'name='.ErrorSanitizer::REDACTED,
            'firstname=Jane' => 'firstname='.ErrorSanitizer::REDACTED,
            'lastname=Doe' => 'lastname='.ErrorSanitizer::REDACTED,
            'surname=Doe' => 'surname='.ErrorSanitizer::REDACTED,
            'given_name=Jane' => 'given_name='.ErrorSanitizer::REDACTED,
            'nickname=Janie' => 'nickname='.ErrorSanitizer::REDACTED,
            'password=correct horse battery staple' => 'password='.ErrorSanitizer::REDACTED,
            'phone=0197000000' => 'phone='.ErrorSanitizer::REDACTED,
            'mobile=0197000000' => 'mobile='.ErrorSanitizer::REDACTED,
            'location=Cotonou' => 'location='.ErrorSanitizer::REDACTED,
            'lat=6.3654&lng=2.4183' => 'lat='.ErrorSanitizer::REDACTED.'&lng='.ErrorSanitizer::REDACTED,
            'coordinates=6.3654,2.4183' => 'coordinates='.ErrorSanitizer::REDACTED,
            // Une ligne qui enchaîne deux libellés est sur-expurgée : le
            // premier libellé consomme le reste de la ligne.
            'name=Jane Doe address=1 rue privee' => 'name='.ErrorSanitizer::REDACTED,
        ];

        foreach ($cases as $input => $expected) {
            $this->assertSame($expected, ErrorSanitizer::text($input, 2000), $input);
        }
    }

    public function test_url_query_geolocation_is_redacted(): void
    {
        $url = ErrorSanitizer::text(
            'https://api.example.test/api/v1/r?lat=6.3654&lng=2.4183&location=Cotonou&safe=ok',
            1000,
        );

        foreach (['6.3654', '2.4183', 'Cotonou'] as $needle) {
            $this->assertStringNotContainsString($needle, (string) $url);
        }

        $this->assertStringContainsString('safe=ok', (string) $url);
    }

    public function test_payload_budget_bounds_large_context(): void
    {
        $payload = [];

        for ($index = 0; $index < 10; $index++) {
            $payload['nested_'.$index] = array_fill(0, 100, 'value');
        }

        $sanitized = ErrorSanitizer::payload($payload);
        $encoded = ErrorSanitizer::encode($payload, 8192);

        $this->assertStringContainsString(
            '_truncated',
            json_encode($sanitized, JSON_THROW_ON_ERROR),
        );
        $this->assertLessThanOrEqual(8192, strlen((string) $encoded));
        $this->assertStringContainsString('_truncated', (string) $encoded);
    }

    public function test_request_context_body_is_capped_without_losing_the_request(): void
    {
        $body = json_encode(['message' => str_repeat('a', 1024)], JSON_THROW_ON_ERROR);

        $request = Request::create('/api/v1/test', 'POST', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'CONTENT_LENGTH' => (string) strlen($body),
        ], $body);

        $context = ErrorSanitizer::requestContext($request, 128);

        $this->assertSame('/api/v1/test', $context['path']);
        $this->assertSame('POST', $context['method']);
        $this->assertTrue($context['body']['_truncated']);
        $this->assertSame(strlen($body), $context['body']['_bytes']);
    }

    public function test_free_text_fields_of_order_and_search_are_redacted_by_key(): void
    {
        $sanitized = ErrorSanitizer::payload([
            'notes' => 'Sonnez chez Mme Koffi',
            'delivery_instructions' => 'Portail bleu',
            'q' => 'jean dupont',
            'city' => 'Cotonou',
            'cuisine' => 'africaine',
        ]);

        foreach (['notes', 'delivery_instructions', 'q', 'city'] as $key) {
            $this->assertSame(ErrorSanitizer::REDACTED, $sanitized[$key], "Clé non expurgée : {$key}");
        }

        $this->assertSame('africaine', $sanitized['cuisine']);
    }

    /**
     * @dataProvider sensitiveRouteNames
     */
    public function test_body_of_order_and_payment_routes_is_never_kept(string $routeName): void
    {
        $request = Request::create('/api/v1/x?page=2', 'POST', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
        ], (string) json_encode([
            'customer_note' => 'FREE-TEXT-LEAK',
            'items' => [['dish_id' => 1, 'comment' => 'FREE-TEXT-LEAK']],
        ]));
        $request->setRouteResolver(static fn () => (new Route(['POST'], '/api/v1/x', []))->name($routeName));

        $context = ErrorSanitizer::requestContext($request, 65536);

        $this->assertSame(['_omitted' => true], $context['body']);
        $this->assertSame(['page' => '2'], $context['query']);
        $this->assertStringNotContainsString('FREE-TEXT-LEAK', (string) json_encode($context));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function sensitiveRouteNames(): array
    {
        return [
            'commande invitée' => ['api.v1.orders.store'],
            'commande client' => ['api.v1.client.orders.store'],
            'commande restaurateur' => ['api.v1.restaurant.orders.transition'],
            'paiement' => ['api.v1.payments.start'],
            'webhook' => ['api.v1.webhooks.fedapay'],
            'remboursement admin' => ['api.v1.admin.payments.refunds.store'],
        ];
    }

    public function test_body_of_other_routes_is_still_kept_after_redaction(): void
    {
        $request = Request::create('/api/v1/x', 'POST', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
        ], (string) json_encode(['cuisine' => 'africaine']));
        $request->setRouteResolver(static fn () => (new Route(['POST'], '/api/v1/x', []))->name('api.v1.restaurants.click'));

        $this->assertSame(['cuisine' => 'africaine'], ErrorSanitizer::requestContext($request, 65536)['body']);
    }
}
