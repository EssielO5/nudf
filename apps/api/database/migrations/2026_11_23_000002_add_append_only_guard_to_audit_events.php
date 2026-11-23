<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Garde append-only du journal d'audit au niveau PostgreSQL (ticket #55).
 *
 * Le modèle et son builder refusent déjà les écritures Eloquent, mais une
 * requête `DB::table('audit_events')->update/delete/truncate` les contourne.
 * Ce trigger refuse ces opérations sauf pour la purge planifiée, qui pose le
 * drapeau de session `nudutin.audit_prune = 'on'` avant ses suppressions.
 *
 * La protection reste une défense en profondeur : le propriétaire de la table
 * peut désactiver le trigger. Un rôle DB dédié ou une chaîne de hachage
 * seraient plus forts ; ils ne sont pas nécessaires au MVP local.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            DROP TRIGGER IF EXISTS audit_events_append_only ON audit_events;
            DROP TRIGGER IF EXISTS audit_events_append_only_truncate ON audit_events;

            CREATE OR REPLACE FUNCTION prevent_audit_event_mutation() RETURNS trigger AS $$
            BEGIN
                IF TG_OP = 'DELETE' AND current_setting('nudutin.audit_prune', true) = 'on' THEN
                    RETURN OLD;
                END IF;

                RAISE EXCEPTION 'Le journal d''audit est append-only.' USING ERRCODE = 'check_violation';
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER audit_events_append_only
            BEFORE UPDATE OR DELETE ON audit_events
            FOR EACH ROW EXECUTE FUNCTION prevent_audit_event_mutation();

            CREATE TRIGGER audit_events_append_only_truncate
            BEFORE TRUNCATE ON audit_events
            FOR EACH STATEMENT EXECUTE FUNCTION prevent_audit_event_mutation();
        SQL);
    }

    public function down(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS audit_events_append_only ON audit_events;');
        DB::unprepared('DROP TRIGGER IF EXISTS audit_events_append_only_truncate ON audit_events;');
        DB::unprepared('DROP FUNCTION IF EXISTS prevent_audit_event_mutation();');
    }
};
