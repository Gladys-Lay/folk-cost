<?php

namespace App\Notifications;

use App\Models\Configuracion;
use App\Models\Cotizacion;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Cita en el taller para ver en detalle una cotización de confección (con archivo de calendario .ics). */
class CitaCotizacion extends Notification
{
    public function __construct(public Cotizacion $cotizacion, public bool $paraTaller = false) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $c = $this->cotizacion->loadMissing(['vestimenta', 'cliente']);
        $n = Configuracion::todos();
        $cita = $c->cita_en->copy()->timezone(config('folkcost.zona_horaria'));
        $lugar = "{$n['nombre_negocio']}: {$n['direccion']}, {$n['ciudad']}";

        if ($this->paraTaller) {
            return (new MailMessage)
                ->subject("Cita de cotización {$c->codigo}: ".$cita->format('d/m/Y H:i'))
                ->greeting('Nueva cita en el taller')
                ->line("{$c->cliente->name} (cel. {$c->cliente->telefono}) vendrá el **".$cita->translatedFormat('l d/m/Y').'** a las **'.$cita->format('H:i')."** para ver los detalles de su confección.")
                ->line("{$c->vestimenta->nombre} · {$c->cantidad} prendas · Bs ".number_format($c->monto_total, 0, ',', '.').'.')
                ->action('Ver cotización', rtrim(config('folkcost.frontend_url'), '/')."/admin/cotizaciones/{$c->id}");
        }

        return (new MailMessage)
            ->subject('Tu cita en el taller: '.$cita->format('d/m/Y').' a las '.$cita->format('H:i'))
            ->greeting("¡Te esperamos, {$notifiable->name}!")
            ->line("Agendaste una cita para ver en detalle tu cotización **{$c->codigo}** (modelos, telas, bordados y tallas).")
            ->line('**Fecha:** '.$cita->translatedFormat('l d \d\e F \d\e Y'))
            ->line('**Hora:** '.$cita->format('H:i'))
            ->line("**Lugar:** {$lugar}")
            ->line("**Traje:** {$c->vestimenta->nombre} · {$c->cantidad} prenda(s)")
            ->line('Si no puedes venir, cambia la hora desde tu cotización o escríbenos por WhatsApp al '.preg_replace('/^591/', '', $n['whatsapp']).'.')
            ->action('Ver mi cotización', rtrim(config('folkcost.frontend_url'), '/')."/mis-pedidos/cotizaciones/{$c->id}")
            ->attachData($this->ics($c, $lugar), "cita-{$c->codigo}.ics", ['mime' => 'text/calendar']);
    }

    private function ics(Cotizacion $c, string $lugar): string
    {
        $ini = $c->cita_en->copy()->utc();
        $fin = $ini->copy()->addMinutes(30);
        $esc = fn (string $t) => str_replace([',', ';', "\n"], ['\,', '\;', '\n'], $t);

        return implode("\r\n", [
            'BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//Folk Cost//Citas//ES', 'METHOD:PUBLISH', 'BEGIN:VEVENT',
            'UID:cita-'.$c->codigo.'@folkcost', 'DTSTAMP:'.now()->utc()->format('Ymd\THis\Z'),
            'DTSTART:'.$ini->format('Ymd\THis\Z'), 'DTEND:'.$fin->format('Ymd\THis\Z'),
            'SUMMARY:'.$esc("Cita confección {$c->codigo} - Folk Cost"), 'LOCATION:'.$esc($lugar),
            'DESCRIPTION:'.$esc("Ver detalles de {$c->vestimenta->nombre}, {$c->cantidad} prendas."),
            'BEGIN:VALARM', 'TRIGGER:-PT2H', 'ACTION:DISPLAY', 'DESCRIPTION:Cita en Folk Cost', 'END:VALARM',
            'END:VEVENT', 'END:VCALENDAR', '',
        ]);
    }
}
