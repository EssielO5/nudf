<?php

declare(strict_types=1);

namespace App\Audit;

use App\Jobs\WriteAuditEvent;
use App\Models\Order;
use App\Models\User;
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
    ): void {
        $actor ??= $this->currentActor();
        $request = request();
        $now = now();
        $maxBytes = (int) config('audit.max_payload_bytes', 8192);

        $row = [
            'actor_type' => $actor->type,
            'actor_id' => $actor->id,
            'type' => $type->value,
            'subject_type' => $subject === null ? null : Str::snake(class_basename($subject)),
            'subject_id' => $subject?->getKey() === null ? null : (int) $subject->getKey(),
            'before' => AuditPayload::encode($before, $maxBytes),
            'after' => AuditPayload::encode($after, $maxBytes),
            'request_id' => $this->cleanString($request->attributes->get('request_id'), 64),
            'ip_address' => $this->cleanString($request->ip(), 45),
            'user_agent' => $this->cleanString($request->userAgent(), 255),
            'occurred_at' => $now->toDateTimeString(),
            'created_at' => $now->toDateTimeString(),
            'updated_at' => $now->toDateTimeString(),
        ];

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

    public function orderStatusChanged(Order $order, string $from, string $to): void
    {
        $this->record(
            AuditEventType::OrderStatusChanged,
            $order,
            ['status' => $from],
            ['status' => $to],
        );
    }

    public function paymentSucceeded(Order $order, string $from): void
    {
        $this->paymentEvent(AuditEventType::PaymentSucceeded, $order, $from);
    }

    public function paymentRefunded(Order $order, string $from): void
    {
        $this->paymentEvent(AuditEventType::PaymentRefunded, $order, $from);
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
        $this->record(
            AuditEventType::AdminAction,
            $subject,
            $before,
            ['action' => $action] + $after,
            AuditActor::user($admin),
        );
    }

    private function paymentEvent(AuditEventType $type, Order $order, string $from): void
    {
        $this->record(
            $type,
            $order,
            ['payment_status' => $from],
            [
                'payment_status' => (string) $order->payment_status,
                'amount' => (int) $order->total,
                'currency' => (string) $order->currency,
            ],
        );
    }

    private function currentActor(): AuditActor
    {
        $user = auth()->user();

        return $user instanceof User
            ? AuditActor::user($user)
            : AuditActor::system();
    }

    private function cleanString(?string $value, int $maxLength): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = trim($value);

        if ($value === '') {
            return null;
        }

        return mb_substr($value, 0, $maxLength);
    }
}
