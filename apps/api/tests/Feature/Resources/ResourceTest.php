<?php

declare(strict_types=1);

namespace Tests\Feature\Resources;

use App\Models\User;
use App\Models\Restaurant;
use App\Http\Resources\UserResource;
use App\Http\Resources\RestaurantResource;
use App\Http\Resources\PaymentGatewayResource;
use App\Models\PaymentGateway;
use Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

class ResourceTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_resource_does_not_expose_password()
    {
        $user = User::factory()->create([
            'password' => 'secret123'
        ]);

        $resource = new UserResource($user);
        $data = $resource->toArray(request());

        $this->assertArrayNotHasKey('password', $data);
        $this->assertArrayNotHasKey('remember_token', $data);
    }

    public function test_payment_gateway_resource_is_strict()
    {
        $user = User::factory()->create();
        $restaurant = Restaurant::factory()->create(['owner_id' => $user->id]);
        $gateway = PaymentGateway::factory()->create([
            'restaurant_id' => $restaurant->id,
            'public_key' => 'pub_123',
            'secret_key' => 'sec_123'
        ]);

        $resource = new PaymentGatewayResource($gateway);
        $data = $resource->toArray(request());

        $this->assertArrayNotHasKey('public_key', $data);
        $this->assertArrayNotHasKey('secret_key', $data);
        $this->assertEquals('fedapay', $data['provider']);
    }

    public function test_restaurant_resource_location_format()
    {
        $user = User::factory()->create();
        $restaurant = Restaurant::factory()->create([
            'owner_id' => $user->id,
            'location' => ['lat' => 6.36, 'lng' => 2.43],
        ]);

        $resource = new RestaurantResource($restaurant);
        $data = $resource->toArray(request());

        $this->assertIsArray($data['location']);
        $this->assertEquals(6.36, $data['location']['lat']);
        $this->assertEquals(2.43, $data['location']['lng']);
    }

    public function test_resources_do_not_trigger_n_plus_one()
    {
        $user = User::factory()->create();
        $restaurant = Restaurant::factory()->create(['owner_id' => $user->id]);

        DB::enableQueryLog();

        // On crée la ressource sans charger la relation 'owner'
        $resource = new RestaurantResource($restaurant);
        $data = $resource->toArray(request());

        $queries = DB::getQueryLog();

        // On vérifie qu'aucune requête SQL supplémentaire n'a été déclenchée
        // pour charger la relation 'owner' ou 'categories'
        $this->assertCount(0, $queries, 'The Resource triggered unexpected SQL queries (N+1 detected).');

        // Note: On ne vérifie pas la présence de la clé 'owner' dans $data car
        // Laravel Resources conservent la clé avec une instance de MissingValue.
    }
}
