<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Garde append-only du journal des webhooks (ticket #82, ADR-032).
 *
 * Les champs de preuve (identifiants, type, références, montant, devise,
 * payload, date de création) ne peuvent plus être modifiés. Les champs de
 * traitement (`payment_id`, `status`, `processed_at`, `rejection_reason`) et
 * `updated_at` restent modifiables : le service enregistre d'abord la
 * réception, puis le résultat sous verrou.
 *
 * La suppression est refusée sauf pour une purge explicite qui pose
 * `nudutin.payment_event_prune = 'on'`, comme le journal d'audit.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            DROP TRIGGER IF EXISTS payment_events_append_only ON payment_events;
            DROP TRIGGER IF EXISTS payment_events_append_only_truncate ON payment_events;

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

            CREATE TRIGGER payment_events_append_only
            BEFORE UPDATE OR DELETE ON payment_events
            FOR EACH ROW EXECUTE FUNCTION prevent_payment_event_mutation();

            CREATE TRIGGER payment_events_append_only_truncate
            BEFORE TRUNCATE ON payment_events
            FOR EACH STATEMENT EXECUTE FUNCTION prevent_payment_event_mutation();
        SQL);
    }

    public function down(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS payment_events_append_only ON payment_events;');
        DB::unprepared('DROP TRIGGER IF EXISTS payment_events_append_only_truncate ON payment_events;');
        DB::unprepared('DROP FUNCTION IF EXISTS prevent_payment_event_mutation();');
    }
};
