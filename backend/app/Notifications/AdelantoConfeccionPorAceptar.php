<?php

namespace App\Notifications;

use App\Models\Cotizacion;
use App\Services\Notificador;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Aviso al taller: un cliente pagó el adelanto de confección y espera que el administrador lo acepte. */
class AdelantoConfeccionPorAceptar extends Notification
{
    public function __construct(public Cotizacion $cotizacion) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $c = $this->cotizacion->loadMissing(['cliente', 'vestimenta']);

        return (new MailMessage)
            ->subject("Adelanto de confección por aceptar — {$c->codigo}")
            ->greeting('Nuevo adelanto de confección')
            ->line("{$c->cliente->name} pagó el adelanto de **Bs ".number_format($c->adelanto_requerido, 0, ',', '.')."** para {$c->codigo} ({$c->vestimenta?->nombre}, {$c->cantidad} trajes).")
            ->line('Revisa que el dinero llegó y acéptalo: recién entonces el pedido pasa a Pedidos para confeccionarse.')
            ->action('Revisar adelanto', Notificador::url("admin/cotizaciones/{$c->id}"));
    }
}
