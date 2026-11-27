<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Restaurant;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Concerns\CleansAnalyticsFixtures;
use Tests\Concerns\SeedsTestDatabase;
use Tests\TestCase;

/**
 * Rétention des PII des commandes invitées (ADR-028, revue #72).
 *
 * La commande reste une pièce comptable, mais le nom, le téléphone, l'adresse
 * et la note disparaissent après la rétention. Une commande récente et une
 * commande liée à un compte ne sont jamais touchées.
 */
class OrderAnonymizeTest extends TestCase
{
    use CleansAnalyticsFixtures;
    use SeedsTestDatabase;

    private Restaurant $restaurant;

    protected function setUp(): void
    {
        parent::setUp();

        $this->migrateAndSeedOnce();

        $owner = $this->trackAnalyticsUser(User::factory()->create([
            'role' => 'restaurant',
            'email' => 'anonymize-owner-'.Str::uuid().'@example.test',
        ]));

        $this->restaurant = $this->trackAnalyticsRestaurant(
            Restaurant::factory()->create([
                'owner_id' => $owner->id,
                'onboarding_status' => 'approved',
                'is_active' => true,
                'is_verified' => true,
            ]),
        );
    }

    protected function tearDown(): void
    {
        $this->cleanUpAnalyticsFixtures();

        parent::tearDown();
    }

    public function test_old_guest_orders_are_anonymised_but_recent_and_client_orders_are_kept(): void
    {
        $old = $this->guestOrder(now()->subDays(400));
        $old->forceFill(['cancellation_reason' => 'Annulée par le client.'])->saveQuietly();
        $old->statusEvents()->create([
            'action' => 'cancelled',
            'from_status' => 'pending',
            'to_status' => 'cancelled',
            'actor_type' => 'client',
            'reason' => 'Je pars en voyage et je ne peux plus retirer.',
        ]);

        $recent = $this->guestOrder(now()->subDays(30));
        $recent->forceFill(['cancellation_reason' => 'Motif récent.'])->saveQuietly();
        $recent->statusEvents()->create([
            'action' => 'cancelled',
            'from_status' => 'pending',
            'to_status' => 'cancelled',
            'actor_type' => 'client',
            'reason' => 'Motif récent conservé.',
        ]);

        $client = $this->trackAnalyticsUser(User::factory()->create([
            'role' => 'client',
            'email' => 'anonymize-client-'.Str::uuid().'@example.test',
        ]));
        $clientOrder = Order::factory()->create([
            'restaurant_id' => $this->restaurant->id,
            'client_id' => $client->id,
            'created_at' => now()->subDays(400),
            'fulfillment_type' => 'pickup',
            'delivery_address' => null,
            'customer_name' => 'Client Connu',
            'delivery_phone' => '+2290199999999',
            'delivery_notes' => 'Note client.',
        ]);

        $this->artisan('orders:anonymize')->assertSuccessful();

        $old->refresh();
        $this->assertNull($old->customer_name);
        $this->assertNull($old->delivery_phone);
        $this->assertNull($old->delivery_address);
        $this->assertNull($old->delivery_notes);
        $this->assertNull($old->cancellation_reason);
        $this->assertNotNull($old->reference);
        $this->assertNull(
            DB::table('order_status_events')
                ->where('order_id', $old->id)
                ->value('reason'),
        );

        $recent->refresh();
        $this->assertSame('Commande invitée', $recent->customer_name);
        $this->assertSame('+2290111111111', $recent->delivery_phone);
        $this->assertSame('Motif récent.', $recent->cancellation_reason);
        $this->assertSame(
            'Motif récent conservé.',
            DB::table('order_status_events')
                ->where('order_id', $recent->id)
                ->value('reason'),
        );

        $clientOrder->refresh();
        $this->assertSame('Client Connu', $clientOrder->customer_name);
        $this->assertSame('+2290199999999', $clientOrder->delivery_phone);
    }

    public function test_soft_deleted_guest_orders_are_anonymised_too(): void
    {
        $deleted = $this->guestOrder(now()->subDays(400));
        $deleted->delete();

        $this->artisan('orders:anonymize')->assertSuccessful();

        $fresh = Order::withTrashed()->findOrFail($deleted->id);

        $this->assertNull($fresh->customer_name);
        $this->assertNull($fresh->delivery_phone);
        $this->assertNull($fresh->delivery_address);
        $this->assertNull($fresh->delivery_notes);
        $this->assertNotNull($fresh->deleted_at);
    }

    private function guestOrder(\DateTimeInterface $createdAt): Order
    {
        return Order::factory()->create([
            'restaurant_id' => $this->restaurant->id,
            'client_id' => null,
            'created_at' => $createdAt,
            'fulfillment_type' => 'pickup',
            'customer_name' => 'Commande invitée',
            'delivery_address' => null,
            'delivery_phone' => '+2290111111111',
            'delivery_notes' => 'Sans piment.',
        ]);
    }
}
