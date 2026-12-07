<?php

namespace App\Notifications;

use App\Models\Pedido;
use App\Services\Notificador;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class PedidoRegistrado extends Notification
{
    public function __construct(public Pedido $pedido) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $p = $this->pedido;

        $tallas = collect($p->tallas)->map(fn ($n, $t) => "$t: $n")->implode(', ');
        $minimo = number_format($p->adelanto_requerido, 0, ',', '.');
        $pct = round(config('folkcost.porcentaje_reserva') * 100);

        return (new MailMessage)
            ->subject("Recibimos tu solicitud de alquiler {$p->codigo}")
            ->greeting('Hola, '.$notifiable->name)
            ->line("Registramos tu solicitud de alquiler con el código **{$p->codigo}**".($p->evento ? " para **{$p->evento}**" : '').'.')
            ->line("{$p->vestimenta->nombre} — {$p->cantidad} prenda(s) ({$tallas}) — ".\App\Models\Prenda::nombreSalida($p->salida).'.')
            ->line('Total: Bs '.number_format($p->monto_total, 0, ',', '.').($p->descuento > 0 ? ' (con oferta: ahorras Bs '.number_format($p->descuento, 0, ',', '.').')' : '').'. Recojo: '.$p->fecha_entrega->format('d/m/Y').' · Devolución: '.$p->fecha_devolucion->format('d/m/Y').'.')
            ->line("**Para reservar paga el {$pct} % de adelanto: Bs {$minimo}.** Confirma la reserva en tu panel con el código que te enviaremos y paga con el QR. Mientras no haya adelanto, las prendas no quedan apartadas.")
            ->action('Ver mi alquiler', Notificador::url("mis-pedidos/{$p->id}"));
    }
}
