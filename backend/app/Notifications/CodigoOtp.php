<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Alerta con código OTP de 6 dígitos para una acción sensible. */
class CodigoOtp extends Notification
{
    public function __construct(public string $codigo, public string $accion, public string $detalle = '', public int $minutos = 10) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $hora = now()->timezone(config('folkcost.zona_horaria'))->format('d/m/Y H:i');
        $m = (new MailMessage)
            ->subject("Código {$this->codigo} para {$this->accion} · ".config('app.name'))
            ->greeting('Alerta de seguridad')
            ->line("Hola, {$notifiable->name}. El {$hora} se pidió **{$this->accion}** en tu cuenta.");
        if ($this->detalle !== '') {
            $m->line($this->detalle);
        }

        return $m->line('Tu código de un solo uso es:')
            ->line('# '.implode(' ', str_split($this->codigo)))
            ->line("Vence en {$this->minutos} minutos. No lo compartas con nadie: el taller nunca te lo pedirá por teléfono ni por WhatsApp.")
            ->line('Si no fuiste tú, ignora este correo y cambia tu contraseña.');
    }
}
