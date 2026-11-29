<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Migration : corrige le garde append-only de `payment_events` (#82).
 *
 * La première version laissait passer `TRUNCATE`, car le trigger de statement
 * ne trouvait ni `UPDATE` ni `DELETE` et retournait `NEW`. Toute opération qui
 * n'est pas une modification des champs de traitement autorisés est désormais
 * refusée. `CREATE OR REPLACE FUNCTION` met à jour la fonction déjà utilisée
 * par les triggers, sans recréer la table ni perdre d'événement.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION prevent_payment_event_mutation() RETURNS trigger AS $$
            BEGIN
                IF TG_OP = 'DELETE' THEN
                    IF current_setting('nudutin.payment_event_prune', true) = 'on' THEN
                        RETURN OLD;
                    END IF;

                    RAISE EXCEPTION 'Le journal des paiements est append-only.' USING ERRCODE = 'check_violation';
                END IF;

                IF TG_OP = 'UPDATE' THEN
                    IF NEW.provider IS DISTINCT FROM OLD.provider
                       OR NEW.provider_event_id IS DISTINCT FROM OLD.provider_event_id
                       OR NEW.event_type IS DISTINCT FROM OLD.event_type
                       OR NEW.provider_reference IS DISTINCT FROM OLD.provider_reference
                       OR NEW.merchant_reference IS DISTINCT FROM OLD.merchant_reference
                       OR NEW.amount IS DISTINCT FROM OLD.amount
                       OR NEW.currency IS DISTINCT FROM OLD.currency
                       OR NEW.payload IS DISTINCT FROM OLD.payload
                       OR NEW.created_at IS DISTINCT FROM OLD.created_at
                    THEN
                        RAISE EXCEPTION 'Le journal des paiements est append-only.' USING ERRCODE = 'check_violation';
                    END IF;

                    RETURN NEW;
                END IF;

                RAISE EXCEPTION 'Le journal des paiements est append-only.' USING ERRCODE = 'check_violation';
            END;
            $$ LANGUAGE plpgsql;
        SQL);
    }

    public function down(): void
    {
        // La fonction précédente n'est pas restaurée : un retour arrière du
        // garde complet n'a pas de sens sans supprimer le trigger.
    }
};
