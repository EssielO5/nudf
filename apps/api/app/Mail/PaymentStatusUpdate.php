<?php

declare(strict_types=1);

namespace App\Mail;

use App\Models\Order;
use App\Payments\PaymentStatus;
use App\Support\Money;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Notification client d'un statut de paiement en ligne (ticket #83, ADR-032).
 *
 * Un succès, un refus, une annulation, une expiration ou un remboursement
 * changent ce que le client doit faire. Le message ne contient que la
 * référence publique de la commande, la référence marchande et le montant :
 * aucune donnée carte, aucun téléphone, aucun nom de client.
 */
final class PaymentStatusUpdate extends Mailable
{
    use SerializesModels;

    public function __construct(
        public readonly Order $order,
        public readonly string $status,
        public readonly string $paymentReference,
        public readonly int $amount,
        public readonly string $currency,
        public readonly bool $refundRequired = false,
    ) {}

    /**
     * Échec d'envoi côté worker : aucune coordonnée au journal.
     */
    public function failed(Throwable $exception): void
    {
        Log::warning('orders.mail_failed', [
            'stage' => 'send',
            'status' => 'payment_'.$this->status,
            'exception' => $exception::class,
        ]);
    }

    public function envelope(): Envelope
    {
        $reference = (string) $this->order->reference;

        $subject = match ($this->status) {
            PaymentStatus::Approved->value => $this->refundRequired
                ? 'Paiement reçu, remboursement à traiter '.$reference
                : 'Paiement confirmé '.$reference,
            PaymentStatus::Declined->value => 'Paiement refusé '.$reference,
            PaymentStatus::Cancelled->value => 'Paiement annulé '.$reference,
            PaymentStatus::Expired->value => 'Paiement expiré '.$reference,
            PaymentStatus::Refunded->value => 'Paiement remboursé '.$reference,
            default => 'Paiement en attente '.$reference,
        };

        return new Envelope(subject: $subject);
    }

    public function content(): Content
    {
        $order = $this->order;
        $amount = Money::format($this->amount, $this->currency);

        $body = match ($this->status) {
            PaymentStatus::Approved->value => $this->refundRequired
                ? 'Votre paiement a été reçu après l\'annulation de la commande. Un remboursement est requis et sera traité par l\'équipe Nùdutin.'
                : 'Votre paiement est confirmé. Le restaurant va traiter votre commande.',
            PaymentStatus::Declined->value => 'Votre paiement n\'a pas abouti. Vous pouvez réessayer depuis le suivi de votre commande.',
            PaymentStatus::Cancelled->value => 'Votre paiement a été annulé. Vous pouvez réessayer depuis le suivi de votre commande.',
            PaymentStatus::Expired->value => 'Le délai de paiement de cette tentative est dépassé. Consultez le suivi de votre commande pour connaître son statut.',
            PaymentStatus::Refunded->value => 'Votre paiement a été remboursé.',
            default => 'Le statut de votre paiement a changé.',
        };

        return new Content(htmlString: sprintf(
            '<p>Bonjour,</p>'
            .'<p>%s</p>'
            .'<p><strong>Commande :</strong> %s<br>'
            .'<strong>Paiement :</strong> %s<br>'
            .'<strong>Montant :</strong> %s<br>'
            .'<strong>Restaurant :</strong> %s</p>'
            .'<p>Conservez la référence de votre commande pour la retrouver.</p>',
            e($body),
            e((string) $order->reference),
            e($this->paymentReference),
            e($amount),
            e((string) $order->restaurant?->name),
        ));
    }
}
