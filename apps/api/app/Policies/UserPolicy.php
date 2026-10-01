<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\User;
use Illuminate\Auth\Access\Response;

class UserPolicy
{
    public function view(User $user, User $model): Response
    {
        if ($user->hasRole('admin')) {
            return Response::allow();
        }

        return $user->id === $model->id
            ? Response::allow()
            : Response::deny('You can only view your own profile.');
    }

    public function update(User $user, User $model): Response
    {
        if ($user->hasRole('admin')) {
            return Response::allow();
        }

        return $user->id === $model->id
            ? Response::allow()
            : Response::deny('You can only update your own profile.');
    }

    public function delete(User $user, User $model): Response
    {
        return $user->hasRole('admin')
            ? Response::allow()
            : Response::deny('Only admins can delete users.');
    }
}
