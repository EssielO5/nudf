<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Migration : champs de la commande invité (ADR-028, ticket #72).
 *
 * - `client_id` devient nullable : un visiteur commande sans compte.
 * - `delivery_address` devient nullable : le retrait n'a pas d'adresse.
 * - `customer_name` porte le nom du client (commande invitée).
 * - `fulfillment_type` vaut `pickup` ou `restaurant_delivery`.
 * - `idempotency_key` stocke l'empreinte SHA-256 de la clé du client, avec un
 *   index unique partiel : une double soumission ne crée jamais deux
 *   commandes.
 *
 * Les commandes existantes sont reprises en `restaurant_delivery` : le schéma
 * historique exigeait une adresse et un téléphone, donc une livraison. Aucune
 * migration appliquée n'est modifiée.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE orders ALTER COLUMN client_id DROP NOT NULL');
        DB::statement('ALTER TABLE orders ALTER COLUMN delivery_address DROP NOT NULL');

        Schema::table('orders', function (Blueprint $table): void {
            $table->string('idempotency_key', 64)->nullable()->after('reference');
            $table->string('customer_name', 120)->nullable()->after('client_id');
            $table->string('fulfillment_type', 30)->nullable()->after('status');
        });

        DB::statement("UPDATE orders SET fulfillment_type = 'restaurant_delivery' WHERE fulfillment_type IS NULL");
        DB::statement('ALTER TABLE orders ALTER COLUMN fulfillment_type SET NOT NULL');
        DB::statement("ALTER TABLE orders ADD CONSTRAINT chk_orders_fulfillment_type CHECK (fulfillment_type IN ('pickup', 'restaurant_delivery'))");
        DB::statement('CREATE UNIQUE INDEX orders_idempotency_key_unique ON orders(idempotency_key) WHERE idempotency_key IS NOT NULL');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS orders_idempotency_key_unique');
        DB::statement('ALTER TABLE orders DROP CONSTRAINT IF EXISTS chk_orders_fulfillment_type');

        Schema::table('orders', function (Blueprint $table): void {
            $table->dropColumn(['idempotency_key', 'customer_name', 'fulfillment_type']);
        });

        // Un retour arrière ne doit pas inventer une donnée client : si des
        // commandes invitées existent, la contrainte historique ne peut pas
        // être rétablie sans perte. La migration échoue alors explicitement.
        $guestOrders = DB::table('orders')
            ->whereNull('client_id')
            ->orWhereNull('delivery_address')
            ->exists();

        if ($guestOrders) {
            throw new RuntimeException(
                'Retour arrière refusé : des commandes invitées existent (client_id ou adresse nul).',
            );
        }

        DB::statement('ALTER TABLE orders ALTER COLUMN client_id SET NOT NULL');
        DB::statement('ALTER TABLE orders ALTER COLUMN delivery_address SET NOT NULL');
    }
};
