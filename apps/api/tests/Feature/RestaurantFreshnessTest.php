<?php

namespace Tests\Feature;

use App\Mail\MenuStaleReminder;
use App\Models\Restaurant;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Tests\Concerns\SeedsTestDatabase;
use Tests\TestCase;

/**
 * Lot fraîcheur Phase 2 (ADR-010, TDD : écrits AVANT l'implémentation).
 */
class RestaurantFreshnessTest extends TestCase
{
    use SeedsTestDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->migrateAndSeedOnce();

        // Dates déterministes (le seed vieillit entre les runs) : 4 frais.
        DB::table('restaurants')->update(['menu_updated_at' => null]);
        DB::table('restaurants')->whereIn('slug', [
            'le-palais-beninois',
            'pasta-paradise',
            'sushis-zen',
            'le-burger-cotonou',
        ])->update(['menu_updated_at' => now()->subDays(2)]);
    }

    public function test_fresh_filter_returns_only_recently_verified(): void
    {
        $this->getJson('/api/v1/restaurants?fresh=1')
            ->assertOk()
            ->assertJsonPath('meta.total', 4);
    }

    public function test_restaurant_resource_includes_freshness_fields(): void
    {
        $response = $this->getJson('/api/v1/restaurants/le-palais-beninois');

        $response->assertOk()
            ->assertJsonStructure(['restaurant' => ['menu_updated_at', 'freshness_days']])
            ->assertJsonPath('restaurant.freshness_days', 2);
    }

    public function test_magic_link_verify_sets_menu_updated_at(): void
    {
        $url = URL::signedRoute(
            'api.v1.r.verify',
            ['restaurant' => 'le-palais-beninois'],
            now()->addDays(30)
        );

        $path = parse_url($url, PHP_URL_PATH).'?'.parse_url($url, PHP_URL_QUERY);

        $this->postJson($path)
            ->assertOk()
            ->assertJsonPath('restaurant.slug', 'le-palais-beninois')
            ->assertJsonPath('restaurant.freshness_days', 0);

        $this->assertNotNull(
            Restaurant::where('slug', 'le-palais-beninois')->value('menu_updated_at')
        );
    }

    public function test_magic_link_tampered_signature_is_rejected(): void
    {
        $this->postJson('/api/v1/r/verify/le-palais-beninois?expires=9999999999&signature=falsifiee')
            ->assertForbidden();
    }

    public function test_magic_link_expired_is_rejected(): void
    {
        $url = URL::signedRoute(
            'api.v1.r.verify',
            ['restaurant' => 'le-palais-beninois'],
            now()->subMinute()
        );

        $path = parse_url($url, PHP_URL_PATH).'?'.parse_url($url, PHP_URL_QUERY);

        $this->postJson($path)->assertForbidden();
    }

    public function test_magic_link_toggle_dish_flips_availability(): void
    {
        $dishId = DB::table('dishes')
            ->where('restaurant_id', Restaurant::where('slug', 'le-palais-beninois')->value('id'))
            ->value('id');

        $url = URL::signedRoute(
            'api.v1.r.toggle-dish',
            ['restaurant' => 'le-palais-beninois', 'dish' => $dishId],
            now()->addDays(30)
        );

        $path = parse_url($url, PHP_URL_PATH).'?'.parse_url($url, PHP_URL_QUERY);

        $this->patchJson($path)
            ->assertOk()
            ->assertJsonPath('dish.is_available', false);

        $this->patchJson($path)
            ->assertOk()
            ->assertJsonPath('dish.is_available', true);
    }

    public function test_magic_link_toggle_dish_of_other_restaurant_is_rejected(): void
    {
        $otherDishId = DB::table('dishes')
            ->where('restaurant_id', '!=', Restaurant::where('slug', 'le-palais-beninois')->value('id'))
            ->value('id');

        $url = URL::signedRoute(
            'api.v1.r.toggle-dish',
            ['restaurant' => 'le-palais-beninois', 'dish' => $otherDishId],
            now()->addDays(30)
        );

        $path = parse_url($url, PHP_URL_PATH).'?'.parse_url($url, PHP_URL_QUERY);

        $this->patchJson($path)
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'DISH_NOT_OWNED_BY_RESTAURANT');
    }

    public function test_remind_command_sends_to_stale_restaurants_only(): void
    {
        Mail::fake();

        DB::table('restaurants')->update(['menu_updated_at' => null]);
        $ids = DB::table('restaurants')->orderBy('id')->pluck('id');
        DB::table('restaurants')->where('id', $ids[0])->update(['menu_updated_at' => now()->subDays(8)]);
        DB::table('restaurants')->where('id', $ids[1])->update(['menu_updated_at' => now()->subDays(15)]);
        DB::table('restaurants')->where('id', $ids[2])->update(['menu_updated_at' => now()->subDays(3)]);

        Artisan::call('restaurants:remind-stale');

        Mail::assertSent(MenuStaleReminder::class, 2);
        Mail::assertSent(MenuStaleReminder::class, fn ($mail) => $mail->reminderType === 'rappel');
        Mail::assertSent(MenuStaleReminder::class, fn ($mail) => $mail->reminderType === 'relance');
        Mail::assertSent(
            MenuStaleReminder::class,
            fn ($mail) => $mail->reminderType === 'relance' && str_contains($mail->render(), 'depuis 15 jours')
        );
        Mail::assertSent(
            MenuStaleReminder::class,
            fn ($mail) => $mail->reminderType === 'rappel' && str_contains($mail->render(), 'depuis 8 jours')
        );
    }

    public function test_restaurant_link_command_prints_signed_url(): void
    {
        $exit = Artisan::call('restaurant:link', ['slug' => 'le-palais-beninois']);
        $output = Artisan::output();

        $this->assertSame(0, $exit);
        $this->assertStringContainsString('/api/v1/r/verify/le-palais-beninois', $output);
        $this->assertStringContainsString('signature=', $output);
    }
}
