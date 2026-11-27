<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Order;
use App\Orders\OrderLifecycle;
use App\Orders\OrderRejected;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * Annule les commandes restées sans réponse du restaurant (ticket #73).
 *
 * Le délai vient de `orders.acceptance_timeout_minutes` (10 minutes par
 * défaut, décision produit). La commande verrouille chaque ligne et revérifie
 * le statut : une acceptation concurrente gagne sans double transition.
 */
final class ExpirePendingOrdersCommand extends Command
{
    protected $signature = 'orders:expire';

    protected $description = 'Annule les commandes en attente au-delà du délai d\'acceptation.';

    public function handle(OrderLifecycle $lifecycle): int
    {
        $minutes = max(1, (int) config('orders.acceptance_timeout_minutes', 10));
        $cutoff = now()->subMinutes($minutes);
        $expired = 0;

        Order::query()
            ->where('status', 'pending')
            ->where('created_at', '<=', $cutoff)
            ->orderBy('id')
            ->chunkById(100, function ($orders) use ($lifecycle, &$expired): void {
                foreach ($orders as $order) {
                    try {
                        $lifecycle->expire($order);
                        $expired++;
                    } catch (OrderRejected) {
                        // Acceptée ou annulée entre la lecture et le verrou :
                        // la transition concurrente fait foi.
                    }
                }
            });

        $this->info(sprintf('%d commande(s) expirée(s).', $expired));

        Log::info('orders.expire', [
            'minutes' => $minutes,
            'count' => $expired,
        ]);

        return self::SUCCESS;
    }
}
