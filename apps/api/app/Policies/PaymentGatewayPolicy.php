<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\User;
use App\Models\PaymentGateway;
use Illuminate\Auth\Access\Response;

class PaymentGatewayPolicy
{
    public function view(User $user, PaymentGateway $gateway): Response
    {
        if ($user->hasRole('admin')) {
            return Response::allow();
        }

        return $user->id === $gateway->restaurant->owner_id
            ? Response::allow()
            : Response::deny('You do not own the restaurant associated with this gateway.');
    }

    public function update(User $user, PaymentGateway $gateway): Response
    {
        if ($user->hasRole('admin')) {
            return Response::allow();
        }

        return $user->id === $gateway->restaurant->owner_id
            ? Response::allow()
            : Response::deny('You do not own the restaurant associated with this gateway.');
    }

    public function delete(User $user, PaymentGateway $gateway): Response
    {
        if ($user->hasRole('admin')) {
            return Response::allow();
        }

        return $user->id === $gateway->restaurant->owner_id
            ? Response::allow()
            : Response::deny('You do not own the restaurant associated with this gateway.');
    }
}
