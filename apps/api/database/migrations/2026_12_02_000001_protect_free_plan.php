<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Migration : protection du plan système `free` (ticket #87, ADR-033).
 *
 * `SubscriptionService::freePlan()` lève une exception si le plan gratuit
 * est introuvable, et toute lecture d'abonnement répondrait alors 500. Un
 * trigger refuse donc, quel que soit le chemin (Eloquent, query builder, SQL
 * manuel, future route de gestion des plans) : la suppression physique ou
 * logique, la désactivation et le changement de code de la ligne `free`.
 * Le nom, le prix et les limites restent modifiables.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
CREATE OR REPLACE FUNCTION plans_protect_free() RETURNS trigger AS $$
BEGIN
    IF TG_OP = 'DELETE' THEN
        RAISE EXCEPTION 'free_plan_protected: le plan free ne peut pas etre supprime' USING ERRCODE = 'integrity_constraint_violation';
    END IF;

    IF NEW.code IS DISTINCT FROM OLD.code
        OR NEW.is_active IS NOT TRUE
        OR NEW.deleted_at IS NOT NULL THEN
        RAISE EXCEPTION 'free_plan_protected: le plan free doit rester actif, non supprime et garder son code' USING ERRCODE = 'integrity_constraint_violation';
    END IF;

    RETURN NEW;
END;
$$ LANGUAGE plpgsql;
SQL);

        DB::unprepared(<<<'SQL'
CREATE TRIGGER trg_plans_protect_free
BEFORE UPDATE OR DELETE ON plans
FOR EACH ROW
WHEN (OLD.code = 'free')
EXECUTE FUNCTION plans_protect_free();
SQL);
    }

    public function down(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS trg_plans_protect_free ON plans');
        DB::unprepared('DROP FUNCTION IF EXISTS plans_protect_free()');
    }
};
