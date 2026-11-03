<?php

namespace Tests\Feature;

use App\Console\Commands\RestaurantLinkCommand;
use App\MagicLink\MagicLink;
use App\MagicLink\MagicLinkGenerator;
use App\Models\Category;
use App\Models\Dish;
use App\Models\Restaurant;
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
            ->assertForbidden()
            ->assertJsonPath('error.code', 'AUTH_MAGIC_LINK_INVALID');
    }

    public function test_expired_link_on_read_is_forbidden(): void
    {
        $url = URL::signedRoute('api.v1.r.show', ['restaurant' => self::SLUG], now()->subMinute());

        $this->getJson($this->path($url))
            ->assertForbidden()
            ->assertJsonPath('error.code', 'AUTH_MAGIC_LINK_INVALID');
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
        $restaurantId = (int) Restaurant::where('slug', self::SLUG)->value('id');
        $originalMenuUpdatedAt = DB::table('restaurants')->where('id', $restaurantId)->value('menu_updated_at');

        // État connu : la base de test persiste entre les runs.
        DB::table('restaurants')->where('id', $restaurantId)
            ->update(['menu_updated_at' => now()->subDays(2)]);

        $dishId = null;
        $originalAvailability = null;

        try {
            $response = $this->getJson($this->signedReadPath())->assertOk();

            $this->postJson($this->path((string) $response->json('verify_url')))
                ->assertOk()
                ->assertJsonPath('restaurant.slug', self::SLUG)
                ->assertJsonPath('restaurant.freshness_days', 0);

            $dish = $this->dishes($response)->first();
            $dishId = (int) $dish['id'];
            $originalAvailability = (bool) $dish['is_available'];

            $this->patchJson($this->path((string) $dish['toggle_url']))
                ->assertOk()
                ->assertJsonPath('dish.is_available', ! $originalAvailability);

            // On restaure l'état du seed pour ne pas perturber les autres tests.
            $this->patchJson($this->path((string) $dish['toggle_url']))
                ->assertOk()
                ->assertJsonPath('dish.is_available', $originalAvailability);
        } finally {
            if ($dishId !== null && $originalAvailability !== null) {
                DB::table('dishes')->where('id', $dishId)
                    ->update(['is_available' => $originalAvailability]);
            }

            DB::table('restaurants')->where('id', $restaurantId)
                ->update(['menu_updated_at' => $originalMenuUpdatedAt]);
        }
    }

    public function test_read_link_without_expiration_is_forbidden(): void
    {
        $url = URL::signedRoute('api.v1.r.show', ['restaurant' => self::SLUG]);

        $this->getJson($this->path($url))
            ->assertForbidden()
            ->assertJsonPath('error.code', 'AUTH_MAGIC_LINK_INVALID');
    }

    public function test_action_links_without_expiration_are_forbidden(): void
    {
        $dish = Restaurant::where('slug', self::SLUG)->firstOrFail()->dishes()->firstOrFail();

        $this->postJson($this->path(URL::signedRoute('api.v1.r.verify', ['restaurant' => self::SLUG])))
            ->assertForbidden()
            ->assertJsonPath('error.code', 'AUTH_MAGIC_LINK_INVALID');

        $this->patchJson($this->path(URL::signedRoute('api.v1.r.toggle-dish', [
            'restaurant' => self::SLUG,
            'dish' => $dish->id,
        ])))
            ->assertForbidden()
            ->assertJsonPath('error.code', 'AUTH_MAGIC_LINK_INVALID');
    }

    public function test_read_unknown_slug_returns_restaurant_not_found(): void
    {
        $url = URL::signedRoute('api.v1.r.show', ['restaurant' => 'n-existe-pas'], now()->addDay());

        $this->getJson($this->path($url))
            ->assertNotFound()
            ->assertJsonPath('error.code', 'RESTAURANT_NOT_FOUND');
    }

    public function test_verify_unknown_slug_returns_restaurant_not_found(): void
    {
        $url = URL::signedRoute('api.v1.r.verify', ['restaurant' => 'n-existe-pas'], now()->addDay());

        $this->postJson($this->path($url))
            ->assertNotFound()
            ->assertJsonPath('error.code', 'RESTAURANT_NOT_FOUND');
    }

    public function test_toggle_unknown_dish_returns_dish_not_found(): void
    {
        $url = URL::signedRoute('api.v1.r.toggle-dish', [
            'restaurant' => self::SLUG,
            'dish' => 999999,
        ], now()->addDay());

        $this->patchJson($this->path($url))
            ->assertNotFound()
            ->assertJsonPath('error.code', 'DISH_NOT_FOUND');
    }

    public function test_toggle_unknown_slug_returns_restaurant_not_found(): void
    {
        $dish = Restaurant::where('slug', self::SLUG)->firstOrFail()->dishes()->firstOrFail();

        $url = URL::signedRoute('api.v1.r.toggle-dish', [
            'restaurant' => 'n-existe-pas',
            'dish' => $dish->id,
        ], now()->addDay());

        $this->patchJson($this->path($url))
            ->assertNotFound()
            ->assertJsonPath('error.code', 'RESTAURANT_NOT_FOUND');
    }

    public function test_signed_read_is_rate_limited_beyond_quota(): void
    {
        $path = $this->signedReadPath();

        for ($i = 0; $i < 60; $i++) {
            $this->getJson($path)->assertOk();
        }

        $this->getJson($path)
            ->assertStatus(429)
            ->assertJsonPath('error.code', 'RATE_LIMITED');
    }

    public function test_restaurateur_routes_return_not_found_for_inactive_restaurant(): void
    {
        $restaurantId = (int) Restaurant::where('slug', self::SLUG)->value('id');
        $original = (bool) DB::table('restaurants')->where('id', $restaurantId)->value('is_active');

        DB::table('restaurants')->where('id', $restaurantId)->update(['is_active' => false]);

        try {
            $this->getJson($this->signedReadPath())
                ->assertNotFound()
                ->assertJsonPath('error.code', 'RESTAURANT_NOT_FOUND');

            $verifyUrl = URL::signedRoute('api.v1.r.verify', ['restaurant' => self::SLUG], now()->addDay());

            $this->postJson($this->path($verifyUrl))
                ->assertNotFound()
                ->assertJsonPath('error.code', 'RESTAURANT_NOT_FOUND');

            $dish = Restaurant::where('slug', self::SLUG)->firstOrFail()->dishes()->firstOrFail();
            $toggleUrl = URL::signedRoute('api.v1.r.toggle-dish', [
                'restaurant' => self::SLUG,
                'dish' => $dish->id,
            ], now()->addDay());

            $this->patchJson($this->path($toggleUrl))
                ->assertNotFound()
                ->assertJsonPath('error.code', 'RESTAURANT_NOT_FOUND');
        } finally {
            DB::table('restaurants')->where('id', $restaurantId)->update(['is_active' => $original]);
        }
    }

    public function test_read_includes_dishes_without_an_existing_category(): void
    {
        $restaurant = Restaurant::where('slug', self::SLUG)->firstOrFail();

        $orphan = Dish::create([
            'restaurant_id' => $restaurant->id,
            'category_id' => null,
            'name' => 'Plat sans catégorie de test',
            'price' => 1000,
        ]);

        $expiresAt = now()->addDays(10);

        try {
            $response = $this->getJson($this->signedReadPath($expiresAt))->assertOk();

            $payload = $this->dishPayload($response, $orphan->id);

            $this->assertNotNull($payload, 'Le plat sans catégorie doit être renvoyé.');
            $this->assertNotNull($this->queryParam((string) $payload['toggle_url'], 'signature'));
            $this->assertSame(
                $expiresAt->getTimestamp(),
                (int) $this->queryParam((string) $payload['toggle_url'], 'expires'),
            );

            $bucket = collect($response->json('categories'))->last();
            $this->assertNull($bucket['category']);
            $this->assertContains($orphan->id, collect($bucket['dishes'])->pluck('id')->all());

            $this->patchJson($this->path((string) $payload['toggle_url']))
                ->assertOk()
                ->assertJsonPath('dish.id', $orphan->id);
        } finally {
            $orphan->forceDelete();
        }
    }

    public function test_read_includes_dishes_from_a_soft_deleted_category(): void
    {
        $restaurant = Restaurant::where('slug', self::SLUG)->firstOrFail();

        $category = Category::create([
            'restaurant_id' => $restaurant->id,
            'name' => 'Catégorie supprimée de test',
            'display_order' => 99,
        ]);

        $dish = Dish::create([
            'restaurant_id' => $restaurant->id,
            'category_id' => $category->id,
            'name' => 'Plat de catégorie supprimée de test',
            'price' => 1000,
        ]);

        $category->delete();
        $expiresAt = now()->addDays(10);

        try {
            $response = $this->getJson($this->signedReadPath($expiresAt))->assertOk();

            $payload = $this->dishPayload($response, $dish->id);

            $this->assertNotNull($payload, 'Un plat de catégorie supprimée doit être renvoyé.');
            $this->assertNotNull($this->queryParam((string) $payload['toggle_url'], 'signature'));
            $this->assertSame(
                $expiresAt->getTimestamp(),
                (int) $this->queryParam((string) $payload['toggle_url'], 'expires'),
            );

            $bucket = collect($response->json('categories'))->last();
            $this->assertNull($bucket['category']);
            $this->assertContains($dish->id, collect($bucket['dishes'])->pluck('id')->all());

            $this->patchJson($this->path((string) $payload['toggle_url']))
                ->assertOk()
                ->assertJsonPath('dish.id', $dish->id);
        } finally {
            $dish->forceDelete();
            $category->forceDelete();
        }
    }

    public function test_read_buckets_dishes_with_a_category_owned_by_another_restaurant(): void
    {
        $restaurant = Restaurant::where('slug', self::SLUG)->firstOrFail();
        $other = Restaurant::where('slug', '!=', self::SLUG)->firstOrFail();

        $foreignCategory = Category::create([
            'restaurant_id' => $other->id,
            'name' => 'Catégorie étrangère de test',
            'display_order' => 99,
        ]);

        $dish = Dish::create([
            'restaurant_id' => $restaurant->id,
            'category_id' => $foreignCategory->id,
            'name' => 'Plat avec catégorie étrangère de test',
            'price' => 1000,
        ]);

        try {
            $response = $this->getJson($this->signedReadPath())->assertOk();

            $payload = $this->dishPayload($response, $dish->id);

            $this->assertNotNull($payload);
            $this->assertNotNull($this->queryParam((string) $payload['toggle_url'], 'signature'));

            $bucket = collect($response->json('categories'))->last();
            $this->assertNull($bucket['category']);
            $this->assertContains($dish->id, collect($bucket['dishes'])->pluck('id')->all());

            $this->patchJson($this->path((string) $payload['toggle_url']))
                ->assertOk()
                ->assertJsonPath('dish.id', $dish->id);
        } finally {
            $dish->forceDelete();
            $foreignCategory->forceDelete();
        }
    }

    public function test_read_ignores_dishes_owned_by_another_restaurant(): void
    {
        $restaurant = Restaurant::where('slug', self::SLUG)->firstOrFail();
        $category = $restaurant->categories()->firstOrFail();
        $other = Restaurant::where('slug', '!=', self::SLUG)->firstOrFail();

        $foreign = Dish::create([
            'restaurant_id' => $other->id,
            'category_id' => $category->id,
            'name' => 'Plat étranger de test',
            'price' => 1000,
        ]);

        try {
            $response = $this->getJson($this->signedReadPath())->assertOk();

            $this->assertNull($this->dishPayload($response, $foreign->id));
        } finally {
            $foreign->forceDelete();
        }
    }

    public function test_link_generator_is_reusable_outside_the_command(): void
    {
        $restaurant = Restaurant::where('slug', self::SLUG)->firstOrFail();
        $url = app(MagicLinkGenerator::class)->webUrl($restaurant);

        $this->assertStringStartsWith($this->webPrefix(), $url);
        $this->assertNotNull($this->queryParam($url, 'expires'));

        // La page web transmet expires + signature à la route de lecture.
        $this->assertWebUrlOpensRead($url);
    }

    public function test_generated_action_urls_always_carry_an_expiration(): void
    {
        $restaurant = Restaurant::where('slug', self::SLUG)->firstOrFail();
        $dish = $restaurant->dishes()->firstOrFail();
        $links = app(MagicLinkGenerator::class);
        $link = new MagicLink($restaurant, $links->defaultExpiresAt());

        $this->assertNotNull($this->queryParam($links->readUrl($link), 'expires'));
        $this->assertNotNull($this->queryParam($links->verifyUrl($link), 'expires'));
        $this->assertNotNull($this->queryParam($links->toggleUrl($link, $dish), 'expires'));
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

    public function test_restaurant_link_has_no_days_option(): void
    {
        $this->assertFalse((new RestaurantLinkCommand)->getDefinition()->hasOption('days'));
    }

    public function test_restaurant_link_uses_the_configured_duration(): void
    {
        config(['magic_link.days' => 5]);

        $before = now()->getTimestamp();
        $exit = Artisan::call('restaurant:link', ['slug' => self::SLUG]);
        $after = now()->getTimestamp();

        $this->assertSame(0, $exit);

        parse_str((string) parse_url(trim(Artisan::output()), PHP_URL_QUERY), $query);
        $expires = (int) ($query['expires'] ?? 0);
        $lifetime = 5 * 86400;

        $this->assertGreaterThanOrEqual($before + $lifetime, $expires);
        $this->assertLessThanOrEqual($after + $lifetime, $expires);
    }

    public function test_web_magic_link_uses_the_configured_locale(): void
    {
        config(['magic_link.web_locale' => 'en']);

        $restaurant = Restaurant::where('slug', self::SLUG)->firstOrFail();
        $url = app(MagicLinkGenerator::class)->webUrl($restaurant);

        $this->assertStringStartsWith(
            rtrim((string) config('magic_link.web_url'), '/').'/en/r/'.self::SLUG.'?',
            $url,
        );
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

    /**
     * @return array<string, mixed>|null
     */
    private function dishPayload(TestResponse $response, int $dishId): ?array
    {
        return $this->dishes($response)->firstWhere('id', $dishId);
    }
}
