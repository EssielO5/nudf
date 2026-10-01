<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\User;
use App\Models\Message;
use Illuminate\Auth\Access\Response;

class MessagePolicy
{
    public function view(User $user, Message $message): Response
    {
        $conversation = $message->conversation;

        if ($user->hasRole('admin')) {
            return Response::allow();
        }

        if ($user->id === $conversation->client_id || $user->id === $conversation->restaurant->owner_id) {
            return Response::allow();
        }

        return Response::deny('You are not authorized to read this message.');
    }

    public function create(User $user, Message $message): Response
    {
        // The user must be a participant in the conversation
        $conversation = $message->conversation;

        if ($user->id === $conversation->client_id || $user->id === $conversation->restaurant->owner_id) {
            return Response::allow();
        }

        return Response::deny('You are not a participant in this conversation.');
    }

    public function delete(User $user, Message $message): Response
    {
        if ($user->hasRole('admin')) {
            return Response::allow();
        }

        return $user->id === $message->sender_id
            ? Response::allow()
            : Response::deny('You can only delete your own messages.');
    }
}
