<?php

namespace App\Notifications;

use App\Models\Cotizacion;
use App\Services\Notificador;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class CotizacionSolicitada extends Notification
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

        return (new MailMessage)
            ->subject("Nueva solicitud de confección {$c->codigo}")
            ->greeting('Nueva solicitud de confección ('.($c->grupo === 'grande' ? 'grupo grande' : 'grupo pequeño').')')
            ->line("Cliente: {$c->cliente->name} ({$c->cliente->email})".($c->nombre_grupo ? " · {$c->nombre_grupo}" : ''))
            ->line("{$c->vestimenta->nombre} — {$c->cantidad} prenda(s) — calculado: {$bs($c->precio_calculado)} por prenda")
            ->line('Fecha requerida: '.$c->fecha_requerida->format('d/m/Y').($c->evento ? " · Evento: {$c->evento}" : ''))
            ->action('Revisar y enviar la cotización', Notificador::url("admin/cotizaciones/{$c->id}"));
    }
}
