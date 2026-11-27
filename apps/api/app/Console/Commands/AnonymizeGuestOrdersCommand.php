<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Order;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Anonymise les données personnelles des commandes invitées anciennes
 * (ADR-028, revue sécurité #72).
 *
 * La commande reste la pièce comptable : référence, restaurant, lignes,
 * montants et statut sont conservés. Le nom, le téléphone, l'adresse, la note
 * et le motif de refus ou d'annulation sont effacés, y compris dans
 * `order_status_events`. Les commandes liées à un compte client ne sont pas
 * concernées : leur rétention suit la politique du compte.
 */
final class AnonymizeGuestOrdersCommand extends Command
{
    protected $signature = 'orders:anonymize';

    protected $description = 'Anonymise les données personnelles des commandes invitées au-delà de la rétention.';

    public function handle(): int
    {
        $days = max(1, (int) config('orders.guest_pii_retention_days', 365));
        $cutoff = now()->subDays($days);
        $anonymised = 0;

        // `withTrashed` couvre aussi les commandes supprimées logiquement :
        // elles restent en base et leurs PII doivent disparaître au même
        // délai que celles encore actives (revue sécurité #72).
        Order::withTrashed()
            ->whereNull('client_id')
            ->where('created_at', '<', $cutoff)
            ->where(function (Builder $query): void {
                $query->whereNotNull('customer_name')
                    ->orWhereNotNull('delivery_phone')
                    ->orWhereNotNull('delivery_address')
                    ->orWhereNotNull('delivery_notes')
                    ->orWhereNotNull('cancellation_reason');
            })
            ->chunkById(200, function ($orders) use (&$anonymised): void {
                foreach ($orders as $order) {
                    // Le motif de refus ou d'annulation peut contenir une PII
                    // saisie par le client ou le restaurant : il disparaît au
                    // même délai que les quatre champs historiques. L'action,
                    // l'acteur et les statuts restent l'historique utile.
                    DB::table('order_status_events')
                        ->where('order_id', $order->id)
                        ->whereNotNull('reason')
                        ->update(['reason' => null]);

                    // `saveQuietly` évite un faux événement d'audit : cette
                    // opération est une purge système, pas une action métier.
                    $order->forceFill([
                        'customer_name' => null,
                        'delivery_phone' => null,
                        'delivery_address' => null,
                        'delivery_notes' => null,
                        'cancellation_reason' => null,
                    ])->saveQuietly();

                    $anonymised++;
                }
            });

        $this->info(sprintf(
            '%d commande(s) invitée(s) anonymisée(s) au-delà de %d jours.',
            $anonymised,
            $days,
        ));

        Log::info('orders.anonymize', [
            'days' => $days,
            'count' => $anonymised,
        ]);

        return self::SUCCESS;
    }
}
