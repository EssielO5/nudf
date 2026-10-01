<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\User;
use App\Models\Order;
use Illuminate\Auth\Access\Response;

class OrderPolicy
{
    /**
     * A client can see their own orders.
     * A restaurant can see orders for its own restaurant.
     * An admin can see all orders.
     */
    public function view(User $user, Order $order): Response
    {
        if ($user->hasRole('admin')) {
            return Response::allow();
        }

        if ($user->id === $order->client_id) {
            return Response::allow();
        }

        if ($user->hasRole('restaurant') && $user->id === $order->restaurant->owner_id) {
            return Response::allow();
        }

        return Response::deny('You are not authorized to view this order.');
    }

    public function update(User $user, Order $order): Response
    {
        // Clients cannot update orders once they are confirmed/paid (T-026 rule)
        // Restaurants can update status (handled by specific logic, but Policy allows it)
        if ($user->hasRole('admin')) {
            return Response::allow();
        }

        if ($user->hasRole('restaurant') && $user->id === $order->restaurant->owner_id) {
            return Response::allow();
        }

        return Response::deny('You are not authorized to update this order.');
    }

    public function delete(User $user, Order $order): Response
    {
        // Orders are historical data. Even admins should be cautious.
        // By default, we deny deletion of confirmed orders.
        if ($user->hasRole('admin')) {
            return Response::allow();
        }

        return Response::deny('Orders cannot be deleted to preserve history.');
    }
}
