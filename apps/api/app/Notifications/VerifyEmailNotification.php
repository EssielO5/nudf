<?php

declare(strict_types=1);

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\URL;

/**
 * Email de vérification d'adresse (ticket #59, ADR-007a).
 *
 * Le lien est une URL signée temporaire de l'API : il prouve l'adresse sans
 * exiger une session ouverte sur l'appareil qui lit la boîte. L'API vérifie
 * puis redirige le navigateur vers la page web. La notification est mise en
 * file pour ne pas bloquer l'inscription sur SMTP.
 */
final class VerifyEmailNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $url = URL::temporarySignedRoute(
            'api.v1.auth.email.verify',
            now()->addMinutes((int) config('auth.verification.expire', 60)),
            [
                'id' => $notifiable->getKey(),
                'hash' => sha1($notifiable->getEmailForVerification()),
            ],
        );

        return (new MailMessage)
            ->subject('Vérifiez votre adresse e-mail - Nùdutin')
            ->greeting('Bonjour '.$notifiable->name.',')
            ->line('Merci d\'avoir créé votre compte restaurateur Nùdutin.')
            ->line('Confirmez votre adresse e-mail pour débloquer votre espace restaurateur.')
            ->action('Vérifier mon adresse e-mail', $url)
            ->line('Ce lien expire dans '.(int) config('auth.verification.expire', 60).' minutes.')
            ->line('Si vous n\'êtes pas à l\'origine de cette inscription, ignorez cet e-mail.');
    }
}
