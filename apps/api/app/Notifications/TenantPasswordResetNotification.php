<?php

declare(strict_types=1);

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Enlace de recuperación para usuarios TENANT.
 *
 * No existe UI de reset en Laravel: Next.js consume /api/auth/reset-password
 * y sirve la página /reset-password en el subdominio del tenant (PASO 11-13).
 */
class TenantPasswordResetNotification extends Notification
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
        // Durante el request, el host es el subdominio del tenant (p.ej. sonrisa.dental-system.test).
        $scheme = app()->environment('production') ? 'https://' : 'http://';
        $domain = request()->getHost();

        return (new MailMessage)
            ->subject('Restablece tu contraseña')
            ->line('Recibimos una solicitud para restablecer la contraseña de tu cuenta.')
            ->action('Restablecer contraseña', $scheme.$domain.'/reset-password?token='.$this->token.'&email='.urlencode($notifiable->email))
            ->line('Este enlace expira en 60 minutos.')
            ->line('Si no solicitaste este cambio, ignora este correo.');
    }
}