<?php

declare(strict_types=1);

namespace App\Payments;

use App\Audit\AuditRecorder;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentEvent;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Cycle de paiement en ligne (ticket #82, ADR-032).
 *
 * Le service est le seul à créer une tentative, à relire le statut du
 * prestataire et à appliquer un webhook. Les montants viennent toujours de la
 * commande relue ; un événement rejoué ne crédite jamais deux fois.
 */
final class PaymentService
{
    private const MAX_REFERENCE_ATTEMPTS = 3;

    public function __construct(
        private readonly PaymentProvider $provider,
        private readonly AuditRecorder $audit,
    ) {}

    public function start(Order $order): Payment
    {
        $order = $order->fresh();

        if ($order === null) {
            throw new PaymentRejected('ORDER_NOT_FOUND', 'Commande introuvable.', 404);
        }

        $this->assertPayable($order);

        // Réparation : une tentative approved dont la commande n'a pas été
        // créditée ne doit pas rester invisible après un crash.
        $approved = Payment::query()
            ->where('order_id', $order->id)
            ->where('status', PaymentStatus::Approved->value)
            ->latest('id')
            ->first();

        if ($approved !== null) {
            return $this->applyStatus($approved, PaymentStatus::Approved);
        }

        $active = Payment::query()
            ->where('order_id', $order->id)
            ->where('status', PaymentStatus::Pending->value)
            ->latest('id')
            ->first();

        // Une ligne pending sans référence prestataire vient d'un crash
        // entre la création locale et la réponse du provider : elle ne peut
        // jamais produire d'URL de paiement, donc on la libère.
        if ($active !== null
            && ($active->provider_reference === null || $active->checkout_url === null)) {
            $this->markFailed($active, 'PAYMENT_INIT_FAILED');
            $active = null;
        }

        // Une tentative terminale (échec, annulation, expiration) n'est pas
        // une preuve suffisante : le webhook peut être retardé. On relit le
        // provider avant d'ouvrir une nouvelle tentative, sinon un paiement
        // approuvé juste avant l'échéance serait remplacé, avec un risque de
        // double débit.
        $latest = Payment::query()
            ->where('order_id', $order->id)
            ->latest('id')
            ->first();

        if ($latest !== null
            && ! $latest->isSuccessful()
            && ! in_array((string) $latest->status, [
                PaymentStatus::Pending->value,
                PaymentStatus::Refunded->value,
            ], true)
            && $latest->provider_reference !== null) {
            $refreshed = $this->refreshOrFail($latest);

            if ($refreshed->isSuccessful()
                || (string) $refreshed->status === PaymentStatus::Refunded->value) {
                return $refreshed;
            }
        }

        if ($active !== null) {
            // Relit aussi une tentative pending dont l'échéance locale est
            // passée : un paiement approuvé juste avant l'échéance ne doit pas
            // être remplacé par une nouvelle tentative. Une lecture impossible
            // ferme la relance au lieu de risquer un double débit.
            $refreshed = $this->refreshOrFail($active);

            if ($refreshed->isSuccessful()
                || (string) $refreshed->status === PaymentStatus::Refunded->value) {
                return $refreshed;
            }

            if ((string) $refreshed->status === PaymentStatus::Pending->value) {
                if (! $this->isExpired($refreshed)) {
                    return $refreshed;
                }

                $this->expire($refreshed);
            }

            // Le provider a refusé, annulé ou expiré entre-temps : la nouvelle
            // demande ouvre directement une tentative propre.
        }

        return $this->createAttempt($order);
    }

    public function retry(Payment $payment): Payment
    {
        $payment = $payment->fresh();

        if ($payment === null) {
            throw new PaymentRejected('PAYMENT_NOT_FOUND', 'Paiement introuvable.', 404);
        }

        if ($payment->isSuccessful()) {
            throw new PaymentRejected(
                'PAYMENT_ALREADY_SUCCEEDED',
                'Cette commande est déjà payée.',
                409,
            );
        }

        // Une tentative pending peut survivre à l'annulation de sa commande :
        // la relance ne doit jamais rouvrir un paiement sur une commande
        // annulée, déjà payée ou terminée.
        $order = $payment->order;

        if ($order === null) {
            throw new PaymentRejected('ORDER_NOT_FOUND', 'Commande introuvable.', 404);
        }

        $this->assertPayable($order);

        if ((string) $payment->status === PaymentStatus::Pending->value) {
            if ($payment->provider_reference === null || $payment->checkout_url === null) {
                $this->markFailed($payment, 'PAYMENT_INIT_FAILED');
            } else {
                // Même règle que start : relire le provider avant de déclarer
                // l'échéance locale définitive. Une lecture impossible ferme
                // la relance au lieu de risquer un double débit.
                $refreshed = $this->refreshOrFail($payment);

                if ($refreshed->isSuccessful()
                    || (string) $refreshed->status === PaymentStatus::Refunded->value) {
                    return $refreshed;
                }

                if ((string) $refreshed->status === PaymentStatus::Pending->value) {
                    if (! $this->isExpired($refreshed)) {
                        return $refreshed;
                    }

                    $this->expire($refreshed);
                }
            }
        } else {
            // Une tentative terminale peut avoir été approuvée par le
            // prestataire avant que son webhook n'arrive. On relit avant de
            // créer une nouvelle tentative, pour ne pas débiter deux fois.
            $refreshed = $this->refreshOrFail($payment);

            if ($refreshed->isSuccessful()
                || (string) $refreshed->status === PaymentStatus::Refunded->value) {
                return $refreshed;
            }
        }

        return $this->start($order);
    }

    /**
     * Relit le statut auprès du prestataire. Les statuts terminaux locaux
     * (échec, annulation, expiration) sont aussi relus : le webhook peut être
     * retardé et une charge approuvée ne doit pas rester invisible. Une panne
     * ne casse pas la page de retour : le dernier statut connu reste affiché
     * et le client peut actualiser.
     */
    public function refresh(Payment $payment): Payment
    {
        return $this->refreshStatus($payment)->payment;
    }

    /**
     * Relit toutes les tentatives d'une commande avant une décision
     * d'expiration (ticket #83, ADR-032 §6).
     *
     * Une tentative terminale peut avoir été approuvée en retard chez le
     * prestataire : ne relire que la plus récente laisserait une commande
     * payée passer pour impayée, puis annulée et remboursée à tort. Retourne
     * `false` dès qu'une tentative n'a pas pu être vérifiée : l'appelant doit
     * alors s'abstenir d'expirer ou d'annuler.
     */
    public function reconcileOrder(Order $order): bool
    {
        $verified = true;

        $payments = Payment::query()
            ->where('order_id', $order->id)
            ->orderBy('id')
            ->get();

        foreach ($payments as $payment) {
            try {
                if (! $this->refreshStatus($payment)->verified) {
                    $verified = false;
                }
            } catch (PaymentRejected $rejection) {
                Log::warning('payments.reconcile_failed', [
                    'payment_reference' => $payment->merchant_reference,
                    'error' => $rejection->errorCode,
                ]);
                $verified = false;
            }
        }

        return $verified;
    }

    /**
     * Relit le statut et indique s'il a réellement été vérifié auprès du
     * prestataire. Une panne ou un statut incohérent laisse le paiement local
     * intact et `verified` à `false` : les transitions destructives doivent
     * s'arrêter, la page de retour peut continuer avec le dernier statut.
     */
    private function refreshStatus(Payment $payment): PaymentRefreshResult
    {
        $payment = $payment->fresh();

        if ($payment === null) {
            throw new PaymentRejected('PAYMENT_NOT_FOUND', 'Paiement introuvable.', 404);
        }

        $current = PaymentStatus::from((string) $payment->status);

        if (! in_array($current, [
            PaymentStatus::Pending,
            PaymentStatus::Declined,
            PaymentStatus::Cancelled,
            PaymentStatus::Expired,
        ], true) || $payment->provider_reference === null) {
            return new PaymentRefreshResult($payment, verified: true);
        }

        try {
            $status = $this->provider->fetch((string) $payment->provider_reference);
        } catch (PaymentRejected $rejection) {
            Log::warning('payments.status_fetch_failed', [
                'payment_reference' => $payment->merchant_reference,
                'error' => $rejection->errorCode,
            ]);

            return new PaymentRefreshResult($payment, verified: false);
        }

        if (! $this->statusMatchesPayment($status, $payment)) {
            Log::warning('payments.status_mismatch', [
                'payment_reference' => $payment->merchant_reference,
            ]);

            $this->flagUnverifiedApproval($payment, $status);

            return new PaymentRefreshResult($payment->fresh() ?? $payment, verified: false);
        }

        $application = $this->applyProviderStatus($payment, $status);
        $updated = $application['payment'];

        // Le webhook trace déjà ses rejets ; une transition terminale
        // découverte par relecture (déclin, annulation, expiration) doit
        // laisser la même preuve d'audit. `transitioned` évite de réauditer
        // une transition déjà appliquée par un webhook concurrent.
        if ($application['transitioned']
            && in_array($status->status, [
                PaymentStatus::Declined,
                PaymentStatus::Cancelled,
                PaymentStatus::Expired,
            ], true)
            && $updated->order !== null) {
            $this->audit->paymentFailed(
                $updated->order,
                $updated,
                'PAYMENT_'.strtoupper($status->status->value),
            );
        }

        return new PaymentRefreshResult($updated, verified: true);
    }

    /**
     * Une relecture impossible interdit d'ouvrir une nouvelle tentative : un
     * webhook approuvé peut être en retard et un second débit serait créé.
     */
    private function refreshOrFail(Payment $payment): Payment
    {
        $result = $this->refreshStatus($payment);

        if (! $result->verified) {
            throw new PaymentRejected(
                'PAYMENT_STATUS_FETCH_FAILED',
                'Échec de récupération du statut. Réessayez.',
                502,
            );
        }

        return $result->payment;
    }

    /**
     * Le prestataire dit `approved` mais le montant, la devise ou la référence
     * ne permettent pas de créditer la commande. Les fonds peuvent avoir été
     * capturés : le remboursement est signalé pour revue manuelle, jamais
     * ignoré ni compensé par une annulation automatique.
     */
    private function flagUnverifiedApproval(Payment $payment, ProviderPaymentStatus $status): void
    {
        if ($status->status !== PaymentStatus::Approved) {
            return;
        }

        if ((string) $payment->provider_reference === ''
            || $status->providerReference !== (string) $payment->provider_reference) {
            return;
        }

        if ($status->merchantReference !== null
            && $status->merchantReference !== ''
            && $status->merchantReference !== (string) $payment->merchant_reference) {
            return;
        }

        $order = $payment->order;

        if ($order === null) {
            return;
        }

        $this->flagRefundRequiredForUncapturedCharge(
            $payment,
            $order,
            'PAYMENT_UNVERIFIED_APPROVAL',
        );
    }

    /**
     * Traite un webhook déjà vérifié et normalisé. Une ligne déjà terminée
     * n'est jamais retraitée ; une ligne laissée en cours par un crash est
     * reprise par le rejeu.
     */
    public function handleWebhook(ProviderEvent $event): void
    {
        $payment = $this->findPaymentForEvent($event);

        $eventRow = $this->claimEvent($event, $payment);

        if ($eventRow === null) {
            if ($payment?->order !== null) {
                $this->audit->paymentWebhookReceived($payment->order, $event, 'replayed');
            }

            return;
        }

        if ($payment === null) {
            $eventRow->forceFill(['rejection_reason' => 'PAYMENT_UNKNOWN_PAYMENT'])->save();

            Log::warning('payments.webhook_unknown_payment', [
                'event_type' => $event->type,
                'payment_reference' => $event->merchantReference,
            ]);

            return;
        }

        if (! $this->eventMatchesPayment($event, $payment)) {
            $eventRow->forceFill(['rejection_reason' => 'PAYMENT_INVALID_AMOUNT'])->save();

            if ($payment->order !== null) {
                $this->audit->paymentWebhookReceived($payment->order, $event, 'rejected');
            }

            throw new PaymentRejected(
                'PAYMENT_INVALID_AMOUNT',
                'Montant invalide.',
                422,
            );
        }

        $application = $this->applyProviderStatus($payment, new ProviderPaymentStatus(
            providerReference: $event->providerReference ?? (string) $payment->provider_reference,
            status: $event->status,
            amount: $event->amount,
            currency: $event->currency,
            merchantReference: $event->merchantReference,
        ), $event);

        $applied = $application['payment'];
        $transitioned = $application['transitioned'];
        $statusAfter = (string) $applied->status;
        $eventStatus = $event->status->value;
        $outcome = $transitioned && $statusAfter === $eventStatus ? 'applied' : 'ignored';

        if ($event->status === PaymentStatus::Approved
            && $statusAfter !== PaymentStatus::Approved->value
            && $applied->refund_required_at !== null) {
            $outcome = 'refund_required';
        }

        $eventRow->forceFill([
            'payment_id' => $applied->id,
            'status' => $eventStatus,
            'processed_at' => now(),
            'rejection_reason' => null,
        ])->save();

        if ($applied->order !== null) {
            $this->audit->paymentWebhookReceived($applied->order, $event, $outcome);
        }

        // Un événement tardif ne doit pas inventer un échec : on n'audite
        // `payment_failed` que si le paiement a réellement changé de statut.
        if ($transitioned
            && in_array($event->status, [
                PaymentStatus::Declined,
                PaymentStatus::Cancelled,
                PaymentStatus::Expired,
            ], true)
            && $applied->order !== null) {
            $this->audit->paymentFailed(
                $applied->order,
                $applied,
                'PAYMENT_'.$eventStatus,
            );
        }
    }

    public function flagRefundIfPaid(Order $order, string $reason): void
    {
        $payment = Payment::query()
            ->where('order_id', $order->id)
            ->where('status', PaymentStatus::Approved->value)
            ->latest('id')
            ->first();

        if ($payment === null) {
            return;
        }

        $this->flagRefundRequired($payment, $reason);
    }

    public function flagRefundRequired(Payment $payment, string $reason): void
    {
        if ($payment->refund_required_at !== null) {
            return;
        }

        DB::transaction(function () use ($payment, $reason): void {
            $locked = Payment::whereKey($payment->id)->lockForUpdate()->first();

            if ($locked === null
                || $locked->refund_required_at !== null
                || ! $locked->isSuccessful()) {
                return;
            }

            $locked->forceFill(['refund_required_at' => now()])->save();

            $order = $locked->order;

            if ($order !== null) {
                $this->audit->paymentRefundRequired($order, $locked, $reason);
            }
        });
    }

    /**
     * Signale une charge approuvée par le prestataire mais non capturée par la
     * commande, par exemple une seconde tentative approuvée. La ligne peut
     * rester `expired` ou `cancelled` : `refund_required_at` est la preuve
     * exploitable par le support, sans changer le statut local ni violer
     * l'index d'une seule tentative active.
     */
    private function flagRefundRequiredForUncapturedCharge(
        Payment $payment,
        Order $order,
        string $reason,
    ): void {
        if ($payment->refund_required_at !== null) {
            return;
        }

        $payment->forceFill(['refund_required_at' => now()])->save();

        $this->audit->paymentRefundRequired($order, $payment, $reason);
    }

    public function expire(Payment $payment): Payment
    {
        $application = $this->applyStatusTransition($payment, PaymentStatus::Expired);
        $expired = $application['payment'];

        // L'expiration locale est une transition de tentative : elle est
        // auditée même quand le statut de paiement de la commande était déjà
        // `failed` (seconde tentative après un refus). `transitioned` évite
        // un second audit si un webhook ou un cron concurrent a déjà expiré
        // la même ligne.
        if ($application['transitioned'] && $expired->order !== null) {
            $this->audit->paymentFailed($expired->order, $expired, 'PAYMENT_EXPIRED');
        }

        return $expired;
    }

    private function createAttempt(Order $order): Payment
    {
        $attempts = 0;

        do {
            try {
                $payment = DB::transaction(function () use ($order): Payment {
                    // Sérialise avec un webhook `approved` concurrent : la
                    // commande ne peut pas être créditée pendant qu'une
                    // nouvelle tentative se crée.
                    $lockedOrder = Order::whereKey($order->id)
                        ->lockForUpdate()
                        ->first();

                    if ($lockedOrder === null) {
                        throw new PaymentRejected('ORDER_NOT_FOUND', 'Commande introuvable.', 404);
                    }

                    if ($lockedOrder->isPaymentSuccessful() || $lockedOrder->paid_at !== null) {
                        throw new PaymentRejected(
                            'PAYMENT_ALREADY_SUCCEEDED',
                            'Cette commande est déjà payée.',
                            409,
                        );
                    }

                    if ((string) $lockedOrder->status === 'cancelled') {
                        throw new PaymentRejected(
                            'PAYMENT_ORDER_CANCELLED',
                            'Cette commande est annulée.',
                            409,
                        );
                    }

                    $existing = Payment::query()
                        ->where('order_id', $lockedOrder->id)
                        ->whereIn('status', [
                            PaymentStatus::Pending->value,
                            PaymentStatus::Approved->value,
                        ])
                        ->latest('id')
                        ->first();

                    if ($existing !== null) {
                        return $existing;
                    }

                    return Payment::create([
                        'order_id' => $lockedOrder->id,
                        'provider' => $this->provider->name(),
                        'merchant_reference' => $this->merchantReference(),
                        'status' => PaymentStatus::Pending->value,
                        'amount' => (int) $lockedOrder->total,
                        'currency' => (string) $lockedOrder->currency,
                        'expires_at' => now()->addMinutes(
                            max(1, (int) config('payments.checkout_ttl_minutes', 30)),
                        ),
                    ]);
                });

                if (! $payment->wasRecentlyCreated) {
                    return $payment;
                }

                break;
            } catch (QueryException $exception) {
                if ($this->isActiveAttemptCollision($exception)) {
                    $existing = Payment::query()
                        ->where('order_id', $order->id)
                        ->whereIn('status', [
                            PaymentStatus::Pending->value,
                            PaymentStatus::Approved->value,
                        ])
                        ->latest('id')
                        ->first();

                    if ($existing !== null) {
                        return $existing;
                    }
                }

                if (! $this->isReferenceCollision($exception)
                    || ++$attempts >= self::MAX_REFERENCE_ATTEMPTS) {
                    throw $exception;
                }
            }
        } while (true);

        try {
            $initiation = $this->provider->initiate(new PaymentIntent(
                orderReference: (string) $order->reference,
                merchantReference: (string) $payment->merchant_reference,
                amount: (int) $payment->amount,
                currency: (string) $payment->currency,
                returnUrl: (string) config('payments.return_url'),
                customerName: $order->customer_name,
                customerPhone: $order->delivery_phone,
            ));
        } catch (PaymentRejected $rejection) {
            $this->markFailed($payment, $rejection->errorCode);

            throw $rejection;
        } catch (\Throwable $exception) {
            // Un provider peut recopier sa requête dans l'exception : seule
            // sa classe entre dans le journal.
            Log::warning('payments.init_failed', [
                'provider' => $this->provider->name(),
                'exception' => $exception::class,
            ]);
            $this->markFailed($payment, 'PAYMENT_INIT_FAILED');

            throw new PaymentRejected(
                'PAYMENT_INIT_FAILED',
                'Échec de l\'initialisation du paiement. Réessayez.',
                502,
            );
        }

        $checkoutUrl = trim($initiation->checkoutUrl);
        $immediate = $this->provider instanceof ImmediatelyApprovingProvider;

        // La page de retour redirige le navigateur vers cette URL : elle doit
        // rester HTTPS, jamais un schéma fourni ou altéré par le client. Le
        // mode démo n'a pas de checkout externe : son URL est la page de
        // retour serveur, et il est interdit hors local/testing.
        if (! $immediate && ! str_starts_with(strtolower($checkoutUrl), 'https://')) {
            $this->markFailed($payment, 'PAYMENT_INIT_FAILED');

            throw new PaymentRejected(
                'PAYMENT_INIT_FAILED',
                'Échec de l\'initialisation du paiement. Réessayez.',
                502,
            );
        }

        $payment->forceFill([
            'provider_reference' => $initiation->providerReference,
            'checkout_url' => $checkoutUrl,
            'expires_at' => $initiation->expiresAt ?? $payment->expires_at,
            'metadata' => [
                'provider_currency_id' => $initiation->providerCurrencyId,
            ],
        ])->save();

        if ((string) $order->payment_status !== PaymentStatus::Pending->orderPaymentStatus()) {
            $order->forceFill([
                'payment_status' => PaymentStatus::Pending->orderPaymentStatus(),
            ])->save();
        }

        $this->audit->paymentInitiated($order, $payment);

        // Mode démo : le prestataire valide à l'initiation. Le statut est
        // relu et appliqué par le chemin normal (verrous, audit, idempotence).
        if ($immediate) {
            return $this->refreshStatus($payment)->payment;
        }

        return $payment->fresh();
    }

    private function markFailed(Payment $payment, string $reason): void
    {
        DB::transaction(function () use ($payment, $reason): void {
            $locked = Payment::whereKey($payment->id)->lockForUpdate()->first();

            if ($locked === null
                || (string) $locked->status !== PaymentStatus::Pending->value) {
                return;
            }

            $locked->forceFill([
                'status' => PaymentStatus::Declined->value,
                'failed_at' => now(),
            ])->save();

            $order = Order::whereKey($locked->order_id)->lockForUpdate()->first();

            // Un webhook `approved` a pu créditer la commande entre-temps :
            // un échec d'initiation ne la rétrograde jamais.
            if ($order !== null
                && ! $order->isPaymentSuccessful()
                && $order->paid_at === null) {
                $order->forceFill([
                    'payment_status' => PaymentStatus::Declined->orderPaymentStatus(),
                ])->save();
            }

            if ($order !== null) {
                $this->audit->paymentFailed($order, $locked, $reason);
            }
        });
    }

    /**
     * @return array{payment: Payment, transitioned: bool}
     */
    private function applyProviderStatus(
        Payment $payment,
        ProviderPaymentStatus $status,
        ?ProviderEvent $event = null,
    ): array {
        return $this->applyStatusTransition($payment, $status->status, $status, $event);
    }

    private function applyStatus(
        Payment $payment,
        PaymentStatus $status,
        ?ProviderPaymentStatus $source = null,
        ?ProviderEvent $event = null,
    ): Payment {
        return $this->applyStatusTransition($payment, $status, $source, $event)['payment'];
    }

    /**
     * Applique une transition sous verrou et indique si le statut a réellement
     * changé. Les audits terminaux ne se fient qu'à ce booléen : une transition
     * déjà appliquée par un webhook concurrent ne produit pas de doublon.
     *
     * @return array{payment: Payment, transitioned: bool}
     */
    private function applyStatusTransition(
        Payment $payment,
        PaymentStatus $status,
        ?ProviderPaymentStatus $source = null,
        ?ProviderEvent $event = null,
    ): array {
        return DB::transaction(function () use ($payment, $status, $source, $event): array {
            $locked = Payment::whereKey($payment->id)->lockForUpdate()->first();

            if ($locked === null) {
                throw new PaymentRejected('PAYMENT_NOT_FOUND', 'Paiement introuvable.', 404);
            }

            $order = Order::whereKey($locked->order_id)->lockForUpdate()->first();

            if ($order === null) {
                throw new PaymentRejected('ORDER_NOT_FOUND', 'Commande introuvable.', 404);
            }

            $current = PaymentStatus::from((string) $locked->status);

            // Un succès ne se dégrade jamais en échec, même si un webhook
            // tardif ou un rafraîchissement arrive après coup.
            if ($current->isSuccessful() && ! $status->isSuccessful() && $status !== PaymentStatus::Refunded) {
                return ['payment' => $locked, 'transitioned' => false];
            }

            // Un paiement remboursé ne redevient jamais approuvé, et un
            // événement `created` tardif ne ressuscite pas une tentative
            // terminale.
            if ($current === PaymentStatus::Refunded && $status !== PaymentStatus::Refunded) {
                return ['payment' => $locked, 'transitioned' => false];
            }

            if ($current->isTerminal() && $status === PaymentStatus::Pending) {
                return ['payment' => $locked, 'transitioned' => false];
            }

            if ($current === $status && $current !== PaymentStatus::Pending) {
                // Réparation idempotente : un paiement déjà approuvé dont la
                // commande n'a pas encore été créditée (crash entre les deux
                // écritures) est réconcilié au rejeu.
                if ($current === PaymentStatus::Approved
                    && ($order->paid_at === null || ! $order->isPaymentSuccessful())) {
                    $this->applyApproved($locked, $order);
                }

                return ['payment' => $locked->fresh(), 'transitioned' => false];
            }

            if ($status === PaymentStatus::Approved) {
                // Un webhook approuvé peut arriver sur une ancienne tentative
                // alors qu'une nouvelle est déjà en cours. Une seule ligne
                // active est permise : on annule les tentatives pending, sauf
                // si une autre tentative est déjà approuvée. Dans ce cas la
                // commande est déjà créditée, mais la charge arrivée en plus
                // doit être signalée pour remboursement, jamais ignorée.
                $otherApproved = Payment::query()
                    ->where('order_id', $order->id)
                    ->whereKeyNot($locked->id)
                    ->where('status', PaymentStatus::Approved->value)
                    ->exists();

                if ($otherApproved) {
                    $this->flagRefundRequiredForUncapturedCharge(
                        $locked,
                        $order,
                        'PAYMENT_MULTIPLE_APPROVED',
                    );

                    return ['payment' => $locked, 'transitioned' => false];
                }

                Payment::query()
                    ->where('order_id', $order->id)
                    ->whereKeyNot($locked->id)
                    ->where('status', PaymentStatus::Pending->value)
                    ->update([
                        'status' => PaymentStatus::Cancelled->value,
                        'failed_at' => now(),
                        'updated_at' => now(),
                    ]);
            }

            $attributes = ['status' => $status->value];

            if ($status === PaymentStatus::Approved) {
                if ($locked->paid_at === null) {
                    $attributes['paid_at'] = $source?->paidAt ?? now();
                }

                $attributes['failed_at'] = null;
            }

            if (in_array($status, [
                PaymentStatus::Declined,
                PaymentStatus::Cancelled,
                PaymentStatus::Expired,
            ], true) && $locked->failed_at === null) {
                $attributes['failed_at'] = now();
            }

            if ($status === PaymentStatus::Refunded) {
                $attributes['refunded_at'] = now();
            }

            if ($source?->providerReference !== null && $locked->provider_reference === null) {
                $attributes['provider_reference'] = $source->providerReference;
            }

            if ($locked->provider_reference === null && $event?->providerReference !== null) {
                $attributes['provider_reference'] = $event->providerReference;
            }

            $method = $source?->method ?? $event?->method;

            if ($method !== null && $locked->method === null) {
                $attributes['method'] = $method->value;
            }

            $locked->forceFill($attributes)->save();

            if ($status === PaymentStatus::Approved) {
                $this->applyApproved($locked, $order);
            } elseif ($status === PaymentStatus::Refunded) {
                $order->forceFill([
                    'payment_status' => PaymentStatus::Refunded->orderPaymentStatus(),
                ])->save();
            } elseif ($status->isTerminal() && ! $order->isPaymentSuccessful()) {
                $order->forceFill([
                    'payment_status' => $status->orderPaymentStatus(),
                ])->save();
            }

            return [
                'payment' => $locked->fresh(),
                'transitioned' => $current !== $status,
            ];
        });
    }

    private function applyApproved(Payment $payment, Order $order): void
    {
        // `paid_at` date la commande que le restaurant peut traiter. Un
        // paiement reçu après annulation ne la rouvre jamais : les fonds sont
        // tracés sur le paiement et le remboursement est signalé plus bas.
        if ($order->paid_at === null && (string) $order->status !== 'cancelled') {
            $order->paid_at = $payment->paid_at ?? now();
        }

        $order->payment_status = PaymentStatus::Approved->orderPaymentStatus();
        $order->save();

        // Paiement reçu après annulation : la commande reste annulée, aucune
        // préparation ne doit démarrer, et un remboursement est à traiter.
        if ((string) $order->status === 'cancelled') {
            $this->flagRefundRequired($payment, 'PAYMENT_CANCELLED_ORDER');
        }
    }

    private function assertPayable(Order $order): void
    {
        if ((string) $order->payment_method !== 'mobile_money') {
            throw new PaymentRejected(
                'PAYMENT_METHOD_UNAVAILABLE',
                'Cette commande se règle en espèces au retrait ou à la livraison.',
                422,
            );
        }

        if ($order->isPaymentSuccessful() || $order->paid_at !== null) {
            throw new PaymentRejected(
                'PAYMENT_ALREADY_SUCCEEDED',
                'Cette commande est déjà payée.',
                409,
            );
        }

        if ((string) $order->status === 'cancelled') {
            throw new PaymentRejected(
                'PAYMENT_ORDER_CANCELLED',
                'Cette commande est annulée.',
                409,
            );
        }

        if (in_array((string) $order->status, ['delivered'], true)) {
            throw new PaymentRejected(
                'PAYMENT_ORDER_NOT_PAYABLE',
                'Cette commande ne peut plus être payée.',
                409,
            );
        }

        if ((int) $order->total <= 0 || (int) $order->total % 100 !== 0) {
            // Le XOF n'a pas de sous-unité : un total en centimes doit être
            // convertible en unités entières avant l'appel au prestataire.
            throw new PaymentRejected(
                'PAYMENT_INVALID_AMOUNT',
                'Montant invalide.',
                422,
            );
        }
    }

    private function isExpired(Payment $payment): bool
    {
        return $payment->expires_at !== null
            && $payment->expires_at->lessThanOrEqualTo(now());
    }

    private function findPaymentForEvent(ProviderEvent $event): ?Payment
    {
        $query = Payment::query();

        if ($event->merchantReference !== null) {
            $payment = (clone $query)
                ->where('merchant_reference', $event->merchantReference)
                ->first();

            if ($payment !== null) {
                return $payment;
            }
        }

        if ($event->providerReference !== null) {
            return (clone $query)
                ->where('provider', $this->provider->name())
                ->where('provider_reference', $event->providerReference)
                ->first();
        }

        return null;
    }

    /**
     * Réserve l'identifiant d'événement avant le traitement. Une ligne déjà
     * terminée renvoie null (rejeu acquitté) ; une ligne non traitée est
     * reprise pour couvrir un crash entre réception et application.
     */
    private function claimEvent(ProviderEvent $event, ?Payment $payment): ?PaymentEvent
    {
        $existing = PaymentEvent::query()
            ->where('provider', $this->provider->name())
            ->where('provider_event_id', $event->eventId)
            ->first();

        if ($existing !== null) {
            return $this->claimExistingEvent($existing);
        }

        try {
            return PaymentEvent::create([
                'payment_id' => $payment?->id,
                'provider' => $this->provider->name(),
                'provider_event_id' => $event->eventId,
                'event_type' => $event->type,
                'provider_reference' => $event->providerReference,
                'merchant_reference' => $event->merchantReference,
                'status' => $event->status->value,
                'amount' => $event->amount,
                'currency' => $event->currency,
                'payload' => $event->payload,
            ]);
        } catch (QueryException $exception) {
            if (! $this->isEventCollision($exception)) {
                throw $exception;
            }

            $existing = PaymentEvent::query()
                ->where('provider', $this->provider->name())
                ->where('provider_event_id', $event->eventId)
                ->first();

            return $existing === null ? null : $this->claimExistingEvent($existing);
        }
    }

    private function claimExistingEvent(PaymentEvent $event): ?PaymentEvent
    {
        if ($event->processed_at !== null) {
            return null;
        }

        // Un paiement inconnu peut apparaître après une course avec
        // l'initiation : ce rejet est réessayable. Un montant incohérent reste
        // définitif.
        if ($event->rejection_reason !== null
            && $event->rejection_reason !== 'PAYMENT_UNKNOWN_PAYMENT') {
            return null;
        }

        return $event;
    }

    private function providerCurrencyMatches(?string $providerCurrencyId, Payment $payment): bool
    {
        if ($providerCurrencyId === null || $providerCurrencyId === '') {
            return false;
        }

        $metadata = $payment->metadata ?? [];
        $stored = $metadata['provider_currency_id'] ?? null;

        // FedaPay renvoie parfois `currency_id` dans le webhook sans l'avoir
        // répété à la création. La plateforme est mono-devise XOF : un
        // identifiant présent suffit alors que l'ISO soit déjà connu ou non.
        if ($stored === null || $stored === '') {
            return true;
        }

        return (string) $stored === $providerCurrencyId;
    }

    private function statusMatchesPayment(ProviderPaymentStatus $status, Payment $payment): bool
    {
        // Une réponse relue sur une autre transaction ne doit jamais créditer,
        // expirer ou rembourser ce paiement.
        if ($status->providerReference !== ''
            && (string) $payment->provider_reference !== ''
            && $status->providerReference !== (string) $payment->provider_reference) {
            return false;
        }

        if ($status->status === PaymentStatus::Approved) {
            // Un succès relu sans montant ni devise ne peut pas être comparé :
            // on refuse plutôt que de créditer à l'aveugle, comme le webhook.
            if ($status->amount === null) {
                return false;
            }

            if ($status->currency === null
                && ! $this->providerCurrencyMatches($status->providerCurrencyId, $payment)) {
                return false;
            }
        }

        if ($status->amount !== null && $status->amount !== (int) $payment->amount) {
            return false;
        }

        if ($status->currency !== null
            && strtoupper($status->currency) !== strtoupper((string) $payment->currency)) {
            return false;
        }

        if ($status->providerCurrencyId !== null) {
            $metadata = $payment->metadata ?? [];
            $stored = $metadata['provider_currency_id'] ?? null;

            if ($stored !== null
                && $stored !== ''
                && (string) $stored !== $status->providerCurrencyId) {
                return false;
            }
        }

        if ($status->merchantReference !== null
            && $status->merchantReference !== ''
            && $status->merchantReference !== (string) $payment->merchant_reference) {
            return false;
        }

        return true;
    }

    private function eventMatchesPayment(ProviderEvent $event, Payment $payment): bool
    {
        // Un succès sans montant ne peut pas être comparé, et la devise doit
        // être connue soit par son ISO, soit par l'identifiant de devise du
        // prestataire enregistré à l'initiation. Sinon, refus plutôt qu'un
        // crédit à l'aveugle.
        if ($event->status === PaymentStatus::Approved) {
            if ($event->amount === null) {
                return false;
            }

            if ($event->currency === null && ! $this->providerCurrencyMatches($event->providerCurrencyId, $payment)) {
                return false;
            }
        }

        if ($event->merchantReference !== null
            && $event->merchantReference !== ''
            && $event->merchantReference !== (string) $payment->merchant_reference) {
            return false;
        }

        if (! $this->statusMatchesPayment(new ProviderPaymentStatus(
            providerReference: $event->providerReference ?? (string) $payment->provider_reference,
            status: $event->status,
            amount: $event->amount,
            currency: $event->currency,
            merchantReference: $event->merchantReference,
            providerCurrencyId: $event->providerCurrencyId,
        ), $payment)) {
            return false;
        }

        $order = $payment->order;

        if ($order === null) {
            return false;
        }

        if ((int) $payment->amount !== (int) $order->total
            || strtoupper((string) $payment->currency) !== strtoupper((string) $order->currency)) {
            return false;
        }

        return true;
    }

    private function merchantReference(): string
    {
        return 'PAY-'.now()->format('Ymd').'-'.strtoupper(Str::random(10));
    }

    private function isActiveAttemptCollision(QueryException $exception): bool
    {
        return ($exception->errorInfo[0] ?? null) === '23505'
            && str_contains($exception->getMessage(), 'payments_one_active_per_order');
    }

    private function isReferenceCollision(QueryException $exception): bool
    {
        return ($exception->errorInfo[0] ?? null) === '23505'
            && str_contains($exception->getMessage(), 'payments_merchant_reference_unique');
    }

    private function isEventCollision(QueryException $exception): bool
    {
        return ($exception->errorInfo[0] ?? null) === '23505'
            && str_contains($exception->getMessage(), 'payment_events_provider_provider_event_id_unique');
    }
}
