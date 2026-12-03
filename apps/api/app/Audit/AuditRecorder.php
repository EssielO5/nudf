<?php

declare(strict_types=1);

namespace App\Audit;

use App\Http\Middleware\AssignRequestId;
use App\Jobs\WriteAuditEvent;
use App\Models\ErrorEvent;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Refund;
use App\Models\Restaurant;
use App\Models\Settlement;
use App\Models\Subscription;
use App\Models\SubscriptionPayment;
use App\Models\User;
use App\Payments\ProviderEvent;
use App\Subscriptions\CurrentSubscription;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Service d'écriture du journal d'audit (ticket #55, ADR-021).
 *
 * Point d'écriture unique : les actions existantes et les hooks des lots
 * suivants passent par ici. Le contexte de requête (identifiant, IP, user
 * agent) est lu sur la requête courante ; hors requête, il reste vide.
 *
 * Les événements partent dans la queue après le commit de l'action
 * (`WriteAuditEvent`) et sont insérés par le worker. Les payloads sont
 * expurgés et bornés par `AuditPayload`.
 */
final class AuditRecorder
{
    /**
     * @param  array<string, mixed>|null  $before
     * @param  array<string, mixed>|null  $after
     */
    public function record(
        AuditEventType $type,
        ?Model $subject = null,
        ?array $before = null,
        ?array $after = null,
        ?AuditActor $actor = null,
        bool $immediate = false,
    ): void {
        $actor ??= $this->currentActor();
        $request = request();
        $now = now();
        $maxBytes = (int) config('audit.max_payload_bytes', 8192);

        // Le middleware HTTP pose toujours un request_id, même généré. Son
        // absence signifie console ou worker : l'IP et le user agent de la
        // requête console ("127.0.0.1", "Symfony") ne doivent pas entrer dans
        // le journal.
        $requestId = $request->attributes->get(AssignRequestId::ATTRIBUTE);
        $requestId = is_string($requestId) ? AuditPayload::cleanString($requestId, 64) : null;
        $hasHttpContext = $requestId !== null;

        $row = [
            'actor_type' => $actor->type,
            'actor_id' => $actor->id,
            'type' => $type->value,
            'subject_type' => $subject === null ? null : Str::snake(class_basename($subject)),
            'subject_id' => $subject?->getKey() === null ? null : (int) $subject->getKey(),
            'before' => AuditPayload::encode($before, $maxBytes),
            'after' => AuditPayload::encode($after, $maxBytes),
            'request_id' => $requestId,
            'ip_address' => $hasHttpContext ? AuditPayload::cleanString($request->ip(), 45) : null,
            'user_agent' => $hasHttpContext ? AuditPayload::cleanString($request->userAgent(), 255) : null,
            'occurred_at' => $now->toDateTimeString(),
            'created_at' => $now->toDateTimeString(),
            'updated_at' => $now->toDateTimeString(),
        ];

        // Les actions sensibles (révélation de PII) exigent une preuve avant
        // la réponse : l'insertion directe ne dépend pas d'un worker. Dans une
        // transaction, elle attend le commit pour ne pas journaliser un
        // rollback, puis s'écrit toujours sans file.
        if ($immediate) {
            if (DB::transactionLevel() === 0) {
                WriteAuditEvent::insertRows([$row]);
            } else {
                DB::connection()->afterCommit(static function () use ($row): void {
                    WriteAuditEvent::insertRows([$row]);
                });
            }

            return;
        }

        // Mise en file après le commit : un rollback ne laisse pas d'événement
        // orphelin. Si la file est indisponible, l'insertion directe évite de
        // perdre la preuve et de renvoyer une erreur après une action réussie.
        DB::connection()->afterCommit(function () use ($row): void {
            try {
                WriteAuditEvent::dispatch([$row]);
            } catch (\Throwable $exception) {
                Log::critical('audit.dispatch_failed', [
                    'type' => $row['type'],
                    'exception' => $exception::class,
                ]);

                DB::table('audit_events')->insert([$row]);
            }
        });
    }

    public function orderCreated(Order $order): void
    {
        $this->record(
            AuditEventType::OrderCreated,
            $order,
            after: [
                'status' => (string) $order->status,
                'total' => (int) $order->total,
                'currency' => (string) $order->currency,
            ],
        );
    }

    /**
     * @param  array<string, mixed>  $after
     */
    public function orderStatusChanged(Order $order, string $from, string $to, array $after = []): void
    {
        $this->record(
            AuditEventType::OrderStatusChanged,
            $order,
            ['status' => $from],
            ['status' => $to] + $after,
        );
    }

    /**
     * Lecture d'une commande par un admin pour le support (ticket #75).
     *
     * Le payload ne contient que des champs métier non personnels : statut et
     * mode de remise. Le nom, le téléphone, l'adresse et la référence publique
     * du client restent hors du journal, comme pour `order_created` ; le
     * sujet `order` et son identifiant suffisent à retrouver la commande.
     */
    public function adminOrderViewed(User $admin, Order $order): void
    {
        $this->assertAdmin($admin);

        $this->record(
            AuditEventType::AdminOrderViewed,
            $order,
            after: [
                'status' => (string) $order->status,
                'fulfillment_type' => (string) $order->fulfillment_type,
            ],
            actor: AuditActor::user($admin),
            immediate: true,
        );
    }

    /**
     * Révélation explicite des coordonnées client (ticket #75).
     *
     * Seule la liste des champs révélés est journalisée, jamais leur valeur :
     * le journal prouve l'action sans devenir une seconde copie des PII.
     *
     * @param  list<string>  $fields
     */
    public function adminOrderPersonalDataRevealed(
        User $admin,
        Order $order,
        array $fields,
    ): void {
        $this->assertAdmin($admin);

        $this->record(
            AuditEventType::AdminOrderPersonalDataRevealed,
            $order,
            after: ['fields' => array_values($fields)],
            actor: AuditActor::user($admin),
            immediate: true,
        );
    }

    /**
     * Consultation de la liste du journal d'erreurs par un admin (ticket #58).
     *
     * Seuls les noms des filtres appliqués sont conservés : une recherche peut
     * contenir un nom ou un email.
     *
     * @param  list<string>  $filters
     */
    public function adminErrorEventsListed(User $admin, array $filters): void
    {
        $this->assertAdmin($admin);

        $this->record(
            AuditEventType::AdminErrorEventsListed,
            after: ['filters' => array_values($filters)],
            actor: AuditActor::user($admin),
            immediate: true,
        );
    }

    /**
     * Consultation de la liste admin des restaurants (ticket #66).
     *
     * La liste expose le contact du responsable des fiches `pending`,
     * `rejected` et `suspended` : la lecture est tracée. Seuls les noms des
     * filtres appliqués sont journalisés, jamais leurs valeurs.
     *
     * @param  list<string>  $filters
     */
    public function adminRestaurantsListed(User $admin, array $filters): void
    {
        $this->assertAdmin($admin);

        $this->record(
            AuditEventType::AdminRestaurantsListed,
            after: ['filters' => array_values($filters)],
            actor: AuditActor::user($admin),
            immediate: true,
        );
    }

    /**
     * Lecture du détail masqué d'une erreur par un admin (ticket #58).
     */
    public function adminErrorEventViewed(User $admin, ErrorEvent $event): void
    {
        $this->assertAdmin($admin);

        $this->record(
            AuditEventType::AdminErrorEventViewed,
            $event,
            after: ['level' => (string) $event->level, 'type' => (string) $event->type],
            actor: AuditActor::user($admin),
            immediate: true,
        );
    }

    /**
     * Révélation explicite du contexte de requête et de la trace (ticket #58).
     *
     * Seule la liste des champs révélés est journalisée, jamais leur valeur.
     *
     * @param  list<string>  $fields
     */
    public function adminErrorEventRevealed(User $admin, ErrorEvent $event, array $fields): void
    {
        $this->assertAdmin($admin);

        $this->record(
            AuditEventType::AdminErrorEventRevealed,
            $event,
            after: ['fields' => array_values($fields)],
            actor: AuditActor::user($admin),
            immediate: true,
        );
    }

    /**
     * Anonymisation ciblée des erreurs d'un utilisateur (ticket #58, RGPD).
     *
     * Le sujet est le compte concerné ; seul le nombre de lignes détachées est
     * conservé. L'acteur est le système : la commande console n'a pas de
     * session.
     */
    public function errorEventsAnonymized(int $userId, int $count): void
    {
        $now = now()->toDateTimeString();

        WriteAuditEvent::insertRows([[
            'actor_type' => AuditActor::system()->type,
            'actor_id' => AuditActor::system()->id,
            'type' => AuditEventType::ErrorEventsAnonymized->value,
            'subject_type' => 'user',
            'subject_id' => $userId,
            'before' => null,
            'after' => AuditPayload::encode(['count' => $count], (int) config('audit.max_payload_bytes', 8192)),
            'request_id' => null,
            'ip_address' => null,
            'user_agent' => null,
            'occurred_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ]]);
    }

    /**
     * Initiation d'une tentative de paiement (ticket #82, ADR-032).
     *
     * Le payload garde la référence marchande, le provider, le montant et la
     * devise, jamais la référence prestataire brute ni une donnée client.
     */
    public function paymentInitiated(Order $order, Payment $payment): void
    {
        $this->record(
            AuditEventType::PaymentInitiated,
            $order,
            after: [
                'payment_reference' => (string) $payment->merchant_reference,
                'provider' => (string) $payment->provider,
                'payment_status' => (string) $payment->status,
                'amount' => (int) $payment->amount,
                'currency' => (string) $payment->currency,
            ],
        );
    }

    public function paymentFailed(Order $order, Payment $payment, string $reason): void
    {
        $this->record(
            AuditEventType::PaymentFailed,
            $order,
            after: [
                'payment_reference' => (string) $payment->merchant_reference,
                'provider' => (string) $payment->provider,
                'payment_status' => (string) $payment->status,
                'reason' => $reason,
            ],
        );
    }

    public function paymentRefundRequired(Order $order, Payment $payment, string $reason): void
    {
        $this->record(
            AuditEventType::PaymentRefundRequired,
            $order,
            after: [
                'payment_reference' => (string) $payment->merchant_reference,
                'payment_status' => (string) $payment->status,
                'amount' => (int) $payment->amount,
                'currency' => (string) $payment->currency,
                'reason' => $reason,
            ],
        );
    }

    public function paymentWebhookReceived(Order $order, ProviderEvent $event, string $outcome): void
    {
        $this->record(
            AuditEventType::PaymentWebhookReceived,
            $order,
            after: [
                'event_type' => $event->type,
                'payment_status' => $event->status->value,
                'outcome' => $outcome,
                'amount' => $event->amount,
                'currency' => $event->currency,
            ],
        );
    }

    public function paymentSucceeded(
        Order $order,
        string $from,
        ?int $amount = null,
        ?string $currency = null,
        ?string $providerReference = null,
    ): void {
        $this->paymentEvent(
            AuditEventType::PaymentSucceeded,
            $order,
            $from,
            $amount,
            $currency,
            $providerReference,
        );
    }

    public function paymentRefunded(
        Order $order,
        string $from,
        ?int $amount = null,
        ?string $currency = null,
        ?string $providerReference = null,
    ): void {
        $this->paymentEvent(
            AuditEventType::PaymentRefunded,
            $order,
            $from,
            $amount,
            $currency,
            $providerReference,
        );
    }

    public function paymentStatusChanged(Order $order, string $from, string $to): void
    {
        $this->record(
            AuditEventType::PaymentStatusChanged,
            $order,
            ['payment_status' => $from],
            ['payment_status' => $to],
        );
    }

    /**
     * Demande de remboursement par un admin (ticket #84, ADR-019).
     *
     * Le motif libre peut contenir des données personnelles : le journal ne
     * garde que sa présence et sa longueur, comme pour un motif de refus
     * d'onboarding. Aucune donnée carte n'entre dans le payload.
     */
    public function refundRequested(User $admin, Refund $refund): void
    {
        $this->assertAdmin($admin);

        $this->record(
            AuditEventType::RefundRequested,
            $refund,
            after: [
                'payment_reference' => (string) $refund->payment?->merchant_reference,
                'payment_status' => (string) $refund->payment?->status,
                'refund_status' => (string) $refund->status,
                'channel' => (string) $refund->channel,
                'method' => (string) $refund->method,
                'amount' => (int) $refund->amount,
                'currency' => (string) $refund->currency,
                'reason_present' => $refund->reason !== '',
                'reason_length' => mb_strlen((string) $refund->reason),
            ],
            actor: AuditActor::user($admin),
        );
    }

    public function refundProcessed(User $admin, Refund $refund, string $from): void
    {
        $this->assertAdmin($admin);

        $after = [
            'payment_reference' => (string) $refund->payment?->merchant_reference,
            'refund_status' => (string) $refund->status,
            'method' => (string) $refund->method,
            'amount' => (int) $refund->amount,
            'currency' => (string) $refund->currency,
        ];

        if ($refund->provider_reference !== null) {
            $after['provider_reference'] = (string) $refund->provider_reference;
        }

        $this->record(
            AuditEventType::RefundProcessed,
            $refund,
            ['refund_status' => $from],
            $after,
            actor: AuditActor::user($admin),
        );
    }

    public function refundFailed(User $admin, Refund $refund, string $from, string $reason): void
    {
        $this->assertAdmin($admin);

        $this->record(
            AuditEventType::RefundFailed,
            $refund,
            ['refund_status' => $from],
            [
                'payment_reference' => (string) $refund->payment?->merchant_reference,
                'refund_status' => (string) $refund->status,
                'method' => (string) $refund->method,
                'amount' => (int) $refund->amount,
                'currency' => (string) $refund->currency,
                'reason' => $reason,
            ],
            actor: AuditActor::user($admin),
        );
    }

    /**
     * Approbation de la demande par l'admin qui l'enregistre (ticket #84).
     *
     * L'événement reste distinct de la demande et du traitement pour que le
     * journal permette de reconstituer approbation, refus et exécution.
     */
    public function refundApproved(User $admin, Refund $refund): void
    {
        $this->assertAdmin($admin);

        $this->record(
            AuditEventType::RefundApproved,
            $refund,
            after: [
                'payment_reference' => (string) $refund->payment?->merchant_reference,
                'refund_status' => (string) $refund->status,
                'channel' => (string) $refund->channel,
                'method' => (string) $refund->method,
                'amount' => (int) $refund->amount,
                'currency' => (string) $refund->currency,
            ],
            actor: AuditActor::user($admin),
        );
    }

    /**
     * Reversement restaurant enregistré (ticket #84). Le payload porte les
     * montants et le nombre de paiements, jamais une coordonnée bancaire ou
     * un contact.
     */
    public function settlementRecorded(User $admin, Settlement $settlement): void
    {
        $this->assertAdmin($admin);

        $this->record(
            AuditEventType::SettlementRecorded,
            $settlement,
            after: [
                'restaurant_id' => (int) $settlement->restaurant_id,
                'reference' => (string) $settlement->reference,
                'gross_amount' => (int) $settlement->gross_amount,
                'fee_amount' => (int) $settlement->fee_amount,
                'net_amount' => (int) $settlement->net_amount,
                'currency' => (string) $settlement->currency,
                'payment_count' => (int) $settlement->payment_count,
                'period_start' => $settlement->period_start?->toDateString(),
                'period_end' => $settlement->period_end?->toDateString(),
            ],
            actor: AuditActor::user($admin),
        );
    }

    /**
     * Changement de plan ou de statut d'abonnement par un admin (ADR-033).
     *
     * Le payload garde le plan et le statut avant et après, jamais un prix
     * fourni par le client, une référence de paiement ou une donnée bancaire.
     */
    public function subscriptionChanged(
        User $admin,
        Subscription $subscription,
        Restaurant $restaurant,
        CurrentSubscription $before,
        CurrentSubscription $after,
    ): void {
        $this->assertAdmin($admin);

        $this->record(
            AuditEventType::SubscriptionChanged,
            $subscription,
            before: [
                'restaurant_id' => (int) $restaurant->getKey(),
                'plan' => (string) $before->plan->code,
                'status' => $before->status->value,
                'is_active' => $before->isActive,
            ],
            after: [
                'restaurant_id' => (int) $restaurant->getKey(),
                'plan' => (string) $after->plan->code,
                'status' => $after->status->value,
                'is_active' => $after->isActive,
            ],
            actor: AuditActor::user($admin),
        );
    }

    /**
     * Initiation d'un paiement d'abonnement en mode démo (ADR-035).
     */
    public function subscriptionPaymentInitiated(SubscriptionPayment $payment): void
    {
        $this->record(
            AuditEventType::SubscriptionPaymentInitiated,
            $payment,
            after: $this->subscriptionPaymentPayload($payment),
        );
    }

    public function subscriptionPaymentSucceeded(SubscriptionPayment $payment): void
    {
        $this->record(
            AuditEventType::SubscriptionPaymentSucceeded,
            $payment,
            before: ['status' => 'pending'],
            after: $this->subscriptionPaymentPayload($payment),
        );
    }

    /**
     * Changement de plan déclenché par le paiement du restaurateur (ADR-035).
     * Même forme que `subscriptionChanged`, avec le restaurateur comme acteur.
     */
    public function subscriptionPurchased(
        User $owner,
        Subscription $subscription,
        Restaurant $restaurant,
        CurrentSubscription $before,
        CurrentSubscription $after,
    ): void {
        $this->record(
            AuditEventType::SubscriptionChanged,
            $subscription,
            before: [
                'restaurant_id' => (int) $restaurant->getKey(),
                'plan' => (string) $before->plan->code,
                'status' => $before->status->value,
                'is_active' => $before->isActive,
            ],
            after: [
                'restaurant_id' => (int) $restaurant->getKey(),
                'plan' => (string) $after->plan->code,
                'status' => $after->status->value,
                'is_active' => $after->isActive,
            ],
            actor: AuditActor::user($owner),
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function subscriptionPaymentPayload(SubscriptionPayment $payment): array
    {
        return [
            'payment_reference' => (string) $payment->merchant_reference,
            'provider' => (string) $payment->provider,
            'status' => (string) $payment->status,
            'plan_id' => (int) $payment->plan_id,
            'amount' => (int) $payment->amount,
            'currency' => (string) $payment->currency,
            'method' => $payment->method,
        ];
    }

    /**
     * Hooks d'authentification (ticket #59).
     *
     * `method` vaut `email` ou `phone` : le type d'identifiant suffit au
     * support, la valeur elle-même reste hors du journal (PII).
     */
    public function authRegistered(User $user): void
    {
        $this->record(
            AuditEventType::AuthRegistered,
            $user,
            after: ['role' => (string) $user->role],
            actor: AuditActor::user($user),
        );
    }

    public function authLoginSucceeded(User $user, string $method): void
    {
        $this->record(
            AuditEventType::AuthLoginSucceeded,
            $user,
            after: ['method' => $method, 'role' => (string) $user->role],
            actor: AuditActor::user($user),
        );
    }

    public function authLoginFailed(?User $user, string $method): void
    {
        $this->record(
            AuditEventType::AuthLoginFailed,
            $user,
            after: ['method' => $method],
            // Une tentative échouée n'est jamais authentifiée : le compte
            // connu reste le sujet, pas l'acteur de l'action.
            actor: AuditActor::system(),
        );
    }

    public function authLogout(User $user): void
    {
        $this->record(
            AuditEventType::AuthLogout,
            $user,
            actor: AuditActor::user($user),
        );
    }

    public function authPasswordResetRequested(User $user): void
    {
        $this->record(
            AuditEventType::AuthPasswordResetRequested,
            $user,
            // Demande anonyme : seule la connaissance de l'email est requise.
            actor: AuditActor::system(),
        );
    }

    public function authPasswordReset(User $user): void
    {
        $this->record(
            AuditEventType::AuthPasswordReset,
            $user,
            actor: AuditActor::user($user),
        );
    }

    public function authEmailVerified(User $user): void
    {
        $this->record(
            AuditEventType::AuthEmailVerified,
            $user,
            actor: AuditActor::user($user),
        );
    }

    /**
     * Mise à jour du profil client (ticket #74).
     *
     * `$changedFields` ne porte que des noms de champs : ni l'ancienne ni la
     * nouvelle valeur (email, téléphone, nom) n'entrent dans le journal.
     *
     * @param  list<string>  $changedFields
     */
    public function clientProfileUpdated(User $user, array $changedFields): void
    {
        $this->record(
            AuditEventType::ClientProfileUpdated,
            $user,
            after: ['changed_fields' => array_values($changedFields)],
            actor: AuditActor::user($user),
        );
    }

    /**
     * Refus d'un changement de profil client (ticket #74).
     *
     * Une tentative avec un mauvais mot de passe actuel reste une action
     * sensible : le journal garde le compte et le motif de refus, jamais la
     * valeur saisie.
     */
    public function clientProfileUpdateRejected(User $user, string $reason): void
    {
        $this->record(
            AuditEventType::ClientProfileUpdateRejected,
            $user,
            after: ['reason' => $reason],
            actor: AuditActor::user($user),
        );
    }

    /**
     * Soumission d'une fiche restaurant par son propriétaire (ticket #60).
     *
     * Le payload ne reprend que des champs métier publics : le téléphone,
     * l'email et l'adresse sont expurgés par `AuditPayload`.
     */
    public function restaurantOnboardingSubmitted(Restaurant $restaurant): void
    {
        $this->record(
            AuditEventType::RestaurantOnboardingSubmitted,
            $restaurant,
            after: [
                'onboarding_status' => 'pending',
                'name' => $restaurant->name,
                'city' => $restaurant->city,
                'cuisine_type' => $restaurant->cuisine_type,
            ],
        );
    }

    public function restaurantOnboardingApproved(
        User $admin,
        Restaurant $restaurant,
        string $from,
    ): void {
        $this->onboardingDecision(
            AuditEventType::RestaurantOnboardingApproved,
            $admin,
            $restaurant,
            $from,
            'approved',
        );
    }

    public function restaurantOnboardingRejected(
        User $admin,
        Restaurant $restaurant,
        string $from,
        string $reason,
    ): void {
        $this->onboardingDecision(
            AuditEventType::RestaurantOnboardingRejected,
            $admin,
            $restaurant,
            $from,
            'rejected',
            $reason,
        );
    }

    public function restaurantOnboardingSuspended(
        User $admin,
        Restaurant $restaurant,
        string $from,
        string $reason,
    ): void {
        $this->onboardingDecision(
            AuditEventType::RestaurantOnboardingSuspended,
            $admin,
            $restaurant,
            $from,
            'suspended',
            $reason,
        );
    }

    /**
     * Hook prêt pour les actions admin (validation, suspension, remboursement).
     *
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     */
    public function adminAction(
        User $admin,
        Model $subject,
        string $action,
        array $before = [],
        array $after = [],
    ): void {
        $this->assertAdmin($admin);

        $this->record(
            AuditEventType::AdminAction,
            $subject,
            $before,
            ['action' => $action] + $after,
            AuditActor::user($admin),
        );
    }

    /**
     * Décision d'onboarding : le motif lui-même n'entre pas dans le journal
     * (il peut contenir des données personnelles). Le payload garde le statut
     * avant/après et la présence d'un motif ; la valeur vit sur la fiche.
     */
    private function onboardingDecision(
        AuditEventType $type,
        User $admin,
        Restaurant $restaurant,
        string $from,
        string $to,
        ?string $reason = null,
    ): void {
        $this->assertAdmin($admin);

        $after = ['onboarding_status' => $to];

        if ($reason !== null) {
            $after['reason_present'] = true;
            $after['reason_length'] = mb_strlen($reason);
        }

        $this->record(
            $type,
            $restaurant,
            ['onboarding_status' => $from],
            $after,
            AuditActor::user($admin),
        );
    }

    private function assertAdmin(User $user): void
    {
        if (! $user->hasRole('admin')) {
            throw new \InvalidArgumentException('Seul un compte admin peut journaliser une action admin.');
        }
    }

    private function paymentEvent(
        AuditEventType $type,
        Order $order,
        string $from,
        ?int $amount = null,
        ?string $currency = null,
        ?string $providerReference = null,
    ): void {
        $after = [
            'payment_status' => (string) $order->payment_status,
            'amount' => $amount ?? (int) $order->total,
            'currency' => $currency ?? (string) $order->currency,
        ];

        if ($providerReference !== null) {
            $after['provider_reference'] = $providerReference;
        }

        $this->record($type, $order, ['payment_status' => $from], $after);
    }

    private function currentActor(): AuditActor
    {
        $user = auth()->user();

        return $user instanceof User
            ? AuditActor::user($user)
            : AuditActor::system();
    }
}
