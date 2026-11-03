<?php

namespace App\Mail;

use App\Models\Restaurant;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class MenuStaleReminder extends Mailable
{
    public function __construct(
        public readonly Restaurant $restaurant,
        public readonly ReminderType $reminderType,
        public readonly string $magicLinkUrl,
    ) {}

    public function envelope(): Envelope
    {
        $subject = $this->reminderType === ReminderType::Relance
            ? "Relance : votre menu {$this->restaurant->name} n'est plus à jour"
            : "Rappel : pensez à vérifier votre menu {$this->restaurant->name}";

        return new Envelope(subject: $subject);
    }

    public function content(): Content
    {
        // Diff calendaire (Carbon 3 renvoie un diff signé en float : sans abs(),
        // un menu de 15 j affichait « -14 jours » ; sans startOfDay, « 14 »).
        $verifiedAt = $this->restaurant->menu_updated_at;
        $days = $verifiedAt === null
            ? 0
            : (int) abs(now()->startOfDay()->diffInDays((clone $verifiedAt)->startOfDay()));

        return new Content(htmlString: sprintf(
            '<p>Bonjour,</p><p>Votre menu <strong>%s</strong> n\'a pas été vérifié depuis %d jours. '
            .'Un menu à jour attire plus de clients : prenez 2 minutes pour le vérifier.</p>'
            .'<p><a href="%s">Ouvrir mon espace restaurateur</a></p>',
            e($this->restaurant->name),
            $days,
            e($this->magicLinkUrl)
        ));
    }
}
