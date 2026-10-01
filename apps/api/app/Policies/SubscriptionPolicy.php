<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\User;
use App\Models\Subscription;
use Illuminate\Auth\Access\Response;

class SubscriptionPolicy
{
    public function view(User $user, Subscription $subscription): Response
    {
        if ($user->hasRole('admin')) {
            return Response::allow();
        }

        return $user->id === $subscription->restaurant->owner_id
            ? Response::allow()
            : Response::deny('You do not own the restaurant associated with this subscription.');
    }

    public function update(User $user, Subscription $subscription): Response
    {
        // Subscriptions are usually handled by an external payment flow
        return $user->hasRole('admin')
            ? Response::allow()
            : Response::deny('Subscriptions cannot be manually updated.');
    }
}
