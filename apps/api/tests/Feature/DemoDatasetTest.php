<?php

namespace Tests\Feature;

use Database\Seeders\UserSeeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\Concerns\SeedsTestDatabase;
use Tests\TestCase;

/**
 * Jeu de démonstration du lot 1 (#49) : 50 restaurants, environ 850 plats,
 * données marquées, contacts fictifs, seeders déterministes et idempotents.
 */
class DemoDatasetTest extends TestCase
{
    use SeedsTestDatabase;

    private const EXPECTED_RESTAURANTS = 50;

    private const EXPECTED_DISHES = 850;

    protected function setUp(): void
    {
        parent::setUp();

        $this->migrateAndSeedOnce();
    }

    public function test_seed_produces_fifty_active_demo_restaurants_and_850_dishes(): void
    {
        $this->assertSame(
            self::EXPECTED_RESTAURANTS,
            DB::table('restaurants')
                ->where('is_demo', true)
                ->where('is_active', true)
                ->whereNull('deleted_at')
                ->count(),
            'Le seed doit produire exactement 50 restaurants de démonstration actifs.'
        );

        $dishes = DB::table('dishes')
            ->join('restaurants', 'restaurants.id', '=', 'dishes.restaurant_id')
            ->where('restaurants.is_demo', true)
            ->whereNull('dishes.deleted_at')
            ->count();

        $this->assertSame(
            self::EXPECTED_DISHES,
            $dishes,
            'Le seed doit produire exactement 850 plats de démonstration.'
        );
    }

    public function test_seeding_twice_does_not_duplicate_demo_rows(): void
    {
        Artisan::call('db:seed', ['--force' => true]);

        $snapshot = $this->demoRowCounts();

        Artisan::call('db:seed', ['--force' => true]);

        $this->assertSame(
            $snapshot,
            $this->demoRowCounts(),
            'Deux exécutions du seed ne doivent créer aucun doublon.'
        );
    }

    public function test_slugs_are_unique_and_stable_across_seeds(): void
    {
        $before = DB::table('restaurants')
            ->where('is_demo', true)
            ->orderBy('id')
            ->pluck('slug')
            ->all();

        $this->assertCount(self::EXPECTED_RESTAURANTS, $before);
        $this->assertSame(
            count($before),
            count(array_unique($before)),
            'Chaque restaurant de démonstration doit avoir un slug unique.'
        );

        Artisan::call('db:seed', ['--force' => true]);

        $after = DB::table('restaurants')
            ->where('is_demo', true)
            ->orderBy('id')
            ->pluck('slug')
            ->all();

        $this->assertSame($before, $after, 'Les slugs doivent rester stables après un nouveau seed.');
    }

    public function test_every_demo_restaurant_has_a_non_empty_menu(): void
    {
        $empty = DB::table('restaurants')
            ->leftJoin('categories', function ($join): void {
                $join->on('categories.restaurant_id', '=', 'restaurants.id')
                    ->whereNull('categories.deleted_at');
            })
            ->leftJoin('dishes', function ($join): void {
                $join->on('dishes.restaurant_id', '=', 'restaurants.id')
                    ->whereNull('dishes.deleted_at');
            })
            ->where('restaurants.is_demo', true)
            ->groupBy('restaurants.id', 'restaurants.slug')
            ->havingRaw('COUNT(DISTINCT categories.id) = 0 OR COUNT(DISTINCT dishes.id) = 0')
            ->pluck('restaurants.slug')
            ->all();

        $this->assertSame([], $empty, 'Chaque restaurant doit avoir au moins une catégorie et un plat.');
    }

    public function test_dataset_covers_eight_cuisines_three_cities_and_several_price_ranges(): void
    {
        $base = DB::table('restaurants')
            ->where('is_demo', true)
            ->whereNull('deleted_at');

        $this->assertGreaterThanOrEqual(8, (clone $base)->distinct()->count('cuisine_type'));
        $this->assertGreaterThanOrEqual(3, (clone $base)->distinct()->whereNotNull('city')->count('city'));
        $this->assertGreaterThanOrEqual(
            3,
            (clone $base)->distinct()->whereNotNull('price_range')->count('price_range')
        );
    }

    public function test_dish_prices_are_stored_in_cents_and_credible_in_fcfa(): void
    {
        $prices = DB::table('dishes')
            ->join('restaurants', 'restaurants.id', '=', 'dishes.restaurant_id')
            ->where('restaurants.is_demo', true)
            ->whereNull('dishes.deleted_at')
            ->pluck('dishes.price');

        $this->assertGreaterThanOrEqual(50000, $prices->min(), 'Aucun plat sous 500 FCFA.');
        $this->assertLessThanOrEqual(1000000, $prices->max(), 'Aucun plat au-dessus de 10 000 FCFA.');
        $this->assertSame(
            0,
            $prices->filter(static fn (int $price): bool => $price % 100 !== 0)->count(),
            'Les prix doivent être des centimes XOF entiers (multiples de 100).'
        );
    }

    public function test_demo_contacts_use_only_reserved_fictional_values(): void
    {
        $restaurantEmails = DB::table('restaurants')
            ->where('is_demo', true)
            ->whereNotNull('email')
            ->pluck('email');
        $restaurantPhones = DB::table('restaurants')
            ->where('is_demo', true)
            ->whereNotNull('phone')
            ->pluck('phone');

        // Les comptes créés par le seeder sont identifiés par leur nom, pas
        // par leur email : la vérification ne peut pas être tautologique.
        $seededUsers = DB::table('users')
            ->where('name', 'like', '%Démo%')
            ->orWhere('email', 'admin@demo.nudutin.test')
            ->get(['name', 'email', 'phone']);

        $this->assertCount(50, $restaurantEmails);
        $this->assertCount(50, $restaurantPhones);
        $this->assertCount(71, $seededUsers);
        $this->assertCount(70, $seededUsers->pluck('phone')->filter());

        foreach ($restaurantEmails->merge($seededUsers->pluck('email')) as $email) {
            $this->assertStringEndsWith(
                '@demo.nudutin.test',
                (string) $email,
                '.test est un domaine réservé, jamais un email réel.'
            );
        }

        foreach ($restaurantPhones->merge($seededUsers->pluck('phone')->filter()) as $phone) {
            $this->assertMatchesRegularExpression(
                '/^\+22900\d{8}$/',
                (string) $phone,
                'Les téléphones de démonstration doivent porter le préfixe fictif +22900.'
            );
        }

        // Aucun ancien email de seed ne doit subsister après la reprise.
        $legacy = DB::table('users')
            ->where('email', 'like', '%@gmail.com')
            ->orWhere('email', 'like', '%@restaurant.bj')
            ->orWhere('email', 'like', '%@nudf.bj')
            ->count();

        $this->assertSame(0, $legacy, 'Aucun email réel ou historique ne doit rester dans le seed.');
    }

    public function test_payment_gateways_store_only_obviously_fake_deterministic_keys(): void
    {
        $gateways = DB::table('payment_gateways')->get();

        $this->assertCount(50, $gateways);

        foreach ($gateways as $gateway) {
            $this->assertStringStartsWith('demo_pk_', $gateway->public_key);
            $this->assertStringStartsWith('demo_sk_', $gateway->secret_key);
        }
    }

    public function test_seed_refuses_to_run_in_production(): void
    {
        $this->app->detectEnvironment(static fn (): string => 'production');

        $this->expectException(RuntimeException::class);

        Artisan::call('db:seed', ['--force' => true]);
    }

    public function test_a_single_demo_seeder_also_refuses_production(): void
    {
        $this->app->detectEnvironment(static fn (): string => 'production');

        $this->expectException(RuntimeException::class);

        Artisan::call('db:seed', [
            '--class' => UserSeeder::class,
            '--force' => true,
        ]);
    }

    public function test_seed_refuses_staging_preprod_and_typo_environments(): void
    {
        foreach (['staging', 'preprod', 'Production'] as $environment) {
            $this->app->detectEnvironment(static fn (): string => $environment);

            try {
                Artisan::call('db:seed', ['--force' => true]);
                $this->fail(sprintf('Le seed doit refuser APP_ENV=%s.', $environment));
            } catch (RuntimeException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_a_single_demo_seeder_also_refuses_staging(): void
    {
        $this->app->detectEnvironment(static fn (): string => 'staging');

        $this->expectException(RuntimeException::class);

        Artisan::call('db:seed', [
            '--class' => UserSeeder::class,
            '--force' => true,
        ]);
    }

    /**
     * @return array<string, int>
     */
    private function demoRowCounts(): array
    {
        $restaurantIds = DB::table('restaurants')
            ->where('is_demo', true)
            ->pluck('id');

        return [
            'restaurants' => $restaurantIds->count(),
            'categories' => DB::table('categories')->whereIn('restaurant_id', $restaurantIds)->count(),
            'dishes' => DB::table('dishes')->whereIn('restaurant_id', $restaurantIds)->count(),
            'demo_users' => DB::table('users')->where('email', 'like', '%@demo.nudutin.test')->count(),
            'payment_gateways' => DB::table('payment_gateways')->count(),
            'subscriptions' => DB::table('subscriptions')->count(),
            'favorites' => DB::table('favorites')->count(),
            'conversations' => DB::table('conversations')->count(),
            'messages' => DB::table('messages')->count(),
        ];
    }
}
