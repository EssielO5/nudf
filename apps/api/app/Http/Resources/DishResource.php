<?php

namespace App\Http\Resources;

use App\Support\Media\MediaUrl;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class DishResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'description' => $this->description,
            'price' => (int) $this->price,
            'image' => MediaUrl::absolute($this->image),
            'ingredients' => $this->ingredients ?? [],
            'allergens' => $this->allergens ?? [],
            'is_available' => (bool) $this->is_available,
            'is_featured' => (bool) $this->is_featured,
            'preparation_time' => $this->preparation_time,
        ];
    }
}
