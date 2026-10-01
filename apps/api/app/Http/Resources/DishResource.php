<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class DishResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'description' => $this->description,
            'price' => $this->price,
            'image' => $this->image,
            'ingredients' => $this->ingredients,
            'allergens' => $this->allergens,
            'is_available' => $this->is_available,
            'is_featured' => $this->is_featured,
            'preparation_time' => $this->preparation_time,
            'category' => new CategoryResource($this->whenLoaded('category')),
            'restaurant' => new RestaurantResource($this->whenLoaded('restaurant')),
        ];
    }
}
