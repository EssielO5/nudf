<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class RestaurantResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'slug' => $this->slug,
            'description' => $this->description,
            'phone' => $this->phone,
            'email' => $this->email,
            'address' => $this->address,
            'city' => $this->city,
            'country' => $this->country,
            'cuisine_type' => $this->cuisine_type,
            'price_range' => $this->price_range,
            'cover_image' => $this->cover_image,
            'logo' => $this->logo,
            'opening_hours' => $this->opening_hours,
            'is_verified' => $this->is_verified,
            'is_active' => $this->is_active,
            'subscription_plan' => $this->subscription_plan,
            'rating_average' => $this->rating_average,
            'rating_count' => $this->rating_count,
            'location' => $this->location,
            'owner' => $this->whenLoaded('owner', fn() => new UserResource($this->owner)),
            'categories' => $this->whenLoaded('categories', fn() => CategoryResource::collection($this->categories)),
        ];
    }
}
