<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Auth\Notifications\VerifyEmail;

class VerifyEmailNotification extends Notification
{
    use Queueable;

    public function via($notifiable): array
    {
        return ['mail'];
    }

    public function toMail($notifiable): MailMessage
    {
        $frontendUrl = env('FRONTEND_URL', 'http://localhost:3000');
        $url = "{$frontendUrl}/auth/verify-email?url=" . url('/api/v1/auth/verify-email/' . $notifiable->id . '/' . $this->generateVerificationToken($notifiable));

        return (new MailMessage)
            ->subject('Vérification de votre adresse email')
            ->line('Merci de vous être inscrit sur Nùdutin ! Veuillez vérifier votre adresse email pour activer votre compte.')
            ->action('Vérifier mon email', $url)
            ->line('Si vous n\'êtes pas à l\'origine de cette inscription, vous pouvez ignorer cet email.');
    }

    private function generateVerificationToken($notifiable)
    {
        // This is a simplified token. In production, we'd use a signed URL.
        return hash('sha256', $notifiable->getEmailForVerification() . config('app.key'));
    }
}
