<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Http\Middleware\ApiCacheControl;
use App\Models\AuditEvent;
use App\Models\Category;
use App\Models\Dish;
use App\Models\Restaurant;
use App\Models\User;
use App\Support\Media\ImageSanitizer;
use App\Support\Media\MediaUrl;
use App\Support\Media\PhotoKind;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Tests\Concerns\CleansAnalyticsFixtures;
use Tests\Concerns\SeedsTestDatabase;
use Tests\TestCase;

/**
 * Photos du restaurant et des plats (ticket #63).
 *
 * Le restaurateur connecté gère la couverture, le logo et la photo de chaque
 * plat. Les fichiers sont contrôlés par contenu, réencodés en WebP et servis
 * uniquement par une URL signée depuis un disque privé. Un restaurateur ne
 * touche jamais les photos d'un autre, et chaque changement est audité.
 */
class RestaurantPhotoTest extends TestCase
{
    use CleansAnalyticsFixtures;
    use SeedsTestDatabase;

    private const DISH_MAX_BYTES = 5 * 1024 * 1024;

    private User $owner;

    private User $otherOwner;

    private User $admin;

    private User $client;

    private Restaurant $restaurant;

    private Restaurant $otherRestaurant;

    private Category $category;

    private Dish $dish;

    private Dish $otherDish;

    /** @var list<int> */
    private array $restaurantIds = [];

    /** @var list<int> */
    private array $dishIds = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->migrateAndSeedOnce();

        // Les fichiers ne doivent jamais toucher le disque réel pendant les
        // tests. Le disque `media` reste privé en production.
        Storage::fake('media');

        $this->owner = $this->trackAnalyticsUser(User::factory()->create([
            'role' => 'restaurant',
            'email' => 'photo-owner-'.Str::uuid().'@example.test',
        ]));

        $this->otherOwner = $this->trackAnalyticsUser(User::factory()->create([
            'role' => 'restaurant',
            'email' => 'photo-other-'.Str::uuid().'@example.test',
        ]));

        $this->admin = $this->trackAnalyticsUser(User::factory()->create([
            'role' => 'admin',
            'email' => 'photo-admin-'.Str::uuid().'@example.test',
        ]));

        $this->client = $this->trackAnalyticsUser(User::factory()->create([
            'role' => 'client',
            'email' => 'photo-client-'.Str::uuid().'@example.test',
        ]));

        $this->restaurant = $this->createRestaurant($this->owner, 'photo-chez-awa');
        $this->otherRestaurant = $this->createRestaurant($this->otherOwner, 'photo-chez-autre');

        $this->category = Category::factory()->create([
            'restaurant_id' => $this->restaurant->id,
            'name' => 'Plats photo',
        ]);

        $this->dish = Dish::factory()->create([
            'restaurant_id' => $this->restaurant->id,
            'category_id' => $this->category->id,
            'name' => 'Plat photo',
        ]);

        $otherCategory = Category::factory()->create([
            'restaurant_id' => $this->otherRestaurant->id,
            'name' => 'Plats autre',
        ]);

        $this->otherDish = Dish::factory()->create([
            'restaurant_id' => $this->otherRestaurant->id,
            'category_id' => $otherCategory->id,
            'name' => 'Plat autre',
        ]);

        $this->dishIds[] = $this->dish->id;
        $this->dishIds[] = $this->otherDish->id;
    }

    protected function tearDown(): void
    {
        DB::statement("SELECT set_config('nudutin.audit_prune', 'on', false)");

        try {
            if ($this->restaurantIds !== []) {
                DB::table('audit_events')
                    ->whereIn('subject_type', ['restaurant', 'dish'])
                    ->whereIn('subject_id', array_merge($this->restaurantIds, $this->dishIds))
                    ->delete();

                DB::table('media')
                    ->whereIn('model_id', array_merge($this->restaurantIds, $this->dishIds))
                    ->whereIn('model_type', [
                        (new Restaurant)->getMorphClass(),
                        (new Dish)->getMorphClass(),
                    ])
                    ->delete();
            }
        } finally {
            DB::statement("SELECT set_config('nudutin.audit_prune', 'off', false)");
        }

        $this->cleanUpAnalyticsFixtures();

        parent::tearDown();
    }

    public function test_restaurateur_uploads_and_replaces_cover_and_logo(): void
    {
        Sanctum::actingAs($this->owner);

        $cover = $this->postPhoto(
            '/api/v1/restaurant/profile/cover',
            UploadedFile::fake()->image('couverture.jpg', 3000, 2000),
        );

        $cover
            ->assertOk()
            ->assertJsonPath('restaurant.cover_image', fn ($url): bool => $this->isSignedMediaUrl($url));

        $coverUrl = (string) $cover->json('restaurant.cover_image');
        $coverMedia = $this->singleMedia($this->restaurant, 'cover');

        $this->assertSame('image/webp', $coverMedia->mime_type);
        $this->assertStringEndsWith('.webp', $coverMedia->file_name);
        $this->assertStringStartsWith('/api/v1/media/', (string) $this->restaurant->fresh()->cover_image);
        $this->assertStringContainsString('signature=', $coverUrl);

        // L'original de 3000 px est réencodé et borné à 2000 px de large.
        [$width, $height] = $this->storedImageSize($coverMedia);
        $this->assertSame(2000, $width);
        $this->assertSame(1333, $height);
        $this->assertSame('image/webp', $this->storedMimeType($coverMedia));

        // La fiche publique expose exactement l'URL signée.
        $this->getJson('/api/v1/restaurants/'.$this->restaurant->slug)
            ->assertOk()
            ->assertJsonPath('restaurant.cover_image', $coverUrl);

        $firstUuid = $coverMedia->uuid;
        $firstPath = $coverMedia->getPathRelativeToRoot();

        // Remplacement : nouveau média, nouvelle URL, ancien fichier supprimé.
        $replaced = $this->postPhoto(
            '/api/v1/restaurant/profile/cover',
            UploadedFile::fake()->image('nouvelle-couverture.png', 800, 600),
        );

        $replaced
            ->assertOk()
            ->assertJsonPath('restaurant.cover_image', fn ($url): bool => $this->isSignedMediaUrl($url));

        $replacementMedia = $this->singleMedia($this->restaurant, 'cover');

        $this->assertNotSame($firstUuid, $replacementMedia->uuid);
        $this->assertNotSame($coverUrl, (string) $replaced->json('restaurant.cover_image'));
        $this->assertFalse(Storage::disk('media')->exists($firstPath));
        // L'ancienne URL signée ne sert plus l'ancien fichier.
        $this->get($coverUrl)->assertNotFound();
        $this->assertSame(1, Media::where('model_type', (new Restaurant)->getMorphClass())
            ->where('model_id', $this->restaurant->id)
            ->where('collection_name', 'cover')
            ->count());

        $logo = $this->postPhoto(
            '/api/v1/restaurant/profile/logo',
            UploadedFile::fake()->image('logo.png', 800, 800),
        );

        $logo
            ->assertOk()
            ->assertJsonPath('restaurant.logo', fn ($url): bool => $this->isSignedMediaUrl($url));

        $logoMedia = $this->singleMedia($this->restaurant, 'logo');
        [$logoWidth, $logoHeight] = $this->storedImageSize($logoMedia);

        $this->assertSame(512, $logoWidth);
        $this->assertSame(512, $logoHeight);

        $this->assertAuditCount('restaurant_cover_uploaded', 2);
        $this->assertAuditCount('restaurant_logo_uploaded', 1);

        // Le changement de photo n'ajoute pas un second événement générique.
        $this->assertSame(0, AuditEvent::query()
            ->where('subject_type', 'restaurant')
            ->where('subject_id', $this->restaurant->id)
            ->where('type', 'restaurant_updated')
            ->count());
    }

    public function test_dish_photo_upload_replace_and_public_menu(): void
    {
        Sanctum::actingAs($this->owner);

        $upload = $this->postPhoto(
            '/api/v1/restaurant/dishes/'.$this->dish->id.'/image',
            UploadedFile::fake()->image('plat.jpg', 1200, 900),
        );

        $upload
            ->assertOk()
            ->assertJsonPath('dish.image', fn ($url): bool => $this->isSignedMediaUrl($url))
            ->assertJsonPath('dish.id', $this->dish->id);

        $firstUrl = (string) $upload->json('dish.image');
        $firstMedia = $this->singleMedia($this->dish, 'photo');

        $this->getJson('/api/v1/restaurants/'.$this->restaurant->slug.'/menu')
            ->assertOk()
            ->assertJsonPath('categories.0.dishes.0.image', $firstUrl);

        $replacement = $this->postPhoto(
            '/api/v1/restaurant/dishes/'.$this->dish->id.'/image',
            UploadedFile::fake()->image('plat-remplace.png', 600, 600),
        );

        $replacement->assertOk();

        $replacementUrl = (string) $replacement->json('dish.image');
        $replacementMedia = $this->singleMedia($this->dish, 'photo');

        $this->assertNotSame($firstUrl, $replacementUrl);
        $this->assertNotSame($firstMedia->uuid, $replacementMedia->uuid);
        $this->get($firstUrl)->assertNotFound();

        // L'URL signée sert le fichier réencodé, sans authentification, avec
        // le cache d'une heure et revalidation documenté pour les photos.
        $this->get($replacementUrl)
            ->assertOk()
            ->assertHeader('Content-Type', 'image/webp')
            ->assertHeader('Cache-Control', ApiCacheControl::PUBLIC_MEDIA_CACHE)
            ->assertHeader('X-Content-Type-Options', 'nosniff');

        $this->assertAuditCount('dish_photo_uploaded', 2);
    }

    public function test_deleting_photos_clears_the_public_contract_and_is_audited(): void
    {
        Sanctum::actingAs($this->owner);

        $coverResponse = $this->postPhoto(
            '/api/v1/restaurant/profile/cover',
            UploadedFile::fake()->image('couverture.jpg', 1200, 800),
        )->assertOk();

        $logoResponse = $this->postPhoto(
            '/api/v1/restaurant/profile/logo',
            UploadedFile::fake()->image('logo.png', 300, 300),
        )->assertOk();

        $dishResponse = $this->postPhoto(
            '/api/v1/restaurant/dishes/'.$this->dish->id.'/image',
            UploadedFile::fake()->image('plat.jpg', 600, 400),
        )->assertOk();

        $coverUrl = (string) $coverResponse->json('restaurant.cover_image');
        $logoUrl = (string) $logoResponse->json('restaurant.logo');
        $dishUrl = (string) $dishResponse->json('dish.image');

        $coverMedia = $this->singleMedia($this->restaurant, 'cover');
        $coverPath = $coverMedia->getPathRelativeToRoot();
        $logoMedia = $this->singleMedia($this->restaurant, 'logo');
        $logoPath = $logoMedia->getPathRelativeToRoot();
        $dishMedia = $this->singleMedia($this->dish, 'photo');
        $dishPath = $dishMedia->getPathRelativeToRoot();

        $this->deleteJson('/api/v1/restaurant/profile/cover')
            ->assertOk()
            ->assertJsonPath('restaurant.cover_image', null);

        $this->deleteJson('/api/v1/restaurant/profile/logo')
            ->assertOk()
            ->assertJsonPath('restaurant.logo', null);

        $this->deleteJson('/api/v1/restaurant/dishes/'.$this->dish->id.'/image')
            ->assertOk()
            ->assertJsonPath('dish.image', null);

        $this->assertFalse(Storage::disk('media')->exists($coverPath));
        $this->assertFalse(Storage::disk('media')->exists($logoPath));
        $this->assertFalse(Storage::disk('media')->exists($dishPath));

        // Les anciennes capacités signées sont révoquées.
        $this->get($coverUrl)->assertNotFound();
        $this->get($logoUrl)->assertNotFound();
        $this->get($dishUrl)->assertNotFound();

        $this->assertNull($this->restaurant->fresh()->cover_image);
        $this->assertNull($this->restaurant->fresh()->logo);
        $this->assertNull($this->dish->fresh()->image);

        $this->getJson('/api/v1/restaurants/'.$this->restaurant->slug)
            ->assertOk()
            ->assertJsonPath('restaurant.cover_image', null)
            ->assertJsonPath('restaurant.logo', null);

        $this->getJson('/api/v1/restaurants/'.$this->restaurant->slug.'/menu')
            ->assertOk()
            ->assertJsonPath('categories.0.dishes.0.image', null);

        $this->assertAuditCount('restaurant_cover_deleted', 1);
        $this->assertAuditCount('restaurant_logo_deleted', 1);
        $this->assertAuditCount('dish_photo_deleted', 1);

        // Une seconde suppression est idempotente et n'invente pas d'audit.
        $this->deleteJson('/api/v1/restaurant/profile/cover')
            ->assertOk()
            ->assertJsonPath('restaurant.cover_image', null);

        $this->assertAuditCount('restaurant_cover_deleted', 1);
    }

    public function test_a_restaurateur_cannot_touch_another_restaurants_photos(): void
    {
        Sanctum::actingAs($this->otherOwner);

        $otherPhoto = $this->postPhoto(
            '/api/v1/restaurant/dishes/'.$this->otherDish->id.'/image',
            UploadedFile::fake()->image('autre.jpg', 400, 300),
        );

        $otherPhoto->assertOk();
        $otherUrl = (string) $otherPhoto->json('dish.image');
        $otherMedia = $this->singleMedia($this->otherDish, 'photo');

        Sanctum::actingAs($this->owner);

        $this->postPhoto(
            '/api/v1/restaurant/dishes/'.$this->otherDish->id.'/image',
            UploadedFile::fake()->image('intrusion.jpg', 400, 300),
        )
            ->assertNotFound()
            ->assertJsonPath('error.code', 'DISH_NOT_FOUND');

        $this->deleteJson('/api/v1/restaurant/dishes/'.$this->otherDish->id.'/image')
            ->assertNotFound()
            ->assertJsonPath('error.code', 'DISH_NOT_FOUND');

        // Les photos de l'autre restaurant sont intactes et toujours servies.
        $this->assertSame(
            $otherUrl,
            MediaUrl::absolute($this->otherDish->fresh()->image),
        );
        $this->assertSame($otherMedia->uuid, $this->singleMedia($this->otherDish, 'photo')->uuid);
        $this->get($otherUrl)->assertOk();
    }

    public function test_photo_routes_require_an_authenticated_restaurateur(): void
    {
        $this->postPhoto(
            '/api/v1/restaurant/profile/cover',
            UploadedFile::fake()->image('couverture.jpg'),
        )
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'AUTH_UNAUTHENTICATED');

        $this->postPhoto(
            '/api/v1/restaurant/dishes/'.$this->dish->id.'/image',
            UploadedFile::fake()->image('plat.jpg'),
        )->assertUnauthorized();

        $this->deleteJson('/api/v1/restaurant/dishes/'.$this->dish->id.'/image')
            ->assertUnauthorized();

        Sanctum::actingAs($this->client);

        $this->postPhoto(
            '/api/v1/restaurant/profile/cover',
            UploadedFile::fake()->image('couverture.jpg'),
        )->assertForbidden();

        $this->deleteJson('/api/v1/restaurant/profile/cover')->assertForbidden();

        $this->postPhoto(
            '/api/v1/restaurant/dishes/'.$this->dish->id.'/image',
            UploadedFile::fake()->image('plat.jpg'),
        )->assertForbidden();

        $this->deleteJson('/api/v1/restaurant/dishes/'.$this->dish->id.'/image')
            ->assertForbidden();

        Sanctum::actingAs($this->admin);

        $this->postPhoto(
            '/api/v1/restaurant/profile/logo',
            UploadedFile::fake()->image('logo.png'),
        )->assertForbidden();

        $this->postPhoto(
            '/api/v1/restaurant/dishes/'.$this->dish->id.'/image',
            UploadedFile::fake()->image('plat.jpg'),
        )->assertForbidden();

        $this->assertNull($this->restaurant->fresh()->cover_image);
        $this->assertNull($this->restaurant->fresh()->logo);
        $this->assertNull($this->dish->fresh()->image);
        $this->assertAuditCount('restaurant_cover_uploaded', 0);
        $this->assertAuditCount('restaurant_logo_uploaded', 0);
        $this->assertAuditCount('dish_photo_uploaded', 0);
    }

    public function test_upload_rejects_interdicted_types_and_double_extensions(): void
    {
        Sanctum::actingAs($this->owner);

        $svg = UploadedFile::fake()->createWithContent(
            'logo.png',
            '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>',
        );

        $this->postPhoto('/api/v1/restaurant/profile/logo', $svg)
            ->assertStatus(415)
            ->assertJsonPath('error.code', 'UPLOAD_INVALID_MIME');

        $disguised = UploadedFile::fake()->createWithContent(
            'photo.jpg',
            'Ceci est un fichier texte, pas une image.',
        );

        $this->postPhoto('/api/v1/restaurant/profile/cover', $disguised)
            ->assertStatus(415)
            ->assertJsonPath('error.code', 'UPLOAD_INVALID_MIME');

        $this->postPhoto(
            '/api/v1/restaurant/profile/cover',
            UploadedFile::fake()->image('photo.php.jpg', 400, 300),
        )
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'VALIDATION_FAILED')
            ->assertJsonStructure(['error' => ['details' => ['photo']]]);

        // Symfony retire déjà les séparateurs de chemin du nom client ; le
        // nom restant ne doit pas pouvoir remonter par `..`.
        $this->postPhoto(
            '/api/v1/restaurant/profile/cover',
            UploadedFile::fake()->image('..photo.jpg', 400, 300),
        )
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'VALIDATION_FAILED');

        $this->assertNull($this->restaurant->fresh()->cover_image);
        $this->assertNull($this->restaurant->fresh()->logo);
        $this->assertSame(0, Media::where('model_id', $this->restaurant->id)->count());
    }

    public function test_upload_rejects_files_over_the_size_limit(): void
    {
        Sanctum::actingAs($this->owner);

        $tooLargeDish = UploadedFile::fake()->create(
            'plat.jpg',
            (int) ceil(self::DISH_MAX_BYTES / 1024) + 1,
            'image/jpeg',
        );

        $this->postPhoto(
            '/api/v1/restaurant/dishes/'.$this->dish->id.'/image',
            $tooLargeDish,
        )
            ->assertStatus(413)
            ->assertJsonPath('error.code', 'UPLOAD_FILE_TOO_LARGE');

        // 30 Mo dépasse le contrat de 25 Mo mais reste sous l'enveloppe PHP
        // (php-upload.ini, 64 Mo) : le refus doit rester un 413 du catalogue.
        $tooLargeCover = UploadedFile::fake()->create('couverture.jpg', 30 * 1024, 'image/jpeg');

        $this->postPhoto('/api/v1/restaurant/profile/cover', $tooLargeCover)
            ->assertStatus(413)
            ->assertJsonPath('error.code', 'UPLOAD_FILE_TOO_LARGE');

        $this->assertNull($this->dish->fresh()->image);
        $this->assertNull($this->restaurant->fresh()->cover_image);
        $this->assertSame(0, Media::where('model_id', $this->restaurant->id)->count());
        $this->assertSame(0, Media::where('model_id', $this->dish->id)->count());
    }

    public function test_reencoding_strips_metadata_and_applies_jpeg_orientation(): void
    {
        Sanctum::actingAs($this->owner);

        [$file] = $this->jpegWithMetadataAndOrientation(400, 200, 6);

        try {
            $this->postPhoto('/api/v1/restaurant/profile/cover', $file)->assertOk();
        } finally {
            @unlink($file->getPathname());
        }

        $media = $this->singleMedia($this->restaurant, 'cover');
        $bytes = Storage::disk('media')->get($media->getPathRelativeToRoot());

        $this->assertIsString($bytes);
        $this->assertStringNotContainsString('SECRET-METADATA-EXIF', $bytes);
        $this->assertSame('image/webp', $this->storedMimeType($media));

        // Orientation EXIF 6 : la photo portrait de téléphone est redressée.
        [$width, $height] = $this->storedImageSize($media);
        $this->assertSame(200, $width);
        $this->assertSame(400, $height);
    }

    public function test_media_route_requires_a_valid_permanent_signature(): void
    {
        Sanctum::actingAs($this->owner);

        $upload = $this->postPhoto(
            '/api/v1/restaurant/profile/cover',
            UploadedFile::fake()->image('couverture.jpg', 400, 300),
        );

        $url = (string) $upload->json('restaurant.cover_image');

        $this->get($url)
            ->assertOk()
            ->assertHeader('Cache-Control', ApiCacheControl::PUBLIC_MEDIA_CACHE);

        $unsigned = preg_replace('/[?&]signature=[^&]+/', '', $url);
        $this->assertIsString($unsigned);
        $this->get($unsigned)->assertNotFound();

        $this->get($url.'0')->assertNotFound();

        $media = $this->singleMedia($this->restaurant, 'cover');
        $wrongName = str_replace($media->file_name, 'autre-fichier.webp', $url);
        $this->get($wrongName)->assertNotFound();

        // Le nom publié ne reprend aucune donnée du nom client.
        $this->assertStringStartsWith('cover-', (string) $media->file_name);
        $this->assertStringEndsWith('.webp', (string) $media->file_name);
        $this->assertStringNotContainsString('couverture', (string) $media->file_name);
    }

    public function test_media_route_has_its_own_budget_and_returns_429(): void
    {
        config(['media.public_per_minute' => 2]);

        Sanctum::actingAs($this->owner);

        $upload = $this->postPhoto(
            '/api/v1/restaurant/profile/cover',
            UploadedFile::fake()->image('couverture.jpg', 400, 300),
        );
        $url = (string) $upload->json('restaurant.cover_image');

        // Le budget média est distinct du budget des lectures JSON : un menu
        // à cache froid ne peut pas affamer les autres lectures, et inversement.
        $this->get($url)
            ->assertOk()
            ->assertHeader('X-RateLimit-Limit', '2');

        for ($i = 0; $i < 299; $i++) {
            $this->getJson('/api/v1/restaurants?per_page=1')->assertOk();
        }

        $this->get($url)->assertOk();

        $this->get($url)
            ->assertStatus(429)
            ->assertJsonPath('error.code', 'RATE_LIMITED')
            ->assertHeader('X-RateLimit-Limit', '2')
            ->assertHeader('X-RateLimit-Remaining', '0')
            ->assertHeader('Retry-After');
    }

    public function test_media_not_referenced_by_the_public_column_is_revoked(): void
    {
        Sanctum::actingAs($this->owner);

        $upload = $this->postPhoto(
            '/api/v1/restaurant/profile/cover',
            UploadedFile::fake()->image('reference.jpg', 400, 300),
        );
        $referenceUrl = (string) $upload->json('restaurant.cover_image');

        // Simule une ligne média survivante après un remplacement : elle est
        // en collection publique, mais aucune colonne ne la référence.
        $processed = app(ImageSanitizer::class)->sanitize(
            UploadedFile::fake()->image('fantome.jpg', 200, 150),
            PhotoKind::RestaurantCover,
        );

        try {
            $ghost = $this->restaurant->addMedia($processed->path)
                ->usingFileName($processed->fileName)
                ->toMediaCollection('cover_staging');
            $ghost->collection_name = 'cover';
            $ghost->save();
        } finally {
            @unlink($processed->path);
        }

        $ghostUrl = MediaUrl::absolute(MediaUrl::relative($ghost));

        $this->get($ghostUrl)->assertNotFound();
        $this->get($referenceUrl)->assertOk();
    }

    public function test_soft_deleted_parents_do_not_serve_their_photos(): void
    {
        Sanctum::actingAs($this->owner);

        $cover = $this->postPhoto(
            '/api/v1/restaurant/profile/cover',
            UploadedFile::fake()->image('couverture.jpg', 400, 300),
        );
        $dishPhoto = $this->postPhoto(
            '/api/v1/restaurant/dishes/'.$this->dish->id.'/image',
            UploadedFile::fake()->image('plat.jpg', 400, 300),
        );

        $coverUrl = (string) $cover->json('restaurant.cover_image');
        $dishUrl = (string) $dishPhoto->json('dish.image');

        $this->get($coverUrl)->assertOk();
        $this->get($dishUrl)->assertOk();

        $this->restaurant->delete();
        $this->get($coverUrl)->assertNotFound();

        $this->dish->delete();
        $this->get($dishUrl)->assertNotFound();
    }

    public function test_force_deleting_restaurant_purges_dish_photos(): void
    {
        Sanctum::actingAs($this->owner);

        $this->postPhoto(
            '/api/v1/restaurant/dishes/'.$this->dish->id.'/image',
            UploadedFile::fake()->image('plat.jpg', 400, 300),
        )->assertOk();

        $media = $this->singleMedia($this->dish, 'photo');
        $path = $media->getPathRelativeToRoot();
        $this->assertTrue(Storage::disk('media')->exists($path));

        // La cascade SQL ne déclenche pas les événements Eloquent du plat :
        // la fiche doit purger explicitement ses photos avant de disparaître.
        $this->restaurant->forceDelete();

        $this->assertFalse(Storage::disk('media')->exists($path));
        $this->assertSame(0, Media::where('model_id', $this->dish->id)->count());
        $this->assertDatabaseMissing('dishes', ['id' => $this->dish->id]);
    }

    public function test_upload_rejects_images_over_the_pixel_limit(): void
    {
        Sanctum::actingAs($this->owner);

        // 5500 x 5500 = 30,25 Mpx, au-dessus du plafond de 20 Mpx.
        $this->postPhoto(
            '/api/v1/restaurant/profile/cover',
            UploadedFile::fake()->image('huge.jpg', 5500, 5500),
        )
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'VALIDATION_FAILED')
            ->assertJsonStructure(['error' => ['details' => ['photo']]]);

        $this->assertNull($this->restaurant->fresh()->cover_image);
        $this->assertSame(0, Media::where('model_id', $this->restaurant->id)->count());
    }

    public function test_storage_failure_returns_upload_failed(): void
    {
        Sanctum::actingAs($this->owner);

        $blocker = storage_path('app/private/nudf-media-blocker-'.Str::uuid());
        @mkdir(dirname($blocker), 0755, true);
        $this->assertNotFalse(file_put_contents($blocker, 'bloque le disque media'));
        $previousRoot = config('filesystems.disks.media.root');
        config(['filesystems.disks.media.root' => $blocker]);
        Storage::forgetDisk('media');

        try {
            $this->postPhoto(
                '/api/v1/restaurant/profile/cover',
                UploadedFile::fake()->image('couverture.jpg', 400, 300),
            )
                ->assertStatus(502)
                ->assertJsonPath('error.code', 'UPLOAD_FAILED');
        } finally {
            config(['filesystems.disks.media.root' => $previousRoot]);
            Storage::forgetDisk('media');
            @unlink($blocker);
            Storage::fake('media');
        }

        $this->assertNull($this->restaurant->fresh()->cover_image);
    }

    public function test_replacement_keeps_previous_photo_when_the_column_save_fails(): void
    {
        Sanctum::actingAs($this->owner);

        $first = $this->postPhoto(
            '/api/v1/restaurant/profile/cover',
            UploadedFile::fake()->image('premiere.jpg', 400, 300),
        )->assertOk();

        $oldUrl = (string) $first->json('restaurant.cover_image');
        $oldMedia = $this->singleMedia($this->restaurant, 'cover');
        $oldPath = $oldMedia->getPathRelativeToRoot();

        $fail = true;
        Restaurant::saving(function (Restaurant $restaurant) use (&$fail): void {
            if ($fail && $restaurant->isDirty('cover_image')) {
                throw new \RuntimeException('panne de sauvegarde simulée');
            }
        });

        try {
            $this->postPhoto(
                '/api/v1/restaurant/profile/cover',
                UploadedFile::fake()->image('deuxieme.jpg', 400, 300),
            )
                ->assertStatus(502)
                ->assertJsonPath('error.code', 'UPLOAD_FAILED');
        } finally {
            $fail = false;
        }

        $this->assertSame(
            $oldUrl,
            MediaUrl::absolute($this->restaurant->fresh()->cover_image),
        );
        $media = $this->singleMedia($this->restaurant, 'cover');
        $this->assertSame($oldMedia->uuid, $media->uuid);
        $this->assertTrue(Storage::disk('media')->exists($oldPath));
        $this->assertSame(1, Media::where('model_id', $this->restaurant->id)
            ->where('collection_name', 'cover')
            ->count());
        $this->assertSame(0, Media::where('model_id', $this->restaurant->id)
            ->where('collection_name', 'cover_staging')
            ->count());
    }

    public function test_upload_rejects_when_the_restaurant_storage_quota_is_reached(): void
    {
        $previousQuota = config('media.max_bytes_per_restaurant');
        config(['media.max_bytes_per_restaurant' => 1]);

        try {
            Sanctum::actingAs($this->owner);

            $this->postPhoto(
                '/api/v1/restaurant/profile/cover',
                UploadedFile::fake()->image('couverture.jpg', 400, 300),
            )
                ->assertStatus(422)
                ->assertJsonPath('error.code', 'VALIDATION_FAILED')
                ->assertJsonStructure(['error' => ['details' => ['photo']]]);
        } finally {
            config(['media.max_bytes_per_restaurant' => $previousQuota]);
        }

        $this->assertNull($this->restaurant->fresh()->cover_image);
        $this->assertSame(0, Media::where('model_id', $this->restaurant->id)->count());
    }

    public function test_audit_payload_does_not_store_signed_url_or_original_name(): void
    {
        Sanctum::actingAs($this->owner);

        $this->postPhoto(
            '/api/v1/restaurant/profile/cover',
            UploadedFile::fake()->image('couverture-secrete.jpg', 400, 300),
        )->assertOk();

        $event = AuditEvent::query()
            ->where('type', 'restaurant_cover_uploaded')
            ->where('subject_type', 'restaurant')
            ->where('subject_id', $this->restaurant->id)
            ->latest('id')
            ->first();

        $this->assertInstanceOf(AuditEvent::class, $event);
        $this->assertIsArray($event->after);

        $payload = json_encode($event->after);
        $this->assertIsString($payload);
        $this->assertStringNotContainsString('signature', $payload);
        $this->assertStringNotContainsString('couverture-secrete', $payload);
        $this->assertArrayHasKey('media_uuid', $event->after);
    }

    public function test_upload_accepts_an_image_at_the_pixel_limit(): void
    {
        Sanctum::actingAs($this->owner);

        // 5000 x 4000 = 20 Mpx, exactement la borne du garde-fou.
        $this->postPhoto(
            '/api/v1/restaurant/profile/logo',
            UploadedFile::fake()->image('limite.jpg', 5000, 4000),
        )->assertOk();

        $media = $this->singleMedia($this->restaurant, 'logo');
        [$width, $height] = $this->storedImageSize($media);

        $this->assertSame(512, $width);
        $this->assertSame(410, $height);
    }

    public function test_private_storage_is_not_served_without_a_signature(): void
    {
        // Le disque local ne sert plus de route /storage : les médias sont
        // uniquement accessibles par la route signée.
        $this->get('/storage/media/photo.webp')->assertNotFound();
    }

    public function test_media_resign_command_updates_urls_after_app_key_rotation(): void
    {
        $originalKey = config('app.key');
        $this->assertIsString($originalKey);

        try {
            config(['app.key' => 'base64:'.base64_encode(str_repeat('a', 32))]);

            Sanctum::actingAs($this->owner);

            $upload = $this->postPhoto(
                '/api/v1/restaurant/profile/cover',
                UploadedFile::fake()->image('rotation.jpg', 400, 300),
            )->assertOk();

            $oldUrl = (string) $upload->json('restaurant.cover_image');
            $this->get($oldUrl)->assertOk();

            config(['app.key' => 'base64:'.base64_encode(str_repeat('b', 32))]);
            $this->get($oldUrl)->assertNotFound();

            $this->artisan('media:resign')->assertSuccessful();

            $newUrl = MediaUrl::absolute($this->restaurant->fresh()->cover_image);

            $this->assertIsString($newUrl);
            $this->assertNotSame($oldUrl, $newUrl);
            $this->get($newUrl)->assertOk();
        } finally {
            config(['app.key' => $originalKey]);
        }
    }

    public function test_media_prune_command_removes_old_staging_media(): void
    {
        Sanctum::actingAs($this->owner);

        $processed = app(ImageSanitizer::class)->sanitize(
            UploadedFile::fake()->image('brouillon.jpg', 200, 150),
            PhotoKind::RestaurantCover,
        );

        try {
            $media = $this->restaurant->addMedia($processed->path)
                ->usingFileName($processed->fileName)
                ->toMediaCollection('cover_staging');
        } finally {
            @unlink($processed->path);
        }

        $path = $media->getPathRelativeToRoot();
        $this->assertTrue(Storage::disk('media')->exists($path));

        DB::table('media')->where('id', $media->id)->update([
            'created_at' => now()->subDays(2),
        ]);

        $this->artisan('media:prune')->assertSuccessful();

        $this->assertFalse(Storage::disk('media')->exists($path));
        $this->assertSame(0, Media::where('id', $media->id)->count());
    }

    public function test_upload_rejects_a_content_length_above_the_php_envelope(): void
    {
        Sanctum::actingAs($this->owner);

        $this->withServerVariables(['CONTENT_LENGTH' => 70 * 1024 * 1024])
            ->post('/api/v1/restaurant/profile/cover', [
                'photo' => UploadedFile::fake()->image('couverture.jpg', 400, 300),
            ], ['Accept' => 'application/json'])
            ->assertStatus(413)
            ->assertJsonPath('error.code', 'UPLOAD_FILE_TOO_LARGE');
    }

    public function test_profile_update_rejects_photo_fields(): void
    {
        Sanctum::actingAs($this->owner);

        $this->putJson('/api/v1/restaurant/profile', [
            'cover_image' => 'https://evil.example/cover.jpg',
        ])
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'VALIDATION_FAILED')
            ->assertJsonStructure(['error' => ['details' => ['cover_image']]]);

        $this->putJson('/api/v1/restaurant/profile', [
            'logo' => 'https://evil.example/logo.svg',
        ])
            ->assertStatus(422)
            ->assertJsonPath('error.code', 'VALIDATION_FAILED')
            ->assertJsonStructure(['error' => ['details' => ['logo']]]);

        $this->assertNull($this->restaurant->fresh()->cover_image);
        $this->assertNull($this->restaurant->fresh()->logo);
    }

    private function postPhoto(string $path, UploadedFile $file): TestResponse
    {
        return $this->post($path, ['photo' => $file], ['Accept' => 'application/json']);
    }

    private function isSignedMediaUrl(mixed $url): bool
    {
        return is_string($url)
            && str_contains($url, '/api/v1/media/')
            && str_contains($url, 'signature=');
    }

    private function singleMedia(Restaurant|Dish $model, string $collection): Media
    {
        // `getFirstMedia` sert la relation déjà chargée : après un
        // remplacement, il faut relire le modèle pour ne pas relire l'ancien
        // média en cache.
        $model->refresh();
        $media = $model->getFirstMedia($collection);
        $this->assertInstanceOf(Media::class, $media);

        return $media;
    }

    /**
     * @return array{0: int, 1: int}
     */
    private function storedImageSize(Media $media): array
    {
        $bytes = Storage::disk('media')->get($media->getPathRelativeToRoot());
        $this->assertIsString($bytes);

        $size = getimagesizefromstring($bytes);
        $this->assertIsArray($size);

        return [(int) $size[0], (int) $size[1]];
    }

    private function storedMimeType(Media $media): string
    {
        $bytes = Storage::disk('media')->get($media->getPathRelativeToRoot());
        $this->assertIsString($bytes);

        $finfo = new \finfo(FILEINFO_MIME_TYPE);

        return (string) $finfo->buffer($bytes);
    }

    private function assertAuditCount(string $type, int $expected): void
    {
        $query = AuditEvent::query()
            ->where('type', $type)
            ->where(function ($query): void {
                $query->where(function ($query): void {
                    $query->where('subject_type', 'restaurant')
                        ->whereIn('subject_id', $this->restaurantIds);
                })->orWhere(function ($query): void {
                    $query->where('subject_type', 'dish')
                        ->whereIn('subject_id', $this->dishIds);
                });
            });

        if ($expected === 0) {
            $this->assertSame(0, $query->count(), 'Aucun événement '.$type.' attendu.');

            return;
        }

        $this->assertSame($expected, $query->count(), 'Nombre d\'événements '.$type.' inattendu.');
    }

    private function createRestaurant(User $owner, string $slugPrefix): Restaurant
    {
        $restaurant = $this->trackAnalyticsRestaurant(Restaurant::factory()->create([
            'owner_id' => $owner->id,
            'slug' => Str::slug($slugPrefix.'-'.Str::random(8)),
            'city' => 'Ville-'.Str::lower(Str::random(8)),
            'onboarding_status' => 'approved',
            'is_active' => true,
        ]));

        $this->restaurantIds[] = $restaurant->id;

        return $restaurant;
    }

    /**
     * Construit un JPEG avec un commentaire EXIF lisible et une orientation.
     *
     * @return array{0: UploadedFile}
     */
    private function jpegWithMetadataAndOrientation(int $width, int $height, int $orientation): array
    {
        $path = tempnam(sys_get_temp_dir(), 'nudf-test-jpeg-');
        $this->assertIsString($path);

        $image = imagecreatetruecolor($width, $height);
        $this->assertNotFalse($image);
        imagefill($image, 0, 0, imagecolorallocate($image, 200, 30, 30));
        imagejpeg($image, $path, 90);
        imagedestroy($image);

        $bytes = (string) file_get_contents($path);
        @unlink($path);

        $tiff = "II\x2A\x00\x08\x00\x00\x00"
            ."\x01\x00"
            ."\x12\x01\x03\x00\x01\x00\x00\x00"
            .pack('v', $orientation)."\x00\x00"
            ."\x00\x00\x00\x00";

        $exifPayload = "Exif\x00\x00".$tiff;
        $exif = "\xFF\xE1".pack('n', 2 + strlen($exifPayload)).$exifPayload;

        $comment = "\xFF\xFE".pack('n', 2 + strlen('SECRET-METADATA-EXIF')).'SECRET-METADATA-EXIF';

        $withMetadata = substr($bytes, 0, 2).$exif.$comment.substr($bytes, 2);
        $uploadPath = tempnam(sys_get_temp_dir(), 'nudf-test-upload-');
        $this->assertIsString($uploadPath);
        file_put_contents($uploadPath, $withMetadata);

        $file = new UploadedFile(
            $uploadPath,
            'portrait.jpg',
            'image/jpeg',
            null,
            true,
        );

        return [$file];
    }
}
