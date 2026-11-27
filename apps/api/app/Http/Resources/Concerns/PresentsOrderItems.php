<?php

declare(strict_types=1);

namespace App\Http\Resources\Concerns;

/**
 * Projection commune des lignes de commande.
 *
 * Le client, le restaurant et l'admin lisent le même instantané de plat. Une
 * seule projection évite qu'un écran expose un prix ou un nom différent des
 * autres pour la même commande.
 */
trait PresentsOrderItems
{
    /**
     * @return list<array<string, mixed>>
     */
    protected function orderItems(): array
    {
        return $this->items->map(static fn ($item): array => [
            'dish_id' => (int) $item->dish_id,
            'dish_name' => $item->dish_name,
            'quantity' => (int) $item->quantity,
            'unit_price' => (int) $item->unit_price,
            'total_price' => (int) $item->total_price,
        ])->values()->all();
    }
}
