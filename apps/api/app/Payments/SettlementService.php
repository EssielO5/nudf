<?php

declare(strict_types=1);

namespace App\Payments;

use App\Audit\AuditRecorder;
use App\Models\Payment;
use App\Models\Restaurant;
use App\Models\Settlement;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Reversement restaurant (ticket #84, ADR-019).
 *
 * Le brut et les frais sont calculés depuis les paiements approuvés non
 * encore reversés, sur la période demandée. Un remboursement terminé réduit le
 * brut du paiement concerné. Les frais viennent de `payments.fees`, jamais
 * d'une constante du code. Le rattachement `payments.settlement_id` empêche
 * un paiement d'entrer dans deux reversements.
 */
final class SettlementService
{
    public function __construct(private readonly AuditRecorder $audit) {}

    public function record(
        User $admin,
        int $restaurantId,
        string $periodStart,
        string $periodEnd,
        ?string $notes = null,
    ): Settlement {
        $restaurant = Restaurant::query()->find($restaurantId);

        if ($restaurant === null) {
            throw new SettlementRejected(
                'RESTAURANT_NOT_FOUND',
                'Restaurant introuvable.',
                404,
            );
        }

        $start = Carbon::parse($periodStart)->startOfDay();
        $end = Carbon::parse($periodEnd)->endOfDay();

        return DB::transaction(function () use ($admin, $restaurant, $start, $end, $notes): Settlement {
            /** @var Collection<int, Payment> $payments */
            $payments = Payment::query()
                ->where('status', PaymentStatus::Approved->value)
                ->whereNull('settlement_id')
                ->whereNull('refund_required_at')
                ->whereNotNull('paid_at')
                ->where('paid_at', '>=', $start)
                ->where('paid_at', '<=', $end)
                ->whereHas('order', function ($query) use ($restaurant): void {
                    $query->where('restaurant_id', $restaurant->id)
                        ->where('status', '!=', 'cancelled');
                })
                ->with('refunds')
                ->lockForUpdate()
                ->get();

            $gross = 0;
            $fees = 0;
            $count = 0;
            $paymentIds = [];

            foreach ($payments as $payment) {
                // Une demande de remboursement encore ouverte bloque le
                // reversement : l'argent peut repartir chez le client.
                if ($payment->refunds
                    ->whereIn('status', [RefundStatus::Processing->value, RefundStatus::Manual->value])
                    ->isNotEmpty()) {
                    continue;
                }

                $refunded = (int) $payment->refunds
                    ->where('status', RefundStatus::Completed->value)
                    ->sum('amount');
                $captured = max(0, (int) $payment->amount - $refunded);

                if ($captured === 0) {
                    continue;
                }

                // Un paiement sans mode connu utilise le taux `other` explicite
                // de la configuration, jamais une valeur cachée.
                $rate = $payment->methodEnum()->feePercent();
                $gross += $captured;
                $fees += (int) round($captured * $rate / 100);
                $count++;
                $paymentIds[] = $payment->id;
            }

            if ($count === 0 || $gross <= 0) {
                throw new SettlementRejected(
                    'SETTLEMENT_EMPTY',
                    'Aucun paiement approuvé à reverser sur cette période.',
                    422,
                );
            }

            $net = $gross - $fees;

            $settlement = Settlement::create([
                'restaurant_id' => $restaurant->id,
                'reference' => $this->reference(),
                'gross_amount' => $gross,
                'fee_amount' => $fees,
                'net_amount' => $net,
                'currency' => 'XOF',
                'payment_count' => $count,
                'period_start' => $start->toDateString(),
                'period_end' => $end->toDateString(),
                'recorded_by' => $admin->id,
                'notes' => $notes,
            ]);

            Payment::query()
                ->whereIn('id', $paymentIds)
                ->update(['settlement_id' => $settlement->id, 'updated_at' => now()]);

            $this->audit->settlementRecorded($admin, $settlement);

            return $settlement;
        });
    }

    private function reference(): string
    {
        return 'SET-'.now()->format('Ymd').'-'.strtoupper(Str::random(10));
    }
}
