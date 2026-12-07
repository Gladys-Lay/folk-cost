<?php

namespace App\Notifications;

use App\Models\Pedido;
use App\Services\Notificador;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Aviso al cliente: el taller no pudo verificar su comprobante y debe subir otro. */
class ComprobanteRechazado extends Notification
{
    public function __construct(public Pedido $pedido) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $p = $this->pedido;

        return (new MailMessage)
            ->subject("No pudimos verificar tu pago — {$p->codigo}")
            ->greeting('Hola, '.$notifiable->name)
            ->line("Revisamos el comprobante que subiste para {$p->codigo} y **no pudimos confirmarlo**.")
            ->line('**Motivo:** '.$p->comprobante_motivo)
            ->line('Tu reserva todavía no está confirmada. Paga con el QR y sube el comprobante correcto, o escríbenos si crees que es un error.')
            ->action('Subir otro comprobante', Notificador::url("mis-pedidos/{$p->id}"));
    }
}
