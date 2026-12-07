<?php

namespace App\Notifications;

use App\Models\Pedido;
use App\Services\Notificador;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Aviso al taller: un cliente subió el comprobante de su pago por QR y hay que verificarlo. */
class ComprobantePorVerificar extends Notification
{
    public function __construct(public Pedido $pedido) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $p = $this->pedido->loadMissing(['cliente', 'vestimenta']);

        return (new MailMessage)
            ->subject("Comprobante por verificar — {$p->codigo}")
            ->greeting('Nuevo pago por QR')
            ->line("{$p->cliente->name} subió el comprobante del adelanto de **Bs ".number_format($p->adelanto_requerido, 0, ',', '.')."** para {$p->codigo} ({$p->vestimenta?->nombre}).")
            ->line('Revisa en tu banco que el dinero llegó y aprueba o rechaza el comprobante.')
            ->action('Revisar comprobante', Notificador::url("admin/pedidos/{$p->id}"));
    }
}
