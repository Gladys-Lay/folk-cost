<?php

namespace App\Notifications;

use App\Models\Pedido;
use App\Services\Notificador;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class PedidoEstadoActualizado extends Notification
{
    public function __construct(public Pedido $pedido, public ?string $comentario = null) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $p = $this->pedido;
        $estado = Pedido::NOMBRES_ESTADO[$p->estado];

        $correo = (new MailMessage)
            ->subject("Tu pedido {$p->codigo}: {$estado}")
            ->greeting('Hola, '.$notifiable->name)
            ->line("Tu pedido de ".($p->tipo === 'alquiler' ? 'alquiler' : 'confección')." **{$p->codigo}** ({$p->vestimenta->nombre}, {$p->cantidad} prendas) cambió a **{$estado}**.");

        if ($this->comentario) {
            $correo->line('Mensaje del taller: '.$this->comentario);
        }
        if (in_array($p->estado, ['reservado', 'listo'], true)) {
            $correo->line('Recojo: '.$p->fecha_entrega->format('d/m/Y').'. '.($p->saldo > 0
                ? 'Saldo a pagar al recoger: Bs '.number_format($p->saldo, 2, ',', '.').'.'
                : 'Ya está todo pagado.'));
        }
        if ($p->estado === 'entregado') {
            $correo->line($p->tipo === 'alquiler'
                ? 'Recuerda devolver los trajes el '.$p->fecha_devolucion?->format('d/m/Y').'. ¡Que les vaya muy bien en su presentación!'
                : '¡Gracias por confiar en nosotros la confección de sus trajes! Que les vaya muy bien en su presentación.');
        }

        return $correo->action('Ver mi pedido', Notificador::url("mis-pedidos/{$p->id}"));
    }
}
