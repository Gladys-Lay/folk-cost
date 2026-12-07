<?php

namespace App\Notifications;

use App\Models\Configuracion;
use App\Models\Pedido;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Cita para recoger los trajes: llega al cliente cuando finaliza su reserva (con archivo de calendario .ics). */
class CitaRecojo extends Notification
{
    public function __construct(public Pedido $pedido, public bool $paraTaller = false) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $p = $this->pedido->loadMissing(['vestimenta', 'tienda', 'cliente']);
        $n = Configuracion::todos();
        $zona = config('folkcost.zona_horaria');
        $cita = $p->cita_en->copy()->timezone($zona);
        $lugar = $p->tienda ? "{$p->tienda->nombre}: {$p->tienda->direccion}" : "{$n['nombre_negocio']}: {$n['direccion']}, {$n['ciudad']}";
        $accion = $p->esAlquiler() ? 'recoger tus trajes' : 'recoger tu confección';

        if ($this->paraTaller) {
            return (new MailMessage)
                ->subject("Cita de recojo {$p->codigo}: ".$cita->format('d/m/Y H:i'))
                ->greeting('Nueva cita')
                ->line("{$p->cliente->name} (cel. {$p->cliente->telefono}) vendrá el **".$cita->translatedFormat('l d/m/Y')."** a las **".$cita->format('H:i')."** para {$accion}.")
                ->line("{$p->vestimenta->nombre} · {$p->cantidad} prendas · saldo pendiente Bs ".number_format($p->saldo, 0, ',', '.').'.')
                ->action('Ver pedido', rtrim(config('folkcost.frontend_url'), '/')."/admin/pedidos/{$p->id}");
        }

        return (new MailMessage)
            ->subject("Tu cita para {$accion}: ".$cita->format('d/m/Y').' a las '.$cita->format('H:i'))
            ->greeting("¡Listo, {$notifiable->name}!")
            ->line("Tu reserva **{$p->codigo}** quedó registrada. Te esperamos:")
            ->line('**Fecha:** '.$cita->translatedFormat('l d \d\e F \d\e Y'))
            ->line('**Hora:** '.$cita->format('H:i'))
            ->line("**Lugar:** {$lugar}")
            ->line("**Traje:** {$p->vestimenta->nombre} · {$p->cantidad} prenda(s)")
            ->line('**Saldo a pagar al recoger:** Bs '.number_format($p->saldo, 0, ',', '.'))
            ->line($p->esAlquiler()
                ? '**Para recoger debes dejar como garantía:** '.implode(' y ', array_map('mb_strtolower', config('folkcost.requisitos_alquiler'))).'. Te los devolvemos cuando devuelvas los trajes.'
                : 'Trae tu carnet de identidad.')
            ->line('Si no puedes venir, escríbenos por WhatsApp al '.preg_replace('/^591/', '', $n['whatsapp']).'.')
            ->action('Ver mi pedido', rtrim(config('folkcost.frontend_url'), '/')."/mis-pedidos/{$p->id}")
            ->attachData($this->ics($p, $lugar), "cita-{$p->codigo}.ics", ['mime' => 'text/calendar']);
    }

    /** Archivo de calendario: al abrirlo se agrega la cita al celular o a Google Calendar. */
    private function ics(Pedido $p, string $lugar): string
    {
        $ini = $p->cita_en->copy()->utc();
        $fin = $ini->copy()->addMinutes(30);
        $esc = fn (string $t) => str_replace([',', ';', "\n"], ['\,', '\;', '\n'], $t);

        return implode("\r\n", [
            'BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//Folk Cost//Citas//ES', 'METHOD:PUBLISH', 'BEGIN:VEVENT',
            'UID:cita-'.$p->codigo.'@folkcost', 'DTSTAMP:'.now()->utc()->format('Ymd\THis\Z'),
            'DTSTART:'.$ini->format('Ymd\THis\Z'), 'DTEND:'.$fin->format('Ymd\THis\Z'),
            'SUMMARY:'.$esc("Recoger trajes {$p->codigo} - Folk Cost"), 'LOCATION:'.$esc($lugar),
            'DESCRIPTION:'.$esc("{$p->vestimenta->nombre}, {$p->cantidad} prendas. Saldo Bs ".number_format($p->saldo, 0, ',', '.')),
            'BEGIN:VALARM', 'TRIGGER:-PT2H', 'ACTION:DISPLAY', 'DESCRIPTION:Cita en Folk Cost', 'END:VALARM',
            'END:VEVENT', 'END:VCALENDAR', '',
        ]);
    }
}
