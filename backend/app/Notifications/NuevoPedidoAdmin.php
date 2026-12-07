<?php

namespace App\Notifications;

use App\Models\Pedido;
use App\Services\Notificador;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class NuevoPedidoAdmin extends Notification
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
            ->subject("Nueva solicitud de alquiler {$p->codigo}")
            ->greeting('Nueva solicitud de alquiler ('.($p->grupo === 'grande' ? 'grupo grande' : 'grupo pequeño').')')
            ->line("Cliente: {$p->cliente->name} ({$p->cliente->email})")
            ->line("{$p->vestimenta->nombre} — {$p->cantidad} prenda(s) — Bs ".number_format($p->monto_total, 2, ',', '.'))
            ->line('Recojo: '.$p->fecha_entrega->format('d/m/Y').($p->evento ? " · Evento: {$p->evento}" : ''))
            ->action('Revisar el pedido', Notificador::url("admin/pedidos/{$p->id}"));
    }
}
