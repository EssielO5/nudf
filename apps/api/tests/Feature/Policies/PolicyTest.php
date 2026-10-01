<?php

declare(strict_types=1);

namespace Tests\Feature\Policies;

use App\Models\User;
use App\Models\Restaurant;
use App\Models\Category;
use App\Models\Dish;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Review;
use App\Models\Favorite;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Subscription;
use App\Models\PaymentGateway;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use Spatie\Permission\Models\Role;

class PolicyTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;
    protected User $ownerA;
    protected User $ownerB;
    protected User $clientA;
    protected User $clientB;
    protected Restaurant $restaurantA;
    protected Restaurant $restaurantB;

    protected function setUp(): void
    {
        parent::setUp();

        // Setup Roles
        Role::create(['name' => 'admin']);
        Role::create(['name' => 'restaurant']);
        Role::create(['name' => 'client']);

        // Setup Users
        $this->admin = User::factory()->create();
        $this->admin->assignRole('admin');

        $this->ownerA = User::factory()->create();
        $this->ownerA->assignRole('restaurant');

        $this->ownerB = User::factory()->create();
        $this->ownerB->assignRole('restaurant');

        $this->clientA = User::factory()->create();
        $this->clientA->assignRole('client');

        $this->clientB = User::factory()->create();
        $this->clientB->assignRole('client');

        // Setup Restaurants
        $this->restaurantA = Restaurant::factory()->create(['owner_id' => $this->ownerA->id]);
        $this->restaurantB = Restaurant::factory()->create(['owner_id' => $this->ownerB->id]);
    }

    /**
     * --------------------------------------------------------------------------
     * RESTAURANT POLICY
     * --------------------------------------------------------------------------
     */

    public function test_restaurant_owner_can_update_their_restaurant()
    {
        $this->actingAs($this->ownerA);
        $this->assertTrue(\Illuminate\Support\Facades\Gate::allows('update', $this->restaurantA));
    }

    public function test_restaurant_owner_cannot_update_others_restaurant()
    {
        $this->actingAs($this->ownerA);
        $this->assertFalse(\Illuminate\Support\Facades\Gate::allows('update', $this->restaurantB));
    }

    public function test_admin_can_update_any_restaurant()
    {
        $this->actingAs($this->admin);
        $this->assertTrue(\Illuminate\Support\Facades\Gate::allows('update', $this->restaurantA));
        $this->assertTrue(\Illuminate\Support\Facades\Gate::allows('update', $this->restaurantB));
    }

    /**
     * --------------------------------------------------------------------------
     * CATEGORY & DISH POLICY (Nested Ownership)
     * --------------------------------------------------------------------------
     */

    public function test_restaurant_owner_can_manage_their_categories()
    {
        $category = Category::factory()->create(['restaurant_id' => $this->restaurantA->id]);

        $this->actingAs($this->ownerA);
        $this->assertTrue(\Illuminate\Support\Facades\Gate::allows('update', $category));
        $this->assertTrue(\Illuminate\Support\Facades\Gate::allows('delete', $category));
    }

    public function test_restaurant_owner_cannot_manage_others_categories()
    {
        $categoryB = Category::factory()->create(['restaurant_id' => $this->restaurantB->id]);

        $this->actingAs($this->ownerA);
        $this->assertFalse(\Illuminate\Support\Facades\Gate::allows('update', $categoryB));
    }

    public function test_restaurant_owner_can_manage_their_dishes()
    {
        $dish = Dish::factory()->create(['restaurant_id' => $this->restaurantA->id]);

        $this->actingAs($this->ownerA);
        $this->assertTrue(\Illuminate\Support\Facades\Gate::allows('update', $dish));
    }

    public function test_restaurant_owner_cannot_manage_others_dishes()
    {
        $dishB = Dish::factory()->create(['restaurant_id' => $this->restaurantB->id]);

        $this->actingAs($this->ownerA);
        $this->assertFalse(\Illuminate\Support\Facades\Gate::allows('update', $dishB));
    }

    /**
     * --------------------------------------------------------------------------
     * ORDER POLICY (The most sensitive)
     * --------------------------------------------------------------------------
     */

    public function test_client_can_view_their_own_order()
    {
        $order = Order::factory()->create(['client_id' => $this->clientA->id]);

        $this->actingAs($this->clientA);
        $this->assertTrue(\Illuminate\Support\Facades\Gate::allows('view', $order));
    }

    public function test_client_cannot_view_others_order()
    {
        $orderB = Order::factory()->create(['client_id' => $this->clientB->id]);

        $this->actingAs($this->clientA);
        $this->assertFalse(\Illuminate\Support\Facades\Gate::allows('view', $orderB));
    }

    public function test_restaurant_can_view_their_own_orders()
    {
        $order = Order::factory()->create(['restaurant_id' => $this->restaurantA->id]);

        $this->actingAs($this->ownerA);
        $this->assertTrue(\Illuminate\Support\Facades\Gate::allows('view', $order));
    }

    public function test_restaurant_cannot_view_others_orders()
    {
        $orderB = Order::factory()->create(['restaurant_id' => $this->restaurantB->id]);

        $this->actingAs($this->ownerA);
        $this->assertFalse(\Illuminate\Support\Facades\Gate::allows('view', $orderB));
    }

    public function test_orders_cannot_be_deleted_by_users()
    {
        $order = Order::factory()->create(['client_id' => $this->clientA->id]);

        $this->actingAs($this->clientA);
        $this->assertFalse(\Illuminate\Support\Facades\Gate::allows('delete', $order));

        $this->actingAs($this->ownerA); // Assuming order belongs to resto A
        $this->assertFalse(\Illuminate\Support\Facades\Gate::allows('delete', $order));
    }

    /**
     * --------------------------------------------------------------------------
     * REVIEW & FAVORITE POLICY
     * --------------------------------------------------------------------------
     */

    public function test_client_can_manage_their_own_review()
    {
        $review = Review::factory()->create(['client_id' => $this->clientA->id]);

        $this->actingAs($this->clientA);
        $this->assertTrue(\Illuminate\Support\Facades\Gate::allows('update', $review));
        $this->assertTrue(\Illuminate\Support\Facades\Gate::allows('delete', $review));
    }

    public function test_client_cannot_manage_others_review()
    {
        $reviewB = Review::factory()->create(['client_id' => $this->clientB->id]);

        $this->actingAs($this->clientA);
        $this->assertFalse(\Illuminate\Support\Facades\Gate::allows('update', $reviewB));
    }

    public function test_client_can_manage_their_own_favorites()
    {
        $fav = Favorite::factory()->create(['client_id' => $this->clientA->id]);

        $this->actingAs($this->clientA);
        $this->assertTrue(\Illuminate\Support\Facades\Gate::allows('delete', $fav));
    }

    public function test_client_cannot_manage_others_favorites()
    {
        $favB = Favorite::factory()->create(['client_id' => $this->clientB->id]);

        $this->actingAs($this->clientA);
        $this->assertFalse(\Illuminate\Support\Facades\Gate::allows('delete', $favB));
    }

    /**
     * --------------------------------------------------------------------------
     * CONVERSATION & MESSAGE POLICY (Privacy)
     * --------------------------------------------------------------------------
     */

    public function test_conversation_access_restricted_to_participants()
    {
        $conv = Conversation::factory()->create([
            'client_id' => $this->clientA->id,
            'restaurant_id' => $this->restaurantA->id
        ]);

        $this->actingAs($this->clientA);
        $this->assertTrue(\Illuminate\Support\Facades\Gate::allows('view', $conv));

        $this->actingAs($this->ownerA);
        $this->assertTrue(\Illuminate\Support\Facades\Gate::allows('view', $conv));

        $this->actingAs($this->clientB);
        $this->assertFalse(\Illuminate\Support\Facades\Gate::allows('view', $conv));
    }

    public function test_message_access_restricted_to_participants()
    {
        $conv = Conversation::factory()->create([
            'client_id' => $this->clientA->id,
            'restaurant_id' => $this->restaurantA->id
        ]);
        $msg = Message::factory()->create(['conversation_id' => $conv->id]);

        $this->actingAs($this->clientA);
        $this->assertTrue(\Illuminate\Support\Facades\Gate::allows('view', $msg));

        $this->actingAs($this->clientB);
        $this->assertFalse(\Illuminate\Support\Facades\Gate::allows('view', $msg));
    }

    /**
     * --------------------------------------------------------------------------
     * SUBSCRIPTION & PAYMENTGATEWAY POLICY
     * --------------------------------------------------------------------------
     */

    public function test_owner_can_manage_their_payment_gateway()
    {
        $gw = PaymentGateway::factory()->create(['restaurant_id' => $this->restaurantA->id]);

        $this->actingAs($this->ownerA);
        $this->assertTrue(\Illuminate\Support\Facades\Gate::allows('update', $gw));
    }

    public function test_owner_cannot_manage_others_payment_gateway()
    {
        $gwB = PaymentGateway::factory()->create(['restaurant_id' => $this->restaurantB->id]);

        $this->actingAs($this->ownerA);
        $this->assertFalse(\Illuminate\Support\Facades\Gate::allows('update', $gwB));
    }
}
