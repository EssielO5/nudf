<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\User;
use App\Models\Restaurant;
use Illuminate\Auth\Access\Response;

class RestaurantPolicy
{
    /**
     * Determine whether the user can view the restaurant.
     * Publicly accessible.
     */
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Restaurant $restaurant): bool
    {
        return true;
    }

    /**
     * Only the owner of the restaurant or an admin can update it.
     */
    public function update(User $user, Restaurant $restaurant): Response
    {
        if ($user->hasRole('admin')) {
            return Response::allow();
        }

        return $user->id === $restaurant->owner_id
            ? Response::allow()
            : Response::deny('You are not the owner of this restaurant.');
    }

    /**
     * Only the owner or an admin can delete it.
     */
    public function delete(User $user, Restaurant $restaurant): Response
    {
        if ($user->hasRole('admin')) {
            return Response::allow();
        }

        return $user->id === $restaurant->owner_id
            ? Response::allow()
            : Response::deny('You are not the owner of this restaurant.');
    }
}
