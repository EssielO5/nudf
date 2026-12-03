<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Migration : méthode de paiement `demo` (mode démo, ADR-035).
 *
 * Additive : élargit les contraintes de valeur de `payments.method` et de
 * `refunds.method` pour accepter le paiement simulé. Aucune donnée modifiée.
 */
return new class extends Migration
{
    private const WITH_DEMO = "'mtn_mobile_money', 'moov_money', 'celtiis_cash', 'card', 'other', 'demo'";

    private const WITHOUT_DEMO = "'mtn_mobile_money', 'moov_money', 'celtiis_cash', 'card', 'other'";

    public function up(): void
    {
        $this->replace('payments', 'chk_payments_method', self::WITH_DEMO);
        $this->replace('refunds', $this->refundConstraint(), self::WITH_DEMO);
    }

    public function down(): void
    {
        DB::statement("UPDATE payments SET method = 'other' WHERE method = 'demo'");
        DB::statement("UPDATE refunds SET method = 'other' WHERE method = 'demo'");
        $this->replace('payments', 'chk_payments_method', self::WITHOUT_DEMO);
        $this->replace('refunds', $this->refundConstraint(), self::WITHOUT_DEMO);
    }

    private function replace(string $table, string $constraint, string $values): void
    {
        DB::statement(sprintf('ALTER TABLE %s DROP CONSTRAINT IF EXISTS %s', $table, $constraint));
        DB::statement(sprintf(
            'ALTER TABLE %s ADD CONSTRAINT %s CHECK (method IS NULL OR method IN (%s))',
            $table,
            $constraint,
            $values,
        ));
    }

    private function refundConstraint(): string
    {
        return 'chk_refunds_method';
    }
};
