<?php

declare(strict_types=1);

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Alerte de changement d'identifiant de connexion (ticket #74).
 *
 * La notification part vers l'ancienne adresse e-mail quand elle existe,
 * jamais vers la nouvelle adresse non vérifiée. Elle ne contient ni l'ancienne
 * ni la nouvelle valeur : le nom du champ modifié suffit à alerter le
 * titulaire du compte. L'envoi est mis en file pour ne pas bloquer la mise à
 * jour du profil.
 */
final class AccountIdentifierChangedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * @param  list<string>  $changedFields
     */
    public function __construct(
        public readonly string $name,
        public readonly array $changedFields,
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $labels = array_map(
            static fn (string $field): string => $field === 'email'
                ? 'adresse e-mail'
                : 'numéro de téléphone',
            $this->changedFields,
        );

        $url = sprintf(
            '%s/%s/auth/login',
            rtrim((string) config('app.frontend_url'), '/'),
            trim((string) config('app.frontend_locale', 'fr'), '/'),
        );

        return (new MailMessage)
            ->subject('Identifiant de connexion modifié - Nùdutin')
            ->greeting('Bonjour '.$this->name.',')
            ->line('Un identifiant de connexion de votre compte Nùdutin vient d\'être modifié : '.implode(' et ', $labels).'.')
            ->action('Accéder à mon compte', $url)
            ->line('Si vous êtes à l\'origine de ce changement, aucune action n\'est nécessaire.')
            ->line('Sinon, réinitialisez votre mot de passe et contactez l\'équipe Nùdutin sans attendre.');
    }
}
