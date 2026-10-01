<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PaymentGatewayResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'provider' => $this->provider,
            'mode' => $this->mode,
            'is_active' => $this->is_active,
            'restaurant' => new RestaurantResource($this->whenLoaded('restaurant')),
            // SÉCURITÉ : On ne retourne jamais public_key ni secret_key dans la resource.
        ];
    }
}
