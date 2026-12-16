<?php

namespace App\Notifications;

use App\Models\Pedido;
use App\Services\Notificador;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class PedidoEstadoActualizado extends Notification
{
    public function __construct(public Pedido $pedido, public ?string $comentario = null, public ?string $anterior = null) {}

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
            ->line("Tu pedido de ".($p->tipo === 'alquiler' ? 'alquiler' : 'confección')." **{$p->codigo}** ({$p->vestimenta->nombre}, {$p->cantidad} ".($p->cantidad == 1 ? 'prenda' : 'prendas').") cambió a **{$estado}**.");
        $cuando = now(config('folkcost.zona_horaria'))->format('d/m/Y \a \l\a\s H:i');
        $correo->line($this->anterior && $this->anterior !== $p->estado
            ? 'Cambio registrado el **'.$cuando.'** · Antes: '.(Pedido::NOMBRES_ESTADO[$this->anterior] ?? $this->anterior).' → Ahora: **'.$estado.'**'
            : 'Registrado el **'.$cuando.'**.');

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

        // Constancia de la garantía (reemplaza al "sobre"): se envía al entregar y al devolver
        if ($p->tipo === 'alquiler' && ($g = $p->garantia) && in_array($p->estado, ['entregado', 'devuelto'], true)) {
            $correo->line($g->devuelta_en ? '**Garantía devuelta**' : '**Constancia de tu garantía**')
                ->line('Documento: '.$g->documento.' (no guardamos su número ni sus datos).')
                ->line('Efectivo: Bs '.number_format($g->monto_efectivo, 2, ',', '.'))
                ->line('Objetos: '.($g->objetos_dejados ?: 'ninguno'));
            $correo->line($g->devuelta_en
                ? 'Te devolvimos tu garantía el '.$g->devuelta_en->timezone(config('folkcost.zona_horaria'))->format('d/m/Y H:i').'. ¡Gracias por cuidar los trajes!'
                : 'Te la devolvemos cuando entregues los trajes. Guarda este correo como constancia.');
        }

        return $correo->action('Ver mi pedido', Notificador::url("mis-pedidos/{$p->id}"));
    }
}
