<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class OrderResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'reference' => $this->reference,
            'status' => $this->status,
            'subtotal' => $this->subtotal,
            'delivery_fee' => $this->delivery_fee,
            'total' => $this->total,
            'currency' => $this->currency,
            'payment_method' => $this->payment_method,
            'payment_status' => $this->payment_status,
            'delivery_address' => $this->delivery_address,
            'delivery_phone' => $this->delivery_phone,
            'delivery_notes' => $this->delivery_notes,
            'confirmed_at' => $this->confirmed_at,
            'prepared_at' => $this->prepared_at,
            'delivered_at' => $this->delivered_at,
            'cancelled_at' => $this->cancelled_at,
            'client' => new UserResource($this->whenLoaded('client')),
            'restaurant' => new RestaurantResource($this->whenLoaded('restaurant')),
            'items' => OrderItemResource::collection($this->whenLoaded('items')),
            'review' => new ReviewResource($this->whenLoaded('review')),
        ];
    }
}
