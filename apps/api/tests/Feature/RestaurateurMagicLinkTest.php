<?php

namespace Tests\Feature;

use App\Models\Restaurant;
use App\Services\MagicLinkGenerator;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\SeedsTestDatabase;
use Tests\TestCase;

/**
 * Lot écran restaurateur (parent #25, ticket #33) : route de lecture signée
 * + générateur de lien centralisé (ADR-010, TDD : écrits AVANT le code).
 */
class RestaurateurMagicLinkTest extends TestCase
{
    use SeedsTestDatabase;

    private const SLUG = 'le-palais-beninois';

    protected function setUp(): void
    {
        parent::setUp();

        $this->migrateAndSeedOnce();
    }

    public function test_valid_signed_link_reads_restaurant_and_menu(): void
    {
        $response = $this->getJson($this->signedReadPath());

        $response->assertOk()
            ->assertJsonPath('restaurant.slug', self::SLUG)
            ->assertJsonStructure([
                'restaurant' => ['name', 'views_count', 'clicks_count', 'menu_updated_at', 'freshness_days'],
                'categories' => [['category' => ['id', 'name'], 'dishes' => [['id', 'name', 'is_available']]]],
            ]);

        $this->assertNotEmpty($response->json('categories'));
        $this->assertNotEmpty($response->json('categories.0.dishes'));
    }

    public function test_signed_read_never_increments_views_count(): void
    {
        $before = (int) DB::table('restaurants')->where('slug', self::SLUG)->value('views_count');

        $this->getJson($this->signedReadPath())->assertOk();

        $after = (int) DB::table('restaurants')->where('slug', self::SLUG)->value('views_count');

        $this->assertSame($before, $after);
    }

    public function test_tampered_signature_on_read_is_forbidden(): void
    {
        $this->getJson('/api/v1/r/le-palais-beninois?expires=9999999999&signature=falsifiee')
            ->assertForbidden();
    }

    public function test_expired_link_on_read_is_forbidden(): void
    {
        $url = URL::signedRoute('api.v1.r.show', ['restaurant' => self::SLUG], now()->subMinute());

        $this->getJson($this->path($url))->assertForbidden();
    }

    public function test_read_returns_signed_action_urls_with_the_link_expiration(): void
    {
        $expiresAt = now()->addDays(10);
        $response = $this->getJson($this->signedReadPath($expiresAt))->assertOk();

        $expires = $expiresAt->getTimestamp();
        $verifyUrl = (string) $response->json('verify_url');

        $this->assertNotNull($this->queryParam($verifyUrl, 'signature'));
        $this->assertSame($expires, (int) $this->queryParam($verifyUrl, 'expires'));

        foreach ($this->dishes($response) as $dish) {
            $toggleUrl = (string) ($dish['toggle_url'] ?? null);

            $this->assertNotNull($this->queryParam($toggleUrl, 'signature'));
            $this->assertSame($expires, (int) $this->queryParam($toggleUrl, 'expires'));
        }
    }

    public function test_read_action_urls_work_on_existing_endpoints(): void
    {
        // État connu : la base de test persiste entre les runs.
        DB::table('restaurants')->where('slug', self::SLUG)
            ->update(['menu_updated_at' => now()->subDays(2)]);

        $response = $this->getJson($this->signedReadPath())->assertOk();

        $this->postJson($this->path((string) $response->json('verify_url')))
            ->assertOk()
            ->assertJsonPath('restaurant.slug', self::SLUG)
            ->assertJsonPath('restaurant.freshness_days', 0);

        $dish = $this->dishes($response)->first();
        $wasAvailable = (bool) $dish['is_available'];

        $this->patchJson($this->path((string) $dish['toggle_url']))
            ->assertOk()
            ->assertJsonPath('dish.is_available', ! $wasAvailable);

        // On restaure l'état du seed pour ne pas perturber les autres tests.
        $this->patchJson($this->path((string) $dish['toggle_url']))
            ->assertOk()
            ->assertJsonPath('dish.is_available', $wasAvailable);
    }

    public function test_read_link_without_expiration_yields_action_urls_without_expiration(): void
    {
        // Un lien signé sans `expires` est valide : les URLs d'action doivent
        // hériter de cette absence d'échéance, pas en fabriquer une (AC 5).
        $url = URL::signedRoute('api.v1.r.show', ['restaurant' => self::SLUG]);
        $response = $this->getJson($this->path($url))->assertOk();

        $verifyUrl = (string) $response->json('verify_url');
        $this->assertNull($this->queryParam($verifyUrl, 'expires'));
        $this->assertNotNull($this->queryParam($verifyUrl, 'signature'));

        foreach ($this->dishes($response) as $dish) {
            $toggleUrl = (string) ($dish['toggle_url'] ?? null);

            $this->assertNull($this->queryParam($toggleUrl, 'expires'));
            $this->assertNotNull($this->queryParam($toggleUrl, 'signature'));
        }

        $this->postJson($this->path($verifyUrl))->assertOk();
    }

    public function test_link_generator_is_reusable_outside_the_command(): void
    {
        $restaurant = Restaurant::where('slug', self::SLUG)->firstOrFail();
        $url = app(MagicLinkGenerator::class)->webUrl($restaurant);

        $this->assertStringStartsWith($this->webPrefix(), $url);

        // La page web transmet expires + signature à la route de lecture.
        $this->assertWebUrlOpensRead($url);
    }

    public function test_restaurant_link_command_prints_a_web_url(): void
    {
        $exit = Artisan::call('restaurant:link', ['slug' => self::SLUG]);
        $output = trim(Artisan::output());

        $this->assertSame(0, $exit);
        $this->assertStringStartsWith($this->webPrefix(), $output);
        $this->assertStringContainsString('signature=', $output);
        $this->assertStringNotContainsString('/api/v1/r/', $output);

        // L'URL web imprimée ouvre réellement la lecture signée.
        $this->assertWebUrlOpensRead($output);
    }

    private function signedReadPath(?CarbonInterface $expiresAt = null): string
    {
        $url = URL::signedRoute('api.v1.r.show', ['restaurant' => self::SLUG], $expiresAt ?? now()->addDays(30));

        return $this->path($url);
    }

    private function path(string $url): string
    {
        return parse_url($url, PHP_URL_PATH).'?'.parse_url($url, PHP_URL_QUERY);
    }

    /**
     * Préfixe attendu d'une URL web : {web_url}/fr/r/{slug}?
     */
    private function webPrefix(): string
    {
        return rtrim((string) config('magic_link.web_url'), '/').'/fr/r/'.self::SLUG.'?';
    }

    /**
     * La page web transmet expires + signature de l'URL web à l'API :
     * c'est exactement ce que fera l'écran du Restaurateur (#34).
     */
    private function assertWebUrlOpensRead(string $webUrl): void
    {
        $this->getJson('/api/v1/r/'.self::SLUG.'?'.(string) parse_url($webUrl, PHP_URL_QUERY))
            ->assertOk()
            ->assertJsonPath('restaurant.slug', self::SLUG);
    }

    private function queryParam(string $url, string $key): ?string
    {
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

        return $query[$key] ?? null;
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    private function dishes(TestResponse $response): Collection
    {
        return collect($response->json('categories'))->flatMap(
            fn ($category) => $category['dishes'],
        );
    }
}
