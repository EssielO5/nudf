<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Migration : refuse `TRUNCATE plans` (suivi #88 de #87, ADR-033).
 *
 * Le trigger `trg_plans_protect_free` est de niveau ligne : `TRUNCATE` ne le
 * déclenche pas. Un trigger de niveau instruction ferme ce contournement,
 * comme pour `audit_events` et `payment_events`. `TRUNCATE ... CASCADE` depuis
 * une autre table est refusé de la même façon.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
CREATE OR REPLACE FUNCTION plans_forbid_truncate() RETURNS trigger AS $$
BEGIN
    RAISE EXCEPTION 'free_plan_protected: la table plans ne peut pas etre videe' USING ERRCODE = 'integrity_constraint_violation';
END;
$$ LANGUAGE plpgsql;
SQL);

        DB::unprepared(<<<'SQL'
CREATE TRIGGER trg_plans_forbid_truncate
BEFORE TRUNCATE ON plans
FOR EACH STATEMENT
EXECUTE FUNCTION plans_forbid_truncate();
SQL);
    }

    public function down(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS trg_plans_forbid_truncate ON plans');
        DB::unprepared('DROP FUNCTION IF EXISTS plans_forbid_truncate()');
    }
};
