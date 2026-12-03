<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Http\Middleware\ApiCacheControl;
use App\Models\AuditEvent;
use App\Models\Category;
use App\Models\Dish;
use App\Models\Restaurant;
use App\Models\User;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CleansAnalyticsFixtures;
use Tests\Concerns\SeedsTestDatabase;
use Tests\TestCase;

/**
 * Menu complet du restaurateur connecté (ticket #62).
 *
 * Le propriétaire gère ses catégories et ses plats, bascule la disponibilité
 * et vérifie le menu du jour. Le menu public suit immédiatement, chaque action
 * est auditée et un restaurateur ne touche jamais le menu d'un autre.
 */
class RestaurantMenuTest extends TestCase
{
    use CleansAnalyticsFixtures;
    use SeedsTestDatabase;

    private User $owner;

    private User $otherOwner;

    private User $admin;

    private User $client;

    private Restaurant $restaurant;

    private Restaurant $otherRestaurant;

    /** @var list<int> */
    private array $restaurantIds = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->migrateAndSeedOnce();

        $this->owner = $this->trackUser(User::factory()->create([
            'role' => 'restaurant',
            'email' => 'menu-owner-'.Str::uuid().'@example.test',
        ]));

        $this->otherOwner = $this->trackUser(User::factory()->create([
            'role' => 'restaurant',
            'email' => 'menu-other-'.Str::uuid().'@example.test',
        ]));

        $this->admin = $this->trackUser(User::factory()->create([
            'role' => 'admin',
            'email' => 'menu-admin-'.Str::uuid().'@example.test',
        ]));

        $this->client = $this->trackUser(User::factory()->create([
            'role' => 'client',
            'email' => 'menu-client-'.Str::uuid().'@example.test',
        ]));

        $this->restaurant = $this->createRestaurant($this->owner);
        $this->otherRestaurant = $this->createRestaurant($this->otherOwner);
    }

    protected function tearDown(): void
    {
        $this->deleteAuditEvents();
        $this->cleanUpAnalyticsFixtures();

        parent::tearDown();
    }

    public function test_restaurateur_creates_category_and_public_menu_reflects_it(): void
    {
        Sanctum::actingAs($this->owner);

        $response = $this->postJson('/api/v1/restaurant/categories', [
            'name' => 'Entrées froides',
            'description' => 'Salades et crudités.',
        ])
            ->assertCreated()
            ->assertJsonPath('category.name', 'Entrées froides')
            ->assertJsonPath('category.description', 'Salades et crudités.')
            ->assertJsonPath('category.display_order', 0);

        $categoryId = (int) $response->json('category.id');

        $this->assertDatabaseHas('categories', [
            'id' => $categoryId,
            'restaurant_id' => $this->restaurant->id,
            'name' => 'Entrées froides',
        ]);

        $this->getJson('/api/v1/restaurants/'.$this->restaurant->slug.'/menu')
            ->assertOk()
            ->assertJsonPath('categories.0.category.name', 'Entrées froides')
            ->assertJsonPath('categories.0.dishes', []);

        $event = $this->latestEvent('category_created', 'category', $categoryId);

        $this->assertSame('user', $event->actor_type);
        $this->assertSame($this->owner->id, $event->actor_id);
        $this->assertSame('Entrées froides', $event->after['name']);
    }

    public function test_restaurateur_renames_category_and_public_menu_reflects_it(): void
    {
        $category = $this->createCategory($this->restaurant, ['name' => 'Ancien nom']);

        Sanctum::actingAs($this->owner);

        $this->putJson('/api/v1/restaurant/categories/'.$category->id, [
            'name' => 'Nouveau nom',
            'description' => 'Description modifiée.',
        ])
            ->assertOk()
            ->assertJsonPath('category.name', 'Nouveau nom')
            ->assertJsonPath('category.description', 'Description modifiée.');

        $this->assertSame('Nouveau nom', $category->fresh()->name);

        $this->getJson('/api/v1/restaurant/categories/'.$category->id)
            ->assertOk()
            ->assertJsonPath('category.name', 'Nouveau nom');

        $this->getJson('/api/v1/restaurants/'.$this->restaurant->slug.'/menu')
            ->assertOk()
            ->assertJsonPath('categories.0.category.name', 'Nouveau nom');

        $event = $this->latestEvent('category_updated', 'category', $category->id);

        $this->assertSame('Ancien nom', $event->before['name']);
        $this->assertSame('Nouveau nom', $event->after['name']);
    }

    public function test_restaurateur_reorders_categories_in_one_request(): void
    {
        $first = $this->createCategory($this->restaurant, ['name' => 'Première', 'display_order' => 0]);
        $second = $this->createCategory($this->restaurant, ['name' => 'Deuxième', 'display_order' => 1]);
        $third = $this->createCategory($this->restaurant, ['name' => 'Troisième', 'display_order' => 2]);

        Sanctum::actingAs($this->owner);

        $this->putJson('/api/v1/restaurant/categories/order', [
            'ids' => [$third->id, $first->id, $second->id],
        ])
            ->assertOk()
            ->assertJsonPath('data.0.id', $third->id)
            ->assertJsonPath('data.1.id', $first->id)
            ->assertJsonPath('data.2.id', $second->id)
            ->assertJsonPath('data.0.display_order', 0)
            ->assertJsonPath('data.1.display_order', 1)
            ->assertJsonPath('data.2.display_order', 2);

        $this->assertSame(0, $third->fresh()->display_order);
        $this->assertSame(1, $first->fresh()->display_order);
        $this->assertSame(2, $second->fresh()->display_order);

        $this->getJson('/api/v1/restaurants/'.$this->restaurant->slug.'/menu')
            ->assertOk()
            ->assertJsonPath('categories.0.category.name', 'Troisième')
            ->assertJsonPath('categories.1.category.name', 'Première')
            ->assertJsonPath('categories.2.category.name', 'Deuxième');

        $event = $this->latestEvent('categories_reordered', 'restaurant', $this->restaurant->id);

        $this->assertSame(
            [$first->id, $second->id, $third->id],
            $event->before['ids'],
        );
        $this->assertSame(
            [$third->id, $first->id, $second->id],
            $event->after['ids'],
        );
    }

    public function test_reorder_rejects_a_partial_or_foreign_list(): void
    {
        $first = $this->createCategory($this->restaurant, ['display_order' => 0]);
        $second = $this->createCategory($this->restaurant, ['display_order' => 1]);
        $foreign = $this->createCategory($this->otherRestaurant, ['display_order' => 0]);

        Sanctum::actingAs($this->owner);

        $this->putJson('/api/v1/restaurant/categories/order', [
            'ids' => [$second->id],
        ])
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'VALIDATION_FAILED')
            ->assertJsonStructure(['error' => ['details' => ['ids']]]);

        $this->putJson('/api/v1/restaurant/categories/order', [
            'ids' => [$first->id, $foreign->id],
        ])
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'VALIDATION_FAILED');

        $this->assertSame(0, $first->fresh()->display_order);
        $this->assertSame(1, $second->fresh()->display_order);
    }

    public function test_restaurateur_deletes_empty_category_and_public_menu_reflects_it(): void
    {
        $category = $this->createCategory($this->restaurant);

        Sanctum::actingAs($this->owner);

        $this->deleteJson('/api/v1/restaurant/categories/'.$category->id)
            ->assertOk()
            ->assertJsonPath('ok', true);

        $this->assertSoftDeleted('categories', ['id' => $category->id]);

        $this->getJson('/api/v1/restaurants/'.$this->restaurant->slug.'/menu')
            ->assertOk()
            ->assertJsonPath('categories', []);

        $event = $this->latestEvent('category_deleted', 'category', $category->id);

        $this->assertSame($category->name, $event->before['name']);
    }

    public function test_category_with_dishes_cannot_be_deleted(): void
    {
        $category = $this->createCategory($this->restaurant);
        $this->createDish($this->restaurant, $category);

        Sanctum::actingAs($this->owner);

        $this->deleteJson('/api/v1/restaurant/categories/'.$category->id)
            ->assertStatus(409)
            ->assertJsonPath('error.code', 'CATEGORY_HAS_DISHES');

        $this->assertNotSoftDeleted('categories', ['id' => $category->id]);
        $this->assertSame(0, AuditEvent::where('type', 'category_deleted')->count());
    }

    public function test_category_deletion_locks_the_restaurant_before_checking_its_dishes(): void
    {
        // Sérialise la suppression avec la création d'un plat (#69) : la fiche
        // est verrouillée avant le contrôle `dishes()->exists()`, sans quoi un
        // plat créé en parallèle deviendrait orphelin.
        $category = $this->createCategory($this->restaurant);

        Sanctum::actingAs($this->owner);

        $queries = [];
        DB::listen(function ($query) use (&$queries): void {
            $queries[] = strtolower($query->sql);
        });

        $this->deleteJson('/api/v1/restaurant/categories/'.$category->id)->assertOk();

        $lock = null;
        $check = null;

        foreach ($queries as $index => $sql) {
            if ($lock === null && str_contains($sql, 'from "restaurants"') && str_contains($sql, 'for update')) {
                $lock = $index;
            }

            if ($check === null && str_contains($sql, 'from "dishes"')) {
                $check = $index;
            }
        }

        $this->assertNotNull($lock, 'La fiche doit être verrouillée (FOR UPDATE).');
        $this->assertNotNull($check);
        $this->assertLessThan($check, $lock);
    }

    public function test_duplicate_category_name_is_rejected_on_create_and_update(): void
    {
        $category = $this->createCategory($this->restaurant, ['name' => 'Desserts']);
        $other = $this->createCategory($this->restaurant, ['name' => 'Boissons']);

        Sanctum::actingAs($this->owner);

        $this->postJson('/api/v1/restaurant/categories', ['name' => 'Desserts'])
            ->assertStatus(409)
            ->assertJsonPath('error.code', 'CATEGORY_DUPLICATE_NAME');

        $this->putJson('/api/v1/restaurant/categories/'.$other->id, [
            'name' => 'Desserts',
        ])
            ->assertStatus(409)
            ->assertJsonPath('error.code', 'CATEGORY_DUPLICATE_NAME');

        $this->assertSame('Boissons', $other->fresh()->name);

        // Une catégorie supprimée garde son nom dans l'index unique.
        $category->delete();

        $this->postJson('/api/v1/restaurant/categories', ['name' => 'Desserts'])
            ->assertStatus(409)
            ->assertJsonPath('error.code', 'CATEGORY_DUPLICATE_NAME');
    }

    public function test_category_validation_rejects_invalid_input(): void
    {
        Sanctum::actingAs($this->owner);

        $this->postJson('/api/v1/restaurant/categories', [
            'name' => '',
            'description' => str_repeat('a', 2001),
            'display_order' => -1,
            'restaurant_id' => $this->otherRestaurant->id,
        ])
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'VALIDATION_FAILED')
            ->assertJsonStructure([
                'error' => [
                    'details' => [
                        'name',
                        'description',
                        'display_order',
                        'restaurant_id',
                    ],
                ],
            ]);

        $this->postJson('/api/v1/restaurant/categories', [
            'name' => '   ',
        ])
            ->assertStatus(422)
            ->assertJsonStructure(['error' => ['details' => ['name']]]);
    }

    public function test_restaurateur_cannot_touch_another_restaurants_category(): void
    {
        $foreign = $this->createCategory($this->otherRestaurant, ['name' => 'Catégorie voisine']);

        Sanctum::actingAs($this->owner);

        $this->getJson('/api/v1/restaurant/categories/'.$foreign->id)
            ->assertNotFound()
            ->assertJsonPath('error.code', 'CATEGORY_NOT_FOUND');

        $this->putJson('/api/v1/restaurant/categories/'.$foreign->id, [
            'name' => 'Renommée par le voisin',
        ])
            ->assertNotFound()
            ->assertJsonPath('error.code', 'CATEGORY_NOT_FOUND');

        $this->deleteJson('/api/v1/restaurant/categories/'.$foreign->id)
            ->assertNotFound()
            ->assertJsonPath('error.code', 'CATEGORY_NOT_FOUND');

        $this->assertSame('Catégorie voisine', $foreign->fresh()->name);
        $this->assertNotSoftDeleted('categories', ['id' => $foreign->id]);
    }

    public function test_category_routes_require_authentication_and_restaurant_role(): void
    {
        $category = $this->createCategory($this->restaurant, ['name' => 'Catégorie initiale']);

        $this->getJson('/api/v1/restaurant/categories')
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'AUTH_UNAUTHENTICATED');

        $this->postJson('/api/v1/restaurant/categories', ['name' => 'Sans session'])
            ->assertUnauthorized();

        foreach ([$this->client, $this->admin] as $user) {
            Sanctum::actingAs($user);

            $this->getJson('/api/v1/restaurant/categories')
                ->assertForbidden()
                ->assertJsonPath('error.code', 'AUTH_FORBIDDEN');

            $this->putJson('/api/v1/restaurant/categories/'.$category->id, [
                'name' => 'Tentative',
            ])
                ->assertForbidden();

            $this->deleteJson('/api/v1/restaurant/categories/'.$category->id)
                ->assertForbidden();
        }

        $this->assertSame('Catégorie initiale', $category->fresh()->name);
    }

    public function test_unverified_restaurateur_cannot_manage_categories(): void
    {
        $unverified = $this->trackUser(User::factory()->unverified()->create([
            'role' => 'restaurant',
            'email' => 'menu-unverified-'.Str::uuid().'@example.test',
        ]));

        $unverifiedRestaurant = $this->createRestaurant($unverified);

        Sanctum::actingAs($unverified);

        $this->getJson('/api/v1/restaurant/categories')
            ->assertForbidden()
            ->assertJsonPath('error.code', 'AUTH_EMAIL_NOT_VERIFIED');

        $this->postJson('/api/v1/restaurant/categories', ['name' => 'Tentative'])
            ->assertForbidden()
            ->assertJsonPath('error.code', 'AUTH_EMAIL_NOT_VERIFIED');

        $this->assertSame(0, $unverifiedRestaurant->categories()->count());
    }

    public function test_category_policy_allows_only_the_owner(): void
    {
        $category = $this->createCategory($this->restaurant);

        $this->assertTrue(Gate::forUser($this->owner)->allows('update', $category));
        $this->assertTrue(Gate::forUser($this->owner)->allows('delete', $category));
        $this->assertFalse(Gate::forUser($this->otherOwner)->allows('update', $category));
        $this->assertFalse(Gate::forUser($this->admin)->allows('update', $category));
        $this->assertFalse(Gate::forUser($this->client)->allows('update', $category));
    }

    public function test_category_routes_are_csrf_protected(): void
    {
        $names = [
            'api.v1.restaurant.categories.index',
            'api.v1.restaurant.categories.store',
            'api.v1.restaurant.categories.reorder',
            'api.v1.restaurant.categories.show',
            'api.v1.restaurant.categories.update',
            'api.v1.restaurant.categories.destroy',
        ];

        $excluded = app(ValidateCsrfToken::class)->getExcludedPaths();

        foreach ($names as $name) {
            $route = Route::getRoutes()->getByName($name);

            $this->assertNotNull($route, "Route absente : {$name}.");

            $this->assertContains(
                EnsureFrontendRequestsAreStateful::class,
                $route->gatherMiddleware(),
                "La route {$name} doit rester stateful pour que le CSRF s'applique.",
            );

            $this->assertFalse(
                collect($excluded)->contains(
                    static fn (string $except): bool => Str::is($except, $route->uri()),
                ),
                "La route {$name} ne doit pas être exemptée de CSRF.",
            );
        }
    }

    public function test_menu_routes_are_csrf_protected(): void
    {
        $names = [
            'api.v1.restaurant.menu.show',
            'api.v1.restaurant.menu.verify',
        ];

        $excluded = app(ValidateCsrfToken::class)->getExcludedPaths();

        foreach ($names as $name) {
            $route = Route::getRoutes()->getByName($name);

            $this->assertNotNull($route, "Route absente : {$name}.");

            $this->assertContains(
                EnsureFrontendRequestsAreStateful::class,
                $route->gatherMiddleware(),
                "La route {$name} doit rester stateful pour que le CSRF s'applique.",
            );

            $this->assertFalse(
                collect($excluded)->contains(
                    static fn (string $except): bool => Str::is($except, $route->uri()),
                ),
                "La route {$name} ne doit pas être exemptée de CSRF.",
            );
        }
    }

    public function test_private_menu_routes_are_never_publicly_cacheable(): void
    {
        Sanctum::actingAs($this->owner);

        foreach ([
            '/api/v1/restaurant/menu',
            '/api/v1/restaurant/categories',
            '/api/v1/restaurant/dishes',
        ] as $path) {
            $this->getJson($path)
                ->assertOk()
                ->assertHeader('Cache-Control', ApiCacheControl::PRIVATE_CACHE);
        }
    }

    public function test_category_routes_are_rate_limited_beyond_quota(): void
    {
        Sanctum::actingAs($this->owner);

        for ($i = 0; $i < 60; $i++) {
            $this->getJson('/api/v1/restaurant/categories')
                ->assertOk()
                ->assertHeader('X-RateLimit-Limit', '60');
        }

        $this->postJson('/api/v1/restaurant/categories', ['name' => 'Hors quota'])
            ->assertStatus(429)
            ->assertJsonPath('error.code', 'RATE_LIMITED')
            ->assertHeader('X-RateLimit-Limit', '60');
    }

    public function test_restaurateur_creates_dish_and_public_menu_reflects_it(): void
    {
        $category = $this->createCategory($this->restaurant, ['name' => 'Plats']);

        Sanctum::actingAs($this->owner);

        $response = $this->postJson('/api/v1/restaurant/dishes', [
            'category_id' => $category->id,
            'name' => 'Riz au gras maison',
            'description' => 'Riz mijoté à la tomate <script>alert(1)</script>.',
            'price' => 2500,
            'ingredients' => ['riz', 'tomate', 'poulet'],
            'allergens' => ['gluten', 'lactose'],
            'is_available' => true,
            'is_featured' => true,
            'preparation_time' => 25,
        ])
            ->assertCreated()
            ->assertJsonPath('dish.name', 'Riz au gras maison')
            ->assertJsonPath('dish.category_id', $category->id)
            ->assertJsonPath('dish.price', 2500)
            ->assertJsonPath('dish.ingredients', ['riz', 'tomate', 'poulet'])
            ->assertJsonPath('dish.allergens', ['gluten', 'lactose'])
            ->assertJsonPath('dish.is_available', true)
            ->assertJsonPath('dish.is_featured', true)
            ->assertJsonPath('dish.preparation_time', 25);

        $dishId = (int) $response->json('dish.id');

        $this->getJson('/api/v1/restaurants/'.$this->restaurant->slug.'/menu')
            ->assertOk()
            ->assertJsonPath('categories.0.category.name', 'Plats')
            ->assertJsonPath('categories.0.dishes.0.name', 'Riz au gras maison')
            ->assertJsonPath('categories.0.dishes.0.price', 2500)
            ->assertJsonPath('categories.0.dishes.0.allergens', ['gluten', 'lactose']);

        $event = $this->latestEvent('dish_created', 'dish', $dishId);

        $this->assertSame('user', $event->actor_type);
        $this->assertSame($this->owner->id, $event->actor_id);
        $this->assertSame('Riz au gras maison', $event->after['name']);
        $this->assertSame(2500, $event->after['price']);
    }

    public function test_restaurateur_updates_dish_and_public_menu_reflects_it(): void
    {
        $category = $this->createCategory($this->restaurant, ['name' => 'Plats']);
        $dish = $this->createDish($this->restaurant, $category, [
            'name' => 'Ancien plat',
            'price' => 1500,
            'ingredients' => ['riz'],
            'allergens' => [],
        ]);

        Sanctum::actingAs($this->owner);

        $this->putJson('/api/v1/restaurant/dishes/'.$dish->id, [
            'name' => 'Nouveau plat',
            'description' => 'Nouvelle description.',
            'price' => 3200,
            'ingredients' => ['igname', 'poisson'],
            'allergens' => ['poisson'],
            'is_available' => false,
        ])
            ->assertOk()
            ->assertJsonPath('dish.name', 'Nouveau plat')
            ->assertJsonPath('dish.price', 3200)
            ->assertJsonPath('dish.ingredients', ['igname', 'poisson'])
            ->assertJsonPath('dish.allergens', ['poisson'])
            ->assertJsonPath('dish.is_available', false);

        $this->getJson('/api/v1/restaurants/'.$this->restaurant->slug.'/menu')
            ->assertOk()
            ->assertJsonPath('categories.0.dishes.0.name', 'Nouveau plat')
            ->assertJsonPath('categories.0.dishes.0.price', 3200)
            ->assertJsonPath('categories.0.dishes.0.is_available', false);

        $event = $this->latestEvent('dish_updated', 'dish', $dish->id);

        $this->assertSame('Ancien plat', $event->before['name']);
        $this->assertSame('Nouveau plat', $event->after['name']);
        $this->assertSame(1500, $event->before['price']);
        $this->assertSame(3200, $event->after['price']);
        $this->assertArrayNotHasKey('is_available', $event->after);

        $availability = $this->latestEvent(
            'dish_availability_toggled',
            'dish',
            $dish->id,
        );

        $this->assertSame(true, $availability->before['is_available']);
        $this->assertSame(false, $availability->after['is_available']);
    }

    public function test_restaurateur_toggles_availability_without_deleting(): void
    {
        $category = $this->createCategory($this->restaurant);
        $dish = $this->createDish($this->restaurant, $category, ['is_available' => true]);

        Sanctum::actingAs($this->owner);

        $this->patchJson('/api/v1/restaurant/dishes/'.$dish->id.'/availability', [
            'is_available' => false,
        ])
            ->assertOk()
            ->assertJsonPath('dish.id', $dish->id)
            ->assertJsonPath('dish.is_available', false);

        $this->assertFalse($dish->fresh()->is_available);
        $this->assertNotSoftDeleted('dishes', ['id' => $dish->id]);

        $this->getJson('/api/v1/restaurants/'.$this->restaurant->slug.'/menu')
            ->assertOk()
            ->assertJsonPath('categories.0.dishes.0.is_available', false);

        $event = $this->latestEvent('dish_availability_toggled', 'dish', $dish->id);

        $this->assertSame(true, $event->before['is_available']);
        $this->assertSame(false, $event->after['is_available']);
        $this->assertSame('user', $event->actor_type);
    }

    public function test_restaurateur_deletes_dish_and_public_menu_reflects_it(): void
    {
        $category = $this->createCategory($this->restaurant);
        $dish = $this->createDish($this->restaurant, $category, ['name' => 'Plat supprimé']);

        Sanctum::actingAs($this->owner);

        $this->deleteJson('/api/v1/restaurant/dishes/'.$dish->id)
            ->assertOk()
            ->assertJsonPath('ok', true);

        $this->assertSoftDeleted('dishes', ['id' => $dish->id]);

        $this->getJson('/api/v1/restaurants/'.$this->restaurant->slug.'/menu')
            ->assertOk()
            ->assertJsonPath('categories.0.dishes', []);

        $event = $this->latestEvent('dish_deleted', 'dish', $dish->id);

        $this->assertSame('Plat supprimé', $event->before['name']);
    }

    public function test_dish_validation_rejects_invalid_fields(): void
    {
        $category = $this->createCategory($this->restaurant);

        Sanctum::actingAs($this->owner);

        $this->postJson('/api/v1/restaurant/dishes', [
            'category_id' => $category->id,
            'name' => '',
            'description' => str_repeat('a', 2001),
            'price' => -1,
            'ingredients' => [''],
            'allergens' => ['a'],
            'preparation_time' => 0,
            'image' => 'javascript:alert(1)',
            'restaurant_id' => $this->otherRestaurant->id,
        ])
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'VALIDATION_FAILED')
            ->assertJsonStructure([
                'error' => [
                    'details' => [
                        'name',
                        'description',
                        'price',
                        'ingredients.0',
                        'allergens.0',
                        'preparation_time',
                        'image',
                        'restaurant_id',
                    ],
                ],
            ]);

        $this->postJson('/api/v1/restaurant/dishes', [
            'name' => 'Sans prix',
        ])
            ->assertStatus(422)
            ->assertJsonStructure(['error' => ['details' => ['price', 'category_id']]]);

        $this->postJson('/api/v1/restaurant/dishes', [
            'category_id' => $category->id,
            'name' => 'Prix nul',
            'price' => 0,
        ])
            ->assertStatus(422)
            ->assertJsonStructure(['error' => ['details' => ['price']]]);

        $this->postJson('/api/v1/restaurant/dishes', [
            'name' => 'Sans catégorie publique',
            'price' => 1500,
        ])
            ->assertStatus(422)
            ->assertJsonStructure(['error' => ['details' => ['category_id']]]);
    }

    public function test_dish_rejects_unknown_allergen_and_normalizes_known_codes(): void
    {
        $category = $this->createCategory($this->restaurant);

        Sanctum::actingAs($this->owner);

        $this->postJson('/api/v1/restaurant/dishes', [
            'category_id' => $category->id,
            'name' => 'Plat allergène normalisé',
            'price' => 1500,
            'allergens' => ['Gluten', 'LACTOSE'],
        ])
            ->assertCreated()
            ->assertJsonPath('dish.allergens', ['gluten', 'lactose']);

        $this->postJson('/api/v1/restaurant/dishes', [
            'category_id' => $category->id,
            'name' => 'Plat allergène inconnu',
            'price' => 1500,
            'allergens' => ['inconnu'],
        ])
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'VALIDATION_FAILED')
            ->assertJsonStructure(['error' => ['details' => ['allergens.0']]]);
    }

    public function test_menu_limits_refuse_extra_categories_and_dishes(): void
    {
        config(['menu.max_categories' => 2, 'menu.max_dishes' => 2]);

        $first = $this->createCategory($this->restaurant, ['name' => 'Limite une']);
        $this->createCategory($this->restaurant, ['name' => 'Limite deux']);
        $this->createDish($this->restaurant, $first, ['name' => 'Plat limite un']);
        $this->createDish($this->restaurant, $first, ['name' => 'Plat limite deux']);

        Sanctum::actingAs($this->owner);

        $this->postJson('/api/v1/restaurant/categories', ['name' => 'Catégorie de trop'])
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'VALIDATION_FAILED')
            ->assertJsonStructure(['error' => ['details' => ['menu']]]);

        $this->postJson('/api/v1/restaurant/dishes', [
            'category_id' => $first->id,
            'name' => 'Plat de trop',
            'price' => 1000,
        ])
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'VALIDATION_FAILED')
            ->assertJsonStructure(['error' => ['details' => ['menu']]]);
    }

    public function test_dish_rejects_a_category_from_another_restaurant(): void
    {
        $foreign = $this->createCategory($this->otherRestaurant);

        Sanctum::actingAs($this->owner);

        $this->postJson('/api/v1/restaurant/dishes', [
            'category_id' => $foreign->id,
            'name' => 'Plat étranger',
            'price' => 1500,
        ])
            ->assertNotFound()
            ->assertJsonPath('error.code', 'CATEGORY_NOT_FOUND');

        $this->assertSame(0, $this->restaurant->dishes()->count());
    }

    public function test_dish_update_rejects_a_category_from_another_restaurant(): void
    {
        $ownCategory = $this->createCategory($this->restaurant);
        $foreignCategory = $this->createCategory($this->otherRestaurant);
        $dish = $this->createDish($this->restaurant, $ownCategory, [
            'name' => 'Plat à déplacer',
        ]);

        Sanctum::actingAs($this->owner);

        $this->putJson('/api/v1/restaurant/dishes/'.$dish->id, [
            'category_id' => $foreignCategory->id,
            'name' => 'Tentative de déplacement',
        ])
            ->assertNotFound()
            ->assertJsonPath('error.code', 'CATEGORY_NOT_FOUND');

        $fresh = $dish->fresh();

        $this->assertNotNull($fresh);
        $this->assertSame($ownCategory->id, $fresh->category_id);
        $this->assertSame('Plat à déplacer', $fresh->name);
        $this->assertSame(
            0,
            AuditEvent::where('type', 'dish_updated')
                ->where('subject_type', 'dish')
                ->where('subject_id', $dish->id)
                ->count(),
        );
    }

    public function test_restaurateur_cannot_touch_another_restaurants_dish(): void
    {
        $foreignCategory = $this->createCategory($this->otherRestaurant);
        $foreignDish = $this->createDish($this->otherRestaurant, $foreignCategory, [
            'name' => 'Plat voisin',
            'is_available' => true,
        ]);

        Sanctum::actingAs($this->owner);

        $this->getJson('/api/v1/restaurant/dishes/'.$foreignDish->id)
            ->assertNotFound()
            ->assertJsonPath('error.code', 'DISH_NOT_FOUND');

        $this->putJson('/api/v1/restaurant/dishes/'.$foreignDish->id, [
            'name' => 'Renommé par le voisin',
        ])
            ->assertNotFound()
            ->assertJsonPath('error.code', 'DISH_NOT_FOUND');

        $this->patchJson('/api/v1/restaurant/dishes/'.$foreignDish->id.'/availability', [
            'is_available' => false,
        ])
            ->assertNotFound()
            ->assertJsonPath('error.code', 'DISH_NOT_FOUND');

        $this->deleteJson('/api/v1/restaurant/dishes/'.$foreignDish->id)
            ->assertNotFound()
            ->assertJsonPath('error.code', 'DISH_NOT_FOUND');

        $this->assertSame('Plat voisin', $foreignDish->fresh()->name);
        $this->assertTrue($foreignDish->fresh()->is_available);
        $this->assertNotSoftDeleted('dishes', ['id' => $foreignDish->id]);
    }

    public function test_dish_listing_is_scoped_to_the_owner(): void
    {
        $category = $this->createCategory($this->restaurant);
        $dish = $this->createDish($this->restaurant, $category, ['name' => 'Plat du propriétaire']);
        $foreignCategory = $this->createCategory($this->otherRestaurant);
        $this->createDish($this->otherRestaurant, $foreignCategory, ['name' => 'Plat voisin']);

        Sanctum::actingAs($this->owner);

        $this->getJson('/api/v1/restaurant/dishes?per_page=10')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $dish->id)
            ->assertJsonPath('data.0.name', 'Plat du propriétaire')
            ->assertJsonPath('meta.total', 1);

        $this->getJson('/api/v1/restaurant/dishes')
            ->assertOk()
            ->assertJsonPath('meta.per_page', 30);

        $this->getJson('/api/v1/restaurant/dishes?category_id='.$foreignCategory->id)
            ->assertNotFound()
            ->assertJsonPath('error.code', 'CATEGORY_NOT_FOUND');
    }

    public function test_dish_routes_require_authentication_and_restaurant_role(): void
    {
        $category = $this->createCategory($this->restaurant);
        $dish = $this->createDish($this->restaurant, $category);

        $this->getJson('/api/v1/restaurant/dishes')
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'AUTH_UNAUTHENTICATED');

        $this->postJson('/api/v1/restaurant/dishes', [
            'name' => 'Sans session',
            'price' => 1000,
        ])->assertUnauthorized();

        foreach ([$this->client, $this->admin] as $user) {
            Sanctum::actingAs($user);

            $this->getJson('/api/v1/restaurant/dishes')
                ->assertForbidden()
                ->assertJsonPath('error.code', 'AUTH_FORBIDDEN');

            $this->putJson('/api/v1/restaurant/dishes/'.$dish->id, [
                'name' => 'Tentative',
            ])->assertForbidden();

            $this->patchJson('/api/v1/restaurant/dishes/'.$dish->id.'/availability', [
                'is_available' => false,
            ])->assertForbidden();

            $this->deleteJson('/api/v1/restaurant/dishes/'.$dish->id)
                ->assertForbidden();
        }

        $this->assertTrue($dish->fresh()->is_available);
    }

    public function test_dish_policy_allows_only_the_owner(): void
    {
        $category = $this->createCategory($this->restaurant);
        $dish = $this->createDish($this->restaurant, $category);

        $this->assertTrue(Gate::forUser($this->owner)->allows('update', $dish));
        $this->assertTrue(Gate::forUser($this->owner)->allows('delete', $dish));
        $this->assertTrue(Gate::forUser($this->owner)->allows('toggleAvailability', $dish));
        $this->assertFalse(Gate::forUser($this->otherOwner)->allows('update', $dish));
        $this->assertFalse(Gate::forUser($this->admin)->allows('update', $dish));
        $this->assertFalse(Gate::forUser($this->client)->allows('update', $dish));
    }

    public function test_dish_routes_are_csrf_protected(): void
    {
        $names = [
            'api.v1.restaurant.dishes.index',
            'api.v1.restaurant.dishes.store',
            'api.v1.restaurant.dishes.show',
            'api.v1.restaurant.dishes.update',
            'api.v1.restaurant.dishes.destroy',
            'api.v1.restaurant.dishes.availability',
        ];

        $excluded = app(ValidateCsrfToken::class)->getExcludedPaths();

        foreach ($names as $name) {
            $route = Route::getRoutes()->getByName($name);

            $this->assertNotNull($route, "Route absente : {$name}.");

            $this->assertContains(
                EnsureFrontendRequestsAreStateful::class,
                $route->gatherMiddleware(),
                "La route {$name} doit rester stateful pour que le CSRF s'applique.",
            );

            $this->assertFalse(
                collect($excluded)->contains(
                    static fn (string $except): bool => Str::is($except, $route->uri()),
                ),
                "La route {$name} ne doit pas être exemptée de CSRF.",
            );
        }
    }

    public function test_authenticated_menu_read_returns_all_categories_and_dishes(): void
    {
        $category = $this->createCategory($this->restaurant, ['name' => 'Entrées']);
        $dish = $this->createDish($this->restaurant, $category, [
            'name' => 'Plat lisible',
            'is_available' => false,
        ]);
        $orphan = $this->createDish($this->restaurant, null, ['name' => 'Plat sans catégorie']);

        Sanctum::actingAs($this->owner);

        $this->getJson('/api/v1/restaurant/menu')
            ->assertOk()
            ->assertJsonPath('restaurant.slug', $this->restaurant->slug)
            ->assertJsonPath('menu_updated_at', null)
            ->assertJsonPath('freshness_days', null)
            ->assertJsonPath('categories.0.category.name', 'Entrées')
            ->assertJsonPath('categories.0.dishes.0.id', $dish->id)
            ->assertJsonPath('categories.0.dishes.0.category_id', $category->id)
            ->assertJsonPath('categories.0.dishes.0.is_available', false)
            ->assertJsonPath('categories.1.category', null)
            ->assertJsonPath('categories.1.dishes.0.id', $orphan->id);
    }

    public function test_restaurateur_verifies_menu_and_public_badge_is_updated(): void
    {
        $this->restaurant->forceFill(['menu_updated_at' => now()->subDays(3)])->save();
        $before = $this->restaurant->fresh()->menu_updated_at?->toIso8601String();

        Sanctum::actingAs($this->owner);

        $this->postJson('/api/v1/restaurant/menu/verify')
            ->assertOk()
            ->assertJsonPath('freshness_days', 0)
            ->assertJsonPath('menu_updated_at', fn ($value): bool => is_string($value));

        $fresh = $this->restaurant->fresh();

        $this->assertNotNull($fresh->menu_updated_at);
        $this->assertTrue($fresh->menu_updated_at->greaterThan(now()->subMinute()));

        $this->getJson('/api/v1/restaurant/menu')
            ->assertOk()
            ->assertJsonPath('freshness_days', 0);

        $this->getJson('/api/v1/restaurants/'.$this->restaurant->slug)
            ->assertOk()
            ->assertJsonPath('restaurant.freshness_days', 0);

        $event = $this->latestEvent('menu_verified', 'restaurant', $this->restaurant->id);

        $this->assertSame('user', $event->actor_type);
        $this->assertSame($this->owner->id, $event->actor_id);
        $this->assertSame($before, $event->before['menu_updated_at']);
        $this->assertNotNull($event->after['menu_updated_at']);
    }

    public function test_menu_read_and_verify_require_authentication_and_restaurant_role(): void
    {
        $this->getJson('/api/v1/restaurant/menu')
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'AUTH_UNAUTHENTICATED');

        $this->postJson('/api/v1/restaurant/menu/verify')
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'AUTH_UNAUTHENTICATED');

        foreach ([$this->client, $this->admin] as $user) {
            Sanctum::actingAs($user);

            $this->getJson('/api/v1/restaurant/menu')
                ->assertForbidden()
                ->assertJsonPath('error.code', 'AUTH_FORBIDDEN');

            $this->postJson('/api/v1/restaurant/menu/verify')
                ->assertForbidden()
                ->assertJsonPath('error.code', 'AUTH_FORBIDDEN');
        }

        $this->assertNull($this->restaurant->fresh()->menu_updated_at);
    }

    public function test_restaurateur_without_restaurant_gets_not_found_on_menu_routes(): void
    {
        $orphan = $this->trackUser(User::factory()->create([
            'role' => 'restaurant',
            'email' => 'menu-orphan-'.Str::uuid().'@example.test',
        ]));

        Sanctum::actingAs($orphan);

        $this->getJson('/api/v1/restaurant/menu')
            ->assertNotFound()
            ->assertJsonPath('error.code', 'RESTAURANT_NOT_FOUND');

        $this->postJson('/api/v1/restaurant/menu/verify')
            ->assertNotFound()
            ->assertJsonPath('error.code', 'RESTAURANT_NOT_FOUND');

        $this->getJson('/api/v1/restaurant/categories')
            ->assertNotFound()
            ->assertJsonPath('error.code', 'RESTAURANT_NOT_FOUND');

        $this->postJson('/api/v1/restaurant/categories', ['name' => 'Sans restaurant'])
            ->assertNotFound()
            ->assertJsonPath('error.code', 'RESTAURANT_NOT_FOUND');

        $this->getJson('/api/v1/restaurant/dishes')
            ->assertNotFound()
            ->assertJsonPath('error.code', 'RESTAURANT_NOT_FOUND');

        $this->postJson('/api/v1/restaurant/dishes', [
            'category_id' => 1,
            'name' => 'Sans restaurant',
            'price' => 1000,
        ])
            ->assertNotFound()
            ->assertJsonPath('error.code', 'RESTAURANT_NOT_FOUND');
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function createRestaurant(?User $owner = null): Restaurant
    {
        $restaurant = Restaurant::factory()->create([
            'owner_id' => ($owner ?? $this->owner)->id,
            'slug' => Str::slug('menu-'.Str::random(10)),
            'city' => 'Ville-'.Str::lower(Str::random(8)),
            'onboarding_status' => 'approved',
            'is_active' => true,
        ]);

        $this->restaurantIds[] = $restaurant->id;

        return $this->trackAnalyticsRestaurant($restaurant);
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function createCategory(Restaurant $restaurant, array $overrides = []): Category
    {
        return Category::create(array_merge([
            'restaurant_id' => $restaurant->id,
            'name' => 'Catégorie '.Str::random(8),
            'description' => null,
            'display_order' => 0,
        ], $overrides));
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function createDish(Restaurant $restaurant, ?Category $category = null, array $overrides = []): Dish
    {
        return Dish::create(array_merge([
            'restaurant_id' => $restaurant->id,
            'category_id' => $category?->id,
            'name' => 'Plat '.Str::random(8),
            'description' => 'Un plat de test.',
            'price' => 1500,
            'ingredients' => ['riz', 'tomate'],
            'allergens' => [],
            'is_available' => true,
            'is_featured' => false,
            'preparation_time' => 20,
        ], $overrides));
    }

    private function trackUser(User $user): User
    {
        return $this->trackAnalyticsUser($user);
    }

    private function latestEvent(string $type, string $subjectType, int $subjectId): AuditEvent
    {
        return AuditEvent::where('type', $type)
            ->where('subject_type', $subjectType)
            ->where('subject_id', $subjectId)
            ->latest('id')
            ->firstOrFail();
    }

    private function deleteAuditEvents(): void
    {
        if ($this->restaurantIds === []) {
            return;
        }

        $categoryIds = DB::table('categories')->whereIn('restaurant_id', $this->restaurantIds)->pluck('id')->all();
        $dishIds = DB::table('dishes')->whereIn('restaurant_id', $this->restaurantIds)->pluck('id')->all();
        $subjectIds = array_merge($this->restaurantIds, $categoryIds, $dishIds);

        DB::statement("SELECT set_config('nudutin.audit_prune', 'on', false)");

        try {
            DB::table('audit_events')
                ->whereIn('subject_type', ['restaurant', 'category', 'dish'])
                ->whereIn('subject_id', $subjectIds)
                ->delete();
        } finally {
            DB::statement("SELECT set_config('nudutin.audit_prune', 'off', false)");
        }
    }
}
