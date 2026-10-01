<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\User;
use App\Models\Review;
use Illuminate\Auth\Access\Response;

class ReviewPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Review $review): bool
    {
        return true;
    }

    public function create(User $user): Response
    {
        // Only clients can leave reviews
        return $user->hasRole('client')
            ? Response::allow()
            : Response::deny('Only clients can leave reviews.');
    }

    public function update(User $user, Review $review): Response
    {
        if ($user->hasRole('admin')) {
            return Response::allow();
        }

        return $user->id === $review->client_id
            ? Response::allow()
            : Response::deny('You can only edit your own reviews.');
    }

    public function delete(User $user, Review $review): Response
    {
        if ($user->hasRole('admin')) {
            return Response::allow();
        }

        return $user->id === $review->client_id
            ? Response::allow()
            : Response::deny('You can only delete your own reviews.');
    }
}
