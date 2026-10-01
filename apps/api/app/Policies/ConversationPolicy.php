<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\User;
use App\Models\Conversation;
use Illuminate\Auth\Access\Response;

class ConversationPolicy
{
    public function view(User $user, Conversation $conversation): Response
    {
        if ($user->hasRole('admin')) {
            return Response::allow();
        }

        if ($user->id === $conversation->client_id || $user->id === $conversation->restaurant->owner_id) {
            return Response::allow();
        }

        return Response::deny('You are not a participant in this conversation.');
    }

    public function create(User $user): Response
    {
        // Only clients typically initiate conversations
        return $user->hasRole('client')
            ? Response::allow()
            : Response::deny('Only clients can start a conversation.');
    }

    public function delete(User $user, Conversation $conversation): Response
    {
        if ($user->hasRole('admin')) {
            return Response::allow();
        }

        // Policy: participants can request deletion, but let's restrict it
        return Response::deny('Conversations cannot be deleted by users.');
    }
}
