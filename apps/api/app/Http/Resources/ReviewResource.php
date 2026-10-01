<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ReviewResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'rating' => $this->rating,
            'comment' => $this->comment,
            'response_from_restaurant' => $this->response_from_restaurant,
            'is_verified' => $this->is_verified,
            'client' => new UserResource($this->whenLoaded('client')),
            'restaurant' => new RestaurantResource($this->whenLoaded('restaurant')),
            'order' => new OrderResource($this->whenLoaded('order')),
        ];
    }
}
