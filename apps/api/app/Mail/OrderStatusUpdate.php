<?php

declare(strict_types=1);

namespace App\Mail;

use App\Models\Order;
use App\Support\Money;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Changement de statut d'une commande (ticket #73).
 *
 * Le client reçoit l'étape courante et, en cas de refus ou d'annulation, le
 * motif. Le restaurant reçoit les annulations qui le concernent. Aucune autre
 * donnée personnelle n'est recopiée dans le message.
 */
final class OrderStatusUpdate extends Mailable
{
    use SerializesModels;

    public function __construct(
        public readonly Order $order,
        public readonly string $status,
        public readonly bool $forRestaurant = false,
    ) {}

    /**
     * Échec d'envoi côté worker : aucun nom, téléphone ou adresse au journal.
     */
    public function failed(Throwable $exception): void
    {
        Log::warning('orders.mail_failed', [
            'stage' => 'send',
            'status' => $this->status,
            'exception' => $exception::class,
        ]);
    }

    public function envelope(): Envelope
    {
        $subject = match ($this->status) {
            'pending' => 'Commande enregistrée '.$this->order->reference,
            'confirmed' => 'Votre commande est acceptée '.$this->order->reference,
            'preparing' => 'Votre commande est en préparation '.$this->order->reference,
            'ready' => 'Votre commande est prête '.$this->order->reference,
            'delivered' => 'Votre commande est terminée '.$this->order->reference,
            'cancelled' => ($this->forRestaurant ? 'Commande annulée ' : 'Votre commande est annulée ').$this->order->reference,
            default => 'Suivi de votre commande '.$this->order->reference,
        };

        return new Envelope(subject: $subject);
    }

    public function content(): Content
    {
        $order = $this->order;
        $status = $this->statusLabel();
        $reason = $order->cancellation_reason === null
            ? ''
            : '<p><strong>Motif :</strong> '.e((string) $order->cancellation_reason).'</p>';

        $intro = $this->forRestaurant
            ? 'La commande suivante a changé d\'état.'
            : 'Le statut de votre commande a changé.';

        return new Content(htmlString: sprintf(
            '<p>Bonjour,</p>'
            .'<p>%s</p>'
            .'<p><strong>Référence :</strong> %s<br>'
            .'<strong>Restaurant :</strong> %s<br>'
            .'<strong>Statut :</strong> %s</p>'
            .'%s'
            .'<p><strong>Total :</strong> %s</p>',
            e($intro),
            e((string) $order->reference),
            e((string) $order->restaurant->name),
            e($status),
            $reason,
            e(Money::format((int) $order->total, (string) $order->currency)),
        ));
    }

    private function statusLabel(): string
    {
        return match ($this->status) {
            'pending' => 'En attente du restaurant',
            'confirmed' => 'Acceptée',
            'preparing' => 'En préparation',
            'ready' => 'Prête',
            'delivered' => 'Terminée',
            'cancelled' => 'Annulée',
            default => 'Mise à jour',
        };
    }
}
