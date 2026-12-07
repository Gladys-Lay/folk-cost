<?php

namespace App\Notifications;

use App\Services\Notificador;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class BienvenidaUsuario extends Notification
{
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Bienvenido/a a '.config('app.name'))
            ->greeting('¡Hola, '.$notifiable->name.'!')
            ->line('Tu cuenta fue creada. Ya puedes ingresar con tu correo electrónico.')
            ->line('Revisa el catálogo, alquila los trajes disponibles con un adelanto o pide la confección de trajes para tu grupo.')
            ->action('Ver el catálogo', Notificador::url('catalogo'))
            ->line('Si no creaste esta cuenta, ignora este mensaje.');
    }
}
