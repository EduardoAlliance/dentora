<?php

declare(strict_types=1);

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Enlace de recuperación para el panel de Super Admin (dominio central, Inertia).
 */
class SuperAdminPasswordResetNotification extends Notification
{
    public function __construct(
        private readonly string $token,
    ) {
    }

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $scheme = app()->environment('production') ? 'https://' : 'http://';
        $domain = request()->getHost();

        return (new MailMessage)
            ->subject('Restablece tu contraseña · Super Admin')
            ->greeting('Hola, '.$notifiable->name.' 👋')
            ->line('Recibimos una solicitud para restablecer la contraseña de tu cuenta de administrador del sistema.')
            ->action('Restablecer contraseña', $scheme.$domain.'/reset-password/'.$this->token.'?email='.urlencode($notifiable->email))
            ->line('Este enlace expira en 60 minutos.')
            ->line('Si no solicitaste este cambio, ignora este correo.');
    }
}