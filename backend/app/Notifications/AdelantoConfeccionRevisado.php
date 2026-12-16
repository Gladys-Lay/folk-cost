<?php

namespace App\Notifications;

use App\Models\Cotizacion;
use App\Services\Notificador;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Aviso al cliente: el taller aceptó (o no pudo verificar) el adelanto de su confección. */
class AdelantoConfeccionRevisado extends Notification
{
    public function __construct(public Cotizacion $cotizacion, public bool $aceptado) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $c = $this->cotizacion;
        $correo = (new MailMessage)->greeting('Hola, '.$notifiable->name);

        if ($this->aceptado) {
            return $correo->subject("Adelanto aceptado — {$c->codigo}")
                ->line("El taller aceptó tu adelanto de **Bs ".number_format((float) $c->adelanto_monto, 0, ',', '.')."**. Tu pedido de confección ya está confirmado.")
                ->line('Ya puedes ver e imprimir el recibo del adelanto.')
                ->action('Ver mi cotización', Notificador::url("mis-pedidos/cotizaciones/{$c->id}"));
        }

        return $correo->subject("No pudimos verificar tu adelanto — {$c->codigo}")
            ->line("Revisamos el pago del adelanto de {$c->codigo} y **no pudimos confirmarlo**.")
            ->line('**Motivo:** '.$c->adelanto_motivo_rechazo)
            ->line('Paga con el QR y sube el comprobante correcto, o escríbenos si crees que es un error.')
            ->action('Subir otro comprobante', Notificador::url("mis-pedidos/cotizaciones/{$c->id}"));
    }
}
