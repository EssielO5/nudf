<?php

declare(strict_types=1);

namespace App\Mail;

use App\Models\Order;
use App\Orders\AcceptanceWindow;
use App\Support\Money;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Nouvelle commande reçue par le restaurant (ticket #73).
 *
 * Le restaurant doit pouvoir accepter sous 10 minutes : le message donne la
 * référence, le client joignable, les lignes et le mode de remise. Toutes les
 * valeurs saisies par le client sont échappées avant le rendu HTML.
 */
final class RestaurantNewOrder extends Mailable
{
    use SerializesModels;

    public function __construct(public readonly Order $order) {}

    /**
     * Échec d'envoi côté worker : aucun nom, téléphone ou adresse au journal.
     */
    public function failed(Throwable $exception): void
    {
        Log::warning('orders.mail_failed', [
            'stage' => 'send',
            'status' => (string) $this->order->status,
            'exception' => $exception::class,
        ]);
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Nouvelle commande '.$this->order->reference,
        );
    }

    public function content(): Content
    {
        $order = $this->order;
        $restaurant = $order->restaurant;
        $minutes = AcceptanceWindow::minutes();
        $items = $order->items
            ->map(static fn ($item): string => sprintf(
                '<li>%d x %s : %s</li>',
                (int) $item->quantity,
                e((string) $item->dish_name),
                e(Money::format((int) $item->total_price)),
            ))
            ->implode('');

        $fulfillment = $order->fulfillment_type === 'pickup'
            ? 'Retrait sur place'
            : 'Livraison restaurant';

        $address = $order->delivery_address === null
            ? ''
            : '<p><strong>Adresse :</strong> '.e((string) $order->delivery_address).'</p>';

        $notes = $order->delivery_notes === null
            ? ''
            : '<p><strong>Note :</strong> '.e((string) $order->delivery_notes).'</p>';

        return new Content(htmlString: sprintf(
            '<p>Bonjour %s,</p>'
            .'<p>Une nouvelle commande attend votre réponse sous %d minutes.</p>'
            .'<p><strong>Référence :</strong> %s</p>'
            .'<p><strong>Client :</strong> %s<br><strong>Téléphone :</strong> %s</p>'
            .'<p><strong>Mode :</strong> %s</p>'
            .'%s%s'
            .'<ul>%s</ul>'
            .'<p><strong>Total :</strong> %s</p>'
            .'<p>Acceptez ou refusez la commande depuis votre espace Nùdutin.</p>',
            e((string) $restaurant->name),
            $minutes,
            e((string) $order->reference),
            e((string) ($order->customer_name ?? 'Client invité')),
            e((string) ($order->delivery_phone ?? 'Téléphone indisponible')),
            e($fulfillment),
            $address,
            $notes,
            $items,
            e(Money::format((int) $order->total, (string) $order->currency)),
        ));
    }
}
