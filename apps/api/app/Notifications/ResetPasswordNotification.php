<?php

declare(strict_types=1);

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Email de réinitialisation du mot de passe (ticket #59, ADR-007a).
 *
 * Le jeton Laravel est à usage unique et expire selon `auth.passwords.users`.
 * Le lien pointe vers la page web, qui transmet le jeton à l'API. La
 * notification est mise en file : l'envoi SMTP ne doit pas révéler par son
 * temps de réponse si l'adresse existe (revue sécurité #59).
 */
final class ResetPasswordNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly string $token) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $url = sprintf(
            '%s/%s/auth/reset-password?%s',
            rtrim((string) config('app.frontend_url'), '/'),
            trim((string) config('app.frontend_locale', 'fr'), '/'),
            http_build_query([
                'token' => $this->token,
                'email' => $notifiable->getEmailForPasswordReset(),
            ]),
        );

        return (new MailMessage)
            ->subject('Réinitialisez votre mot de passe - Nùdutin')
            ->greeting('Bonjour '.$notifiable->name.',')
            ->line('Vous avez demandé la réinitialisation de votre mot de passe Nùdutin.')
            ->action('Choisir un nouveau mot de passe', $url)
            ->line('Ce lien expire dans '.(int) config('auth.passwords.users.expire', 60).' minutes.')
            ->line('Si vous n\'êtes pas à l\'origine de cette demande, ignorez cet e-mail : votre mot de passe reste inchangé.');
    }
}
