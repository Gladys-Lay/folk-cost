<?php

namespace App\Notifications;

use App\Models\Consulta;
use App\Services\Notificador;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class ConsultaRecibida extends Notification
{
    public function __construct(public Consulta $consulta) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $c = $this->consulta;

        return (new MailMessage)
            ->subject('Nueva consulta desde la web: '.(\App\Models\Consulta::ASUNTOS[$c->asunto] ?? $c->asunto))
            ->greeting('Nueva consulta')
            ->line("De: {$c->nombre} ({$c->email}".($c->telefono ? ", {$c->telefono}" : '').')')
            ->line($c->mensaje)
            ->action('Ver consultas', Notificador::url('admin/consultas'));
    }
}
