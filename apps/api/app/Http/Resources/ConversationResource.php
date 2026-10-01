<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ConversationResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'last_message_at' => $this->last_message_at,
            'client' => new UserResource($this->whenLoaded('client')),
            'restaurant' => new RestaurantResource($this->whenLoaded('restaurant')),
            'messages' => MessageResource::collection($this->whenLoaded('messages')),
        ];
    }
}
