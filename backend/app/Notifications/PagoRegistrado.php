<?php

namespace App\Notifications;

use App\Models\Pago;
use App\Models\Pedido;
use App\Services\Notificador;
use App\Services\Recibos;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class PagoRegistrado extends Notification
{
    public function __construct(public Pedido $pedido, public Pago $pago) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $p = $this->pedido->refresh();
        $r = Recibos::recibo($p);
        $metodo = ['qr' => 'pago QR', 'efectivo' => 'efectivo', 'transferencia' => 'transferencia'][$this->pago->metodo] ?? $this->pago->metodo;
        $bs = fn ($n) => 'Bs '.number_format((float) $n, 0, ',', '.');

        $correo = (new MailMessage)
            ->subject("Tu recibo de pago — {$p->codigo}")
            ->greeting('¡Gracias, '.$notifiable->name.'!')
            ->line("Registramos tu pago de **{$bs($this->pago->monto)}** ({$metodo}) para **{$p->codigo}** · {$p->vestimenta?->nombre}.")
            ->line("**Total:** {$bs($p->monto_total)} · **Pagado:** {$bs($p->total_pagado)} · **Saldo:** {$bs($p->saldo)}");
        if ($p->cita_en) {
            $correo->line('**Tu cita en la tienda:** '.$p->cita_en->copy()->timezone(config('folkcost.zona_horaria'))->format('d/m/Y \a \l\a\s H:i').'.');
        }
        if ($r['requisitos_recojo']) {
            $correo->line('**Al recoger deja como garantía:** '.implode(' y ', array_map('mb_strtolower', $r['requisitos_recojo'])).'.');
        }

        return $correo
            ->line('Adjuntamos tu **recibo de pago**: ábrelo en el navegador para verlo o imprimirlo.')
            ->action('Ver mi recibo', Notificador::url("mis-pedidos/{$p->id}/recibo?gracias=1"))
            ->attachData(view('correos.recibo', ['r' => $r])->render(), "recibo-{$p->codigo}.html", ['mime' => 'text/html']);
    }
}
