<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\User;
use App\Models\Dish;
use Illuminate\Auth\Access\Response;

class DishPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Dish $dish): bool
    {
        return true;
    }

    public function create(User $user): Response
    {
        return $user->hasRole('restaurant') || $user->hasRole('admin')
            ? Response::allow()
            : Response::deny('Only restaurant owners or admins can create dishes.');
    }

    public function update(User $user, Dish $dish): Response
    {
        if ($user->hasRole('admin')) {
            return Response::allow();
        }

        return $user->id === $dish->restaurant->owner_id
            ? Response::allow()
            : Response::deny('You do not own the restaurant this dish belongs to.');
    }

    public function delete(User $user, Dish $dish): Response
    {
        if ($user->hasRole('admin')) {
            return Response::allow();
        }

        return $user->id === $dish->restaurant->owner_id
            ? Response::allow()
            : Response::deny('You do not own the restaurant this dish belongs to.');
    }
}
