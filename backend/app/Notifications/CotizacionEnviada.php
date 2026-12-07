<?php

namespace App\Notifications;

use App\Models\Cotizacion;
use App\Services\Notificador;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class CotizacionEnviada extends Notification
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

        $correo = (new MailMessage)
            ->subject("Tu cotización de confección {$c->codigo}")
            ->greeting('Hola, '.$notifiable->name)
            ->line("Preparamos la cotización para confeccionar **{$c->cantidad} {$c->vestimenta->nombre}**".($c->nombre_grupo ? " para {$c->nombre_grupo}" : '').'.')
            ->line("Precio por prenda: **{$bs($c->precio_unitario)}** · Total: **{$bs($c->monto_total)}**.")
            ->line('Entrega: '.$c->fecha_requerida->format('d/m/Y').'. Esta cotización vale hasta el '.$c->valida_hasta?->format('d/m/Y').'.');
        if ($c->mensaje_taller) {
            $correo->line('Mensaje del taller: '.$c->mensaje_taller);
        }

        return $correo->line('Para empezar, acéptala en tu panel; luego deja el adelanto en el taller.')
            ->action('Ver y responder la cotización', Notificador::url("mis-pedidos/cotizaciones/{$c->id}"));
    }
}
