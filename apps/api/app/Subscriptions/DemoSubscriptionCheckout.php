<?php

declare(strict_types=1);

namespace App\Subscriptions;

use App\Audit\AuditRecorder;
use App\Models\Plan;
use App\Models\Restaurant;
use App\Models\SubscriptionPayment;
use App\Models\User;
use App\Payments\PaymentMethod;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Souscription payée en mode démo (ADR-035).
 *
 * Le prix est relu sur le plan en base, le paiement simulé est validé dans la
 * même transaction, puis le plan est activé par `SubscriptionService::assign`.
 * Rejouer la même souscription renvoie le paiement existant sans en créer un
 * second. Aucun appel réseau, aucune donnée carte.
 */
final class DemoSubscriptionCheckout
{
    public function __construct(
        private readonly SubscriptionService $subscriptions,
        private readonly AuditRecorder $audit,
    ) {}

    public function purchase(User $user, Restaurant $restaurant, Plan $plan): SubscriptionPurchase
    {
        return DB::transaction(function () use ($user, $restaurant, $plan): SubscriptionPurchase {
            Restaurant::whereKey($restaurant->getKey())->lockForUpdate()->first();

            $before = $this->subscriptions->current($restaurant);

            if ($before->isActive && $before->plan->getKey() === $plan->getKey()) {
                $existing = SubscriptionPayment::query()
                    ->where('restaurant_id', $restaurant->getKey())
                    ->where('plan_id', $plan->getKey())
                    ->where('status', 'approved')
                    ->latest('id')
                    ->first();

                if ($existing !== null) {
                    return new SubscriptionPurchase($existing, $before, false);
                }
            }

            $payment = SubscriptionPayment::create([
                'restaurant_id' => $restaurant->getKey(),
                'plan_id' => $plan->getKey(),
                'provider' => 'demo',
                'merchant_reference' => 'SUB-'.now()->format('Ymd').'-'.strtoupper(Str::random(10)),
                'status' => 'pending',
                'amount' => (int) $plan->price,
                'currency' => (string) $plan->currency,
            ]);

            $this->audit->subscriptionPaymentInitiated($payment);

            $assignment = $this->subscriptions->assign($restaurant, $plan);

            $payment->forceFill([
                'subscription_id' => $assignment->subscription->getKey(),
                'status' => 'approved',
                'method' => PaymentMethod::Demo->value,
                'paid_at' => now(),
            ])->save();

            $assignment->subscription->forceFill([
                'payment_id' => (string) $payment->merchant_reference,
            ])->save();

            $this->audit->subscriptionPaymentSucceeded($payment);
            $this->audit->subscriptionPurchased(
                $user,
                $assignment->subscription,
                $restaurant,
                $assignment->before,
                $assignment->after,
            );

            return new SubscriptionPurchase($payment->fresh(), $assignment->after, true);
        });
    }
}
