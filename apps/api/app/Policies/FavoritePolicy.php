<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\User;
use App\Models\Favorite;
use Illuminate\Auth\Access\Response;

class FavoritePolicy
{
    public function create(User $user): Response
    {
        return $user->hasRole('client')
            ? Response::allow()
            : Response::deny('Only clients can add favorites.');
    }

    public function delete(User $user, Favorite $favorite): Response
    {
        if ($user->hasRole('admin')) {
            return Response::allow();
        }

        return $user->id === $favorite->client_id
            ? Response::allow()
            : Response::deny('You can only remove your own favorites.');
    }
}
