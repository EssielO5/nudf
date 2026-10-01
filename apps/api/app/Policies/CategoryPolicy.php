<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\User;
use App\Models\Category;
use Illuminate\Auth\Access\Response;

class CategoryPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Category $category): bool
    {
        return true;
    }

    public function create(User $user): Response
    {
        // Categories must be created for a restaurant owned by the user
        return $user->hasRole('restaurant') || $user->hasRole('admin')
            ? Response::allow()
            : Response::deny('Only restaurant owners or admins can create categories.');
    }

    public function update(User $user, Category $category): Response
    {
        if ($user->hasRole('admin')) {
            return Response::allow();
        }

        return $user->id === $category->restaurant->owner_id
            ? Response::allow()
            : Response::deny('You do not own the restaurant this category belongs to.');
    }

    public function delete(User $user, Category $category): Response
    {
        if ($user->hasRole('admin')) {
            return Response::allow();
        }

        return $user->id === $category->restaurant->owner_id
            ? Response::allow()
            : Response::deny('You do not own the restaurant this category belongs to.');
    }
}
