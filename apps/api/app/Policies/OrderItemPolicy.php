<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\User;
use App\Models\OrderItem;
use Illuminate\Auth\Access\Response;

class OrderItemPolicy
{
    public function view(User $user, OrderItem $orderItem): Response
    {
        // Access is determined by the parent Order
        $order = $orderItem->order;

        if ($user->hasRole('admin')) {
            return Response::allow();
        }

        if ($user->id === $order->client_id) {
            return Response::allow();
        }

        if ($user->hasRole('restaurant') && $user->id === $order->restaurant->owner_id) {
            return Response::allow();
        }

        return Response::deny('You are not authorized to view this order item.');
    }

    public function update(User $user, OrderItem $orderItem): Response
    {
        return Response::deny('Order items cannot be modified once the order is created.');
    }

    public function delete(User $user, OrderItem $orderItem): Response
    {
        return Response::deny('Order items cannot be deleted.');
    }
}
