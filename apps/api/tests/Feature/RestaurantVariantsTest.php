<?php

namespace Tests\Feature;

use App\Enums\RestaurantCardVariant;
use App\Enums\RestaurantMenuVariant;
use App\Models\Restaurant;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\SeedsTestDatabase;
use Tests\TestCase;

/**
 * Variantes visuelles du catalogue (#50) : deux champs additifs contrôlés par
 * une liste fermée, exposés par l'API publique, assignés de façon déterministe
 * par le seeder.
 */
class RestaurantVariantsTest extends TestCase
{
    use SeedsTestDatabase;

    private const CARD_VARIANTS = ['standard', 'featured', 'compact'];

    private const MENU_VARIANTS = ['sections', 'columns', 'accordion'];

    private static bool $seededWithVariants = false;

    /** @var list<int> */
    private array $createdRestaurantIds = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->migrateAndSeedOnce();

        // La base de test peut précéder la migration #50 : les colonnes
        // viennent d'être ajoutées avec leurs défauts, il faut rejouer le
        // seed (idempotent) pour que les variantes assignées existent.
        if (! self::$seededWithVariants) {
            Artisan::call('db:seed', ['--force' => true]);
            self::$seededWithVariants = true;
        }
    }

    protected function tearDown(): void
    {
        // La suite partage une base seedée : les fiches créées ici ne doivent
        // pas fausser les comptes attendus des tickets #46, #47 et #49.
        foreach ($this->createdRestaurantIds as $id) {
            $restaurant = Restaurant::withTrashed()->find($id);

            if ($restaurant === null) {
                continue;
            }

            $ownerId = $restaurant->owner_id;

            $restaurant->forceDelete();

            User::find($ownerId)?->delete();
        }

        parent::tearDown();
    }

    public function test_public_list_exposes_each_closed_variant(): void
    {
        $restaurants = array_values(array_filter(
            $this->getJson('/api/v1/restaurants?per_page=100')
                ->assertOk()
                ->json('data'),
            static fn (array $restaurant): bool => $restaurant['is_demo'] === true,
        ));

        $this->assertCount(50, $restaurants);

        $cards = [];
        $menus = [];

        foreach ($restaurants as $restaurant) {
            $this->assertContains($restaurant['card_variant'], self::CARD_VARIANTS);
            $this->assertContains($restaurant['menu_variant'], self::MENU_VARIANTS);

            $cards[$restaurant['card_variant']] = true;
            $menus[$restaurant['menu_variant']] = true;
        }

        $this->assertEqualsCanonicalizing(self::CARD_VARIANTS, array_keys($cards));
        $this->assertEqualsCanonicalizing(self::MENU_VARIANTS, array_keys($menus));
    }

    public function test_detail_exposes_the_seeded_variant_for_each_card_and_menu_layout(): void
    {
        // Le seed alterne les cartes par position et les menus par blocs de
        // trois. Ces quatre fiches verrouillent les deux axes indépendamment.
        $this->getJson('/api/v1/restaurants/le-palais-beninois')
            ->assertOk()
            ->assertJsonPath('restaurant.card_variant', 'standard')
            ->assertJsonPath('restaurant.menu_variant', 'sections');

        $this->getJson('/api/v1/restaurants/pasta-paradise')
            ->assertOk()
            ->assertJsonPath('restaurant.card_variant', 'featured')
            ->assertJsonPath('restaurant.menu_variant', 'sections');

        $this->getJson('/api/v1/restaurants/sushis-zen')
            ->assertOk()
            ->assertJsonPath('restaurant.card_variant', 'compact')
            ->assertJsonPath('restaurant.menu_variant', 'sections');

        $this->getJson('/api/v1/restaurants/le-burger-cotonou')
            ->assertOk()
            ->assertJsonPath('restaurant.card_variant', 'standard')
            ->assertJsonPath('restaurant.menu_variant', 'columns');
    }

    public function test_seed_assigns_variants_deterministically_on_reseed(): void
    {
        $before = $this->variantMap();

        $this->assertSame(17, $this->countBy('card_variant', 'standard'));
        $this->assertSame(17, $this->countBy('card_variant', 'featured'));
        $this->assertSame(16, $this->countBy('card_variant', 'compact'));
        $this->assertSame(18, $this->countBy('menu_variant', 'sections'));
        $this->assertSame(17, $this->countBy('menu_variant', 'columns'));
        $this->assertSame(15, $this->countBy('menu_variant', 'accordion'));

        Artisan::call('db:seed', ['--force' => true]);

        $this->assertSame($before, $this->variantMap());
    }

    public function test_database_rejects_an_unknown_variant_value(): void
    {
        $restaurant = $this->createRestaurant();

        $this->expectException(QueryException::class);

        DB::table('restaurants')
            ->where('id', $restaurant->id)
            ->update(['card_variant' => 'hero']);
    }

    public function test_database_rejects_an_unknown_menu_variant_value(): void
    {
        $restaurant = $this->createRestaurant();

        $this->expectException(QueryException::class);

        DB::table('restaurants')
            ->where('id', $restaurant->id)
            ->update(['menu_variant' => 'carousel']);
    }

    public function test_new_restaurant_defaults_to_safe_variants(): void
    {
        $restaurant = $this->createRestaurant()->refresh();

        $this->assertSame(RestaurantCardVariant::Standard, $restaurant->card_variant);
        $this->assertSame(RestaurantMenuVariant::Sections, $restaurant->menu_variant);
    }

    public function test_variants_are_not_mass_assignable(): void
    {
        $restaurant = $this->createRestaurant();

        $restaurant->fill([
            'card_variant' => 'featured',
            'menu_variant' => 'columns',
        ])->save();

        $restaurant->refresh();

        $this->assertSame(RestaurantCardVariant::Standard, $restaurant->card_variant);
        $this->assertSame(RestaurantMenuVariant::Sections, $restaurant->menu_variant);
    }

    private function createRestaurant(): Restaurant
    {
        $restaurant = Restaurant::factory()->create();

        $this->createdRestaurantIds[] = $restaurant->id;

        return $restaurant;
    }

    /**
     * @return array<string, array{card_variant: string, menu_variant: string}>
     */
    private function variantMap(): array
    {
        return DB::table('restaurants')
            ->where('is_demo', true)
            ->orderBy('slug')
            ->get(['slug', 'card_variant', 'menu_variant'])
            ->mapWithKeys(static fn (object $restaurant): array => [
                $restaurant->slug => [
                    'card_variant' => $restaurant->card_variant,
                    'menu_variant' => $restaurant->menu_variant,
                ],
            ])
            ->all();
    }

    private function countBy(string $column, string $value): int
    {
        return DB::table('restaurants')
            ->where('is_demo', true)
            ->where($column, $value)
            ->count();
    }
}
