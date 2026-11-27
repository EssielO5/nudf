<?php

declare(strict_types=1);

namespace App\Http\Resources\Concerns;

/**
 * Présentation commune du restaurant dans une réponse de commande.
 *
 * Les ressources client, restaurant et admin exposent le même sous-objet
 * public. Le centraliser évite qu'une nouvelle ressource en oublie un champ
 * ou en ajoute un qui ne serait pas validé par le contrat partagé.
 */
trait PresentsOrderRestaurant
{
    /**
     * @return array<string, mixed>
     */
    protected function orderRestaurant(): array
    {
        $restaurant = $this->restaurant;

        return [
            'id' => (int) $restaurant->id,
            'name' => $restaurant->name,
            'slug' => $restaurant->slug,
            'phone' => $restaurant->phone,
            'address' => $restaurant->address,
            'city' => $restaurant->city,
            'delivery_fee' => (int) $restaurant->delivery_fee,
        ];
    }
}
