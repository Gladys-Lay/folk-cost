<?php

namespace App\Notifications;

use App\Models\Cotizacion;
use App\Services\Notificador;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class CotizacionRespondida extends Notification
{
    public function __construct(public Cotizacion $cotizacion) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $c = $this->cotizacion;
        $bs = fn ($n) => 'Bs '.number_format($n, 2, ',', '.');

        $acepto = $c->estado === 'aceptada';

        return (new MailMessage)
            ->subject("Cotización {$c->codigo} ".($acepto ? 'aceptada' : 'rechazada'))
            ->greeting($acepto ? '¡Cotización aceptada!' : 'Cotización rechazada')
            ->line("{$c->cliente->name} ".($acepto ? 'aceptó' : 'rechazó')." la cotización de {$c->cantidad} {$c->vestimenta->nombre} por {$bs($c->monto_total)}.")
            ->line($acepto ? 'Se creó el pedido de confección. Registra el adelanto para confirmarlo.' : 'Puedes contactar al cliente para ajustar la propuesta.')
            ->action($acepto ? 'Ver el pedido' : 'Ver la cotización', Notificador::url($acepto && $c->pedido ? "admin/pedidos/{$c->pedido->id}" : "admin/cotizaciones/{$c->id}"));
    }
}
