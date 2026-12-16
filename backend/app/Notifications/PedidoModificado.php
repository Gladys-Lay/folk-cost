<?php

namespace App\Notifications;

use App\Models\Pedido;
use App\Services\Notificador;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Aviso al cliente cada vez que el taller MODIFICA algo de su pedido (corrige el estado, la entrega,
 * la garantía o anula un cobro): qué se cambió, cómo estaba ANTES y cómo queda AHORA, con fecha y hora.
 */
class PedidoModificado extends Notification
{
    /** @param  array<int, array{0: string, 1: ?string, 2: ?string}>  $cambios  [qué, antes, ahora] */
    public function __construct(public Pedido $pedido, public string $titulo, public array $cambios, public ?string $motivo = null) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $p = $this->pedido;
        $cuando = now(config('folkcost.zona_horaria'))->format('d/m/Y \a \l\a\s H:i');
        $tabla = "| Dato | Antes | Ahora |\n|:--|:--|:--|\n";
        foreach ($this->cambios as [$que, $antes, $ahora]) {
            $tabla .= '| '.$que.' | '.self::celda($antes).' | **'.self::celda($ahora)."** |\n";
        }

        $correo = (new MailMessage)
            ->subject("Modificamos tu pedido {$p->codigo}: {$this->titulo}")
            ->greeting('Hola, '.$notifiable->name)
            ->line("El taller modificó tu pedido **{$p->codigo}** ({$p->vestimenta?->nombre}, {$p->cantidad} ".($p->cantidad == 1 ? 'prenda' : 'prendas').") el **{$cuando}**.")
            ->line('**'.$this->titulo.'**')
            ->line(new \Illuminate\Support\HtmlString((string) \Illuminate\Support\Str::markdown($tabla, ['html_input' => 'escape'])));
        if ($this->motivo) {
            $correo->line('**Motivo:** '.$this->motivo);
        }

        return $correo->line('Si no estás de acuerdo con este cambio, responde a este correo o escríbenos por WhatsApp.')
            ->action('Ver mi pedido', Notificador::url("mis-pedidos/{$p->id}"));
    }

    private static function celda(?string $v): string
    {
        return str_replace('|', '/', trim((string) $v)) ?: '—';
    }
}
