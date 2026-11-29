<?php

declare(strict_types=1);

namespace App\Payments;

use App\Audit\AuditRecorder;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Refund;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Cycle de remboursement d'un paiement (ticket #84, ADR-019).
 *
 * Le service verrouille le paiement avant de calculer le montant restant :
 * deux demandes simultanées ne peuvent pas rembourser plus que le montant payé.
 * La clé d'idempotence est une empreinte unique ; un rejeu renvoie la même
 * demande au lieu de créer un second remboursement. Seul MTN tente un
 * remboursement automatique ; les autres moyens restent manuels et tracés.
 */
final class RefundService
{
    public function __construct(
        private readonly PaymentProvider $provider,
        private readonly AuditRecorder $audit,
    ) {}

    public function request(
        Payment $payment,
        User $admin,
        int $amount,
        string $reason,
        string $idempotencyKey,
    ): Refund {
        if ($amount <= 0 || $amount % 100 !== 0) {
            throw new RefundRejected(
                'PAYMENT_INVALID_AMOUNT',
                'Montant invalide.',
                422,
            );
        }

        $hash = hash('sha256', $idempotencyKey);
        $existing = Refund::query()
            ->where('idempotency_key_hash', $hash)
            ->first();

        if ($existing !== null) {
            return $this->replay($existing, $payment, $amount, $reason);
        }

        try {
            $refund = $this->create($payment, $admin, $amount, $reason, $hash);
        } catch (QueryException $exception) {
            if (! $this->isIdempotencyCollision($exception)) {
                throw $exception;
            }

            $existing = Refund::query()
                ->where('idempotency_key_hash', $hash)
                ->first();

            if ($existing === null) {
                throw $exception;
            }

            return $this->replay($existing, $payment, $amount, $reason);
        }

        if ((string) $refund->channel === 'automatic'
            && (string) $refund->status === RefundStatus::Processing->value) {
            $this->attemptAutomatic($refund, $admin);
        }

        $fresh = $refund->fresh() ?? $refund;
        $fresh->wasRecentlyCreated = $refund->wasRecentlyCreated;

        return $fresh;
    }

    /**
     * Clôture ou refus manuel d'une demande. Un remboursement déjà terminé
     * n'est jamais rejoué.
     */
    public function process(
        Refund $refund,
        User $admin,
        string $status,
        ?string $providerReference = null,
    ): Refund {
        if (! in_array($status, [RefundStatus::Completed->value, RefundStatus::Failed->value], true)) {
            throw new RefundRejected(
                'REFUND_INVALID_TRANSITION',
                'Statut de remboursement invalide.',
                422,
            );
        }

        return DB::transaction(function () use ($refund, $admin, $status, $providerReference): Refund {
            $locked = Refund::whereKey($refund->id)->lockForUpdate()->first();

            if ($locked === null) {
                throw new RefundRejected('REFUND_NOT_FOUND', 'Remboursement introuvable.', 404);
            }

            $current = (string) $locked->status;

            // Un rejeu du même traitement ne produit ni doublon ni nouvelle
            // écriture d'audit.
            if ($current === $status) {
                return $locked;
            }

            if (! $locked->isOpen()) {
                throw new RefundRejected(
                    'REFUND_INVALID_TRANSITION',
                    'Ce remboursement est déjà terminé.',
                    409,
                );
            }

            $attributes = [
                'status' => $status,
                'processed_by' => $admin->id,
                'processed_at' => now(),
            ];

            if ($status === RefundStatus::Completed->value) {
                if ($providerReference !== null && trim($providerReference) !== '') {
                    $attributes['provider_reference'] = trim($providerReference);
                }

                $attributes['failure_reason'] = null;
            } else {
                $attributes['failure_reason'] = 'REFUND_MANUAL_FAILED';
            }

            $locked->forceFill($attributes)->save();

            if ($status === RefundStatus::Completed->value) {
                $this->settlePaymentIfFullyRefunded($locked);
                $this->audit->refundProcessed($admin, $locked->fresh(), $current);
            } else {
                $this->audit->refundFailed(
                    $admin,
                    $locked->fresh(),
                    $current,
                    'REFUND_MANUAL_FAILED',
                );
            }

            return $locked->fresh();
        });
    }

    private function create(
        Payment $payment,
        User $admin,
        int $amount,
        string $reason,
        string $hash,
    ): Refund {
        return DB::transaction(function () use ($payment, $admin, $amount, $reason, $hash): Refund {
            // Le verrou sérialise deux demandes concurrentes sur le même
            // paiement : le montant restant ne peut pas être dépensé deux fois.
            $locked = Payment::whereKey($payment->id)->lockForUpdate()->first();

            if ($locked === null) {
                throw new RefundRejected('PAYMENT_NOT_FOUND', 'Paiement introuvable.', 404);
            }

            if (! $locked->isSuccessful() || (string) $locked->status === 'refunded') {
                throw new RefundRejected(
                    'PAYMENT_NOT_REFUNDABLE',
                    'Ce paiement ne peut pas être remboursé.',
                    409,
                );
            }

            if ($locked->settlement_id !== null) {
                // Le restaurant a déjà reçu ce paiement : un remboursement
                // créerait un solde négatif non réconcilié.
                throw new RefundRejected(
                    'PAYMENT_ALREADY_SETTLED',
                    'Ce paiement a déjà été reversé au restaurant.',
                    409,
                );
            }

            $order = Order::whereKey($locked->order_id)->lockForUpdate()->first();

            if ($order === null) {
                throw new RefundRejected('ORDER_NOT_FOUND', 'Commande introuvable.', 404);
            }

            $remaining = max(0, (int) $locked->amount - $locked->reservedRefundAmount());

            if ($amount > $remaining) {
                throw new RefundRejected(
                    'REFUND_AMOUNT_EXCEEDS_PAYMENT',
                    'Le remboursement dépasse le montant encore remboursable.',
                    422,
                    ['remaining' => $remaining],
                );
            }

            $method = $locked->methodEnum();
            $automatic = $method->supportsAutomaticRefund();

            $refund = Refund::create([
                'payment_id' => $locked->id,
                'reference' => $this->reference(),
                'idempotency_key_hash' => $hash,
                'status' => $automatic
                    ? RefundStatus::Processing->value
                    : RefundStatus::Manual->value,
                'channel' => $automatic ? 'automatic' : 'manual',
                'method' => $method->value,
                'amount' => $amount,
                'currency' => (string) $locked->currency,
                'reason' => $reason,
                'requested_by' => $admin->id,
            ]);

            $refund->setRelation('payment', $locked);
            $this->audit->refundRequested($admin, $refund);
            $this->audit->refundApproved($admin, $refund);

            return $refund;
        });
    }

    private function attemptAutomatic(Refund $refund, User $admin): void
    {
        $payment = $refund->payment;

        if ($payment === null || $payment->provider_reference === null) {
            $this->fallbackToManual($refund, $admin, 'REFUND_PROVIDER_FAILED');

            return;
        }

        $order = $payment->order;

        try {
            $result = $this->provider->refund(new RefundIntent(
                providerReference: (string) $payment->provider_reference,
                merchantReference: (string) $refund->reference,
                orderReference: (string) $order?->reference,
                amount: (int) $refund->amount,
                currency: (string) $refund->currency,
                method: $refund->methodEnum(),
                reason: (string) $refund->reason,
                customerName: $order?->customer_name,
                customerPhone: $order?->delivery_phone,
            ));
        } catch (PaymentRejected $rejection) {
            // Une panne ou un refus du prestataire n'est pas une preuve que
            // l'argent n'est pas parti. La demande passe en manuel : le
            // montant reste réservé et un administrateur tranche après
            // vérification, sans retenter automatiquement.
            $this->fallbackToManual($refund, $admin, $rejection->errorCode);

            return;
        } catch (\Throwable $exception) {
            // Une exception du SDK peut recopier la requête (nom, téléphone) :
            // seule sa classe entre dans le journal.
            Log::warning('payments.refund_failed', [
                'provider' => $this->provider->name(),
                'exception' => $exception::class,
            ]);

            $this->fallbackToManual($refund, $admin, 'REFUND_PROVIDER_FAILED');

            return;
        }

        if (trim($result->providerReference) === '') {
            $this->fallbackToManual($refund, $admin, 'REFUND_PROVIDER_FAILED');

            return;
        }

        DB::transaction(function () use ($refund, $admin, $result): void {
            $locked = Refund::whereKey($refund->id)->lockForUpdate()->first();

            if ($locked === null
                || (string) $locked->status !== RefundStatus::Processing->value) {
                return;
            }

            $from = (string) $locked->status;
            $attributes = [
                'provider_reference' => $result->providerReference,
            ];

            if ($result->completed) {
                $attributes['status'] = RefundStatus::Completed->value;
                $attributes['processed_at'] = $result->processedAt ?? now();
                $attributes['processed_by'] = $admin->id;
                $attributes['failure_reason'] = null;
            }

            $locked->forceFill($attributes)->save();

            if ($result->completed) {
                $this->settlePaymentIfFullyRefunded($locked);
                $this->audit->refundProcessed($admin, $locked->fresh(), $from);
            }
        });
    }

    /**
     * Passe une demande automatique en manuel sans libérer le montant.
     *
     * Un timeout peut cacher un payout réussi ; retenter automatiquement
     * pourrait payer deux fois. L'admin confirme ou marque l'échec après
     * vérification.
     */
    private function fallbackToManual(Refund $refund, User $admin, string $reason): void
    {
        DB::transaction(function () use ($refund, $admin, $reason): void {
            $locked = Refund::whereKey($refund->id)->lockForUpdate()->first();

            if ($locked === null
                || (string) $locked->status !== RefundStatus::Processing->value) {
                return;
            }

            $from = (string) $locked->status;
            $locked->forceFill([
                'status' => RefundStatus::Manual->value,
                'failure_reason' => $reason,
            ])->save();

            $this->audit->refundFailed($admin, $locked->fresh(), $from, $reason);
        });
    }

    /**
     * Le paiement ne passe à `refunded` que lorsque le cumul des remboursements
     * terminés couvre son montant. Un remboursement partiel le laisse approuvé.
     */
    private function settlePaymentIfFullyRefunded(Refund $refund): void
    {
        $payment = Payment::whereKey($refund->payment_id)->lockForUpdate()->first();

        if ($payment === null) {
            return;
        }

        $completed = (int) Refund::query()
            ->where('payment_id', $payment->id)
            ->where('status', RefundStatus::Completed->value)
            ->sum('amount');

        if ($completed < (int) $payment->amount) {
            return;
        }

        $payment->forceFill([
            'status' => PaymentStatus::Refunded->value,
            'refunded_at' => now(),
            'refund_required_at' => null,
        ])->save();

        $order = Order::whereKey($payment->order_id)->lockForUpdate()->first();

        if ($order !== null && (string) $order->payment_status !== 'refunded') {
            $order->forceFill([
                'payment_status' => PaymentStatus::Refunded->orderPaymentStatus(),
            ])->save();
        }
    }

    private function replay(Refund $existing, Payment $payment, int $amount, string $reason): Refund
    {
        if ((int) $existing->payment_id !== (int) $payment->id
            || (int) $existing->amount !== $amount
            || (string) $existing->reason !== $reason) {
            throw new RefundRejected(
                'REFUND_IDEMPOTENCY_CONFLICT',
                'Cette clé d\'idempotence appartient à une autre demande.',
                409,
            );
        }

        return $existing;
    }

    private function reference(): string
    {
        return 'REF-'.now()->format('Ymd').'-'.strtoupper(Str::random(10));
    }

    private function isIdempotencyCollision(QueryException $exception): bool
    {
        return ($exception->errorInfo[0] ?? null) === '23505'
            && str_contains($exception->getMessage(), 'refunds_idempotency_key_hash_unique');
    }
}
