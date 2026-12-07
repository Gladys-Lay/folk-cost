<?php

namespace App\Notifications;

use App\Models\CodigoVerificacion;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class CodigoRecuperacion extends Notification
{
    public function __construct(public string $codigo) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Tu código de verificación de '.config('app.name'))
            ->greeting('¡Hola, '.$notifiable->name.'!')
            ->line('Bienvenido/a de nuevo a '.config('app.name').'. Recibimos una solicitud para cambiar la contraseña de tu cuenta.')
            ->line('Para confirmar que eres tú, escribe este código de verificación en la página:')
            ->line('# '.implode(' ', str_split($this->codigo)))
            ->line('El código vence en '.CodigoVerificacion::MINUTOS_VIGENCIA.' minutos y solo se puede usar una vez.')
            ->line('Si no pediste cambiar tu contraseña, ignora este correo: nadie podrá cambiarla sin este código.');
    }
}
