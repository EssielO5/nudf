<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * CSRF rÃ©el sur les envois multipart (#71, suivi de #63).
 *
 * `ValidateCsrfToken` est neutralisÃ© quand l'environnement vaut `testing` :
 * les autres tests ne prouvent donc jamais un 419. Ici l'environnement est
 * basculÃ© hors `testing` pour exercer le vrai middleware sur un upload
 * authentifiÃ© par cookie (requÃªte stateful) sans jeton.
 */
class MultipartCsrfTest extends TestCase
{
    public function test_a_stateful_multipart_upload_without_csrf_token_is_refused(): void
    {
        $user = User::factory()->make([
            'id' => 999_999_001,
            'role' => 'restaurant',
            'email' => 'csrf-'.Str::uuid().'@example.test',
        ]);

        Sanctum::actingAs($user);

        $this->app['env'] = 'local';

        $response = $this->withHeaders([
            'Origin' => 'http://localhost:3000',
            'Referer' => 'http://localhost:3000/fr/restaurateur',
            'Accept' => 'application/json',
        ])->post(
            '/api/v1/restaurant/profile/logo',
            ['image' => UploadedFile::fake()->image('logo.png', 200, 200)],
        );

        $response->assertStatus(419);
    }

    public function test_the_guard_is_off_under_the_testing_environment(): void
    {
        // Contre-épreuve : la même requête n'est pas refusée par le CSRF sous
        // `testing`, ce qui justifie la bascule d'environnement ci-dessus.
        Sanctum::actingAs(User::factory()->make([
            'id' => 999_999_002,
            'role' => 'restaurant',
            'email' => 'csrf-'.Str::uuid().'@example.test',
        ]));

        $response = $this->withHeaders([
            'Origin' => 'http://localhost:3000',
            'Accept' => 'application/json',
        ])->post(
            '/api/v1/restaurant/profile/logo',
            ['image' => UploadedFile::fake()->image('logo.png', 200, 200)],
        );

        $this->assertNotSame(419, $response->getStatusCode());
    }
}
