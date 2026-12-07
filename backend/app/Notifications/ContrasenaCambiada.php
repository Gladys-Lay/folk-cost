<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class ContrasenaCambiada extends Notification
{
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Tu contraseña fue cambiada')
            ->greeting('Hola, '.$notifiable->name)
            ->line('La contraseña de tu cuenta se cambió el '.now()->format('d/m/Y \a \l\a\s H:i').'.')
            ->line('Si no fuiste tú, usa "¿Olvidaste tu contraseña?" en la página de ingreso para recuperar tu cuenta.');
    }
}
