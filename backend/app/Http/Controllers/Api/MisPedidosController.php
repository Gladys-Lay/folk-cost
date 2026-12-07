<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\SolicitarPedidoRequest;
use App\Models\Pedido;
use App\Models\Vestimenta;
use App\Notifications\CitaRecojo;
use App\Services\Notificador;
use Illuminate\Validation\Rule;
use App\Services\Otp;
use App\Services\PedidoService;
use App\Services\Recibos;
use Illuminate\Support\Facades\Storage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Pedidos del cliente que inició sesión. */
class MisPedidosController extends Controller
{
    public function __construct(private PedidoService $servicio) {}


    public function index(Request $request): JsonResponse
    {
        return response()->json(
            $request->user()->pedidos()
                ->when($request->tipo, fn ($q, $t) => $q->where('tipo', $t))
                ->with('vestimenta:id,nombre,imagen,danza_id,tipo', 'vestimenta.danza:id,nombre')
                ->withSum('pagos', 'monto')
                ->latest()->latest('id')
                ->get()
        );
    }

    public function store(SolicitarPedidoRequest $request): JsonResponse
    {
        $pedido = $this->servicio->registrar(
            $request->user(),
            Vestimenta::findOrFail($request->integer('vestimenta_id')),
            $request->validated(),
        );

        return response()->json(['message' => "Solicitud de alquiler {$pedido->codigo} registrada. Confirma la reserva y paga el 30 % con QR desde tu pedido.", 'pedido' => $pedido], 201);
    }

    public function show(Request $request, Pedido $pedido): JsonResponse
    {
        abort_unless($pedido->user_id === $request->user()->id, 404);

        return response()->json($pedido->load(['vestimenta.danza', 'detalles.material:id,nombre,unidad', 'historial', 'pagos', 'prendas:id,codigo,talla', 'tienda:id,nombre,direccion,telefono'])->toArray()
            + ['adelanto_minimo' => $pedido->adelanto_requerido, 'porcentaje_reserva' => (float) config('folkcost.porcentaje_reserva'),
                'pago' => $pedido->reserva_confirmada_en ? Recibos::datosPago($pedido) : null]);
    }

    /** POST /mis-pedidos/{pedido}/reserva/codigo — envía el código OTP para confirmar la reserva. */
    public function codigoReserva(Request $request, Pedido $pedido, Otp $otp): JsonResponse
    {
        $this->puedeReservar($request, $pedido);
        $minutos = $otp->enviar($request->user(), 'confirmar_reserva',
            "Reserva {$pedido->codigo}: adelanto de Bs ".number_format($pedido->adelanto_requerido, 0, ',', '.').' ('.round(config('folkcost.porcentaje_reserva') * 100).' % de Bs '.number_format($pedido->monto_total, 0, ',', '.').').');

        return response()->json(['message' => "Te enviamos un código a tu correo. Vence en {$minutos} minutos.", 'minutos' => $minutos]);
    }

    /** POST /mis-pedidos/{pedido}/reserva — confirma la reserva con el código y muestra el QR para pagar el 30 %. */
    public function confirmarReserva(Request $request, Pedido $pedido, Otp $otp): JsonResponse
    {
        $this->puedeReservar($request, $pedido);
        $otp->verificar($request->user(), 'confirmar_reserva', $request->input('codigo'));
        $pedido->update(['reserva_confirmada_en' => now()]);
        $pedido->historial()->create(['estado' => $pedido->estado, 'user_id' => $request->user()->id, 'comentario' => 'El cliente confirmó la reserva con su código; falta el pago del adelanto.']);

        return response()->json(['message' => 'Reserva confirmada. Paga el adelanto con el QR para asegurar tus trajes.', 'pago' => Recibos::datosPago($pedido)]);
    }

    /**
     * POST /mis-pedidos/{pedido}/comprobante (comprobante, hora?) — el cliente paga por QR y sube la foto.
     * El comprobante queda "por verificar": el taller lo revisa y recién al aprobarlo se registra el adelanto
     * (el pedido pasa a reservado y le llega su recibo). Si el taller lo rechaza, el cliente puede subir otro.
     * Con la hora, queda agendada la cita para recoger.
     */
    public function comprobante(Request $request, Pedido $pedido): JsonResponse
    {
        abort_unless($pedido->user_id === $request->user()->id, 404);
        abort_unless($pedido->reserva_confirmada_en, 422, 'Primero confirma la reserva con tu código.');
        abort_if(in_array($pedido->estado, ['cancelado', 'devuelto'], true) || $pedido->saldo <= 0, 422, 'Este pedido no tiene pagos pendientes.');
        abort_if($pedido->comprobante_estado === 'pendiente', 422, 'Tu comprobante ya está en revisión. Te avisaremos por correo.');
        $horas = $this->horas();
        $request->validate([
            'comprobante' => ['required', 'image', 'mimes:jpeg,png,webp', 'max:4096'],
            'hora' => ['nullable', Rule::in($horas)],
        ], ['comprobante.max' => 'La foto no debe pesar más de 4 MB.', 'hora.in' => 'Elige una hora entre '.reset($horas).' y '.end($horas).'.'],
            ['comprobante' => 'foto del comprobante']);
        $cita = $request->filled('hora') && ! $pedido->cita_en ? $this->horaCita($pedido, $request->input('hora')) : null;

        $anterior = $pedido->comprobante;
        $pedido->update([
            'comprobante' => $request->file('comprobante')->store('comprobantes', 'local'),   // fuera de la carpeta pública
            'comprobante_en' => now(), 'comprobante_estado' => 'pendiente', 'comprobante_motivo' => null, 'comprobante_revisado_en' => null,
        ]);
        if ($anterior) {
            Storage::disk('local')->delete($anterior);
        }
        $pedido->historial()->create(['estado' => $pedido->estado, 'user_id' => $request->user()->id,
            'comentario' => 'El cliente subió el comprobante de su pago por QR: queda por verificar.']);
        Notificador::enviar(\App\Models\User::where('rol', 'admin')->where('activo', true)->get(), new \App\Notifications\ComprobantePorVerificar($pedido));
        if ($cita) {
            $this->agendar($request, $pedido->refresh(), $cita);
        }

        return response()->json([
            'message' => '¡Gracias! Recibimos tu comprobante. El taller lo verificará y te enviará tu recibo por correo.',
            'pedido' => ['id' => $pedido->id, 'estado' => $pedido->estado, 'cita_en' => $pedido->cita_en, 'comprobante_estado' => 'pendiente'],
        ]);
    }

    /**
     * POST /mis-pedidos/{pedido}/finalizar {hora} — cambia (o elige) la hora para recoger.
     * Le llega un correo con la cita y el archivo de calendario.
     */
    public function finalizar(Request $request, Pedido $pedido): JsonResponse
    {
        abort_unless($pedido->user_id === $request->user()->id, 404);
        abort_unless($pedido->reserva_confirmada_en && ($pedido->comprobante_en || $pedido->estado !== 'pendiente'), 422,
            'Para finalizar, confirma la reserva y paga el adelanto.');
        abort_if(in_array($pedido->estado, ['entregado', 'devuelto', 'cancelado'], true), 422, 'Este pedido ya no tiene recojo pendiente.');
        abort_if($pedido->cita_en, 422, 'Tu cita ya está reservada. Si necesitas cambiarla, escríbenos por WhatsApp.');
        $horas = $this->horas();
        $datos = $request->validate(['hora' => ['required', Rule::in($horas)]],
            ['hora.required' => 'Elige la hora para recoger.', 'hora.in' => 'Elige una hora entre '.reset($horas).' y '.end($horas).'.']);
        $this->agendar($request, $pedido, $this->horaCita($pedido, $datos['hora']));

        return response()->json(['message' => 'Cita guardada. Te la enviamos a tu correo.', 'cita_en' => $pedido->cita_en, 'horas' => $horas]);
    }

    private function horaCita(Pedido $pedido, string $hora): \Illuminate\Support\Carbon
    {
        $cita = \Illuminate\Support\Carbon::parse($pedido->fecha_entrega->toDateString().' '.$hora, config('folkcost.zona_horaria'));
        abort_if($cita->isPast(), 422, 'Esa hora ya pasó. Elige otra.');

        return $cita;
    }

    private function agendar(Request $request, Pedido $pedido, \Illuminate\Support\Carbon $cita): void
    {
        $pedido->update(['cita_en' => $cita->copy()->utc()]);
        $pedido->historial()->create(['estado' => $pedido->estado, 'user_id' => $request->user()->id,
            'comentario' => 'Reserva finalizada. Cita para recoger: '.$cita->format('d/m/Y H:i').'.']);
        Notificador::enviar($request->user(), new CitaRecojo($pedido));
        foreach (\App\Models\User::where('rol', 'admin')->where('activo', true)->get() as $admin) {
            Notificador::enviar($admin, new CitaRecojo($pedido, true));
        }
    }

    private function horas(): array
    {
        $c = config('folkcost.citas');
        $horas = [];
        for ($t = strtotime($c['desde']); $t <= strtotime($c['hasta']); $t += $c['cada_minutos'] * 60) {
            $horas[] = date('H:i', $t);
        }

        return $horas;
    }

    /** Horas disponibles para la cita. */
    public function horasCita(): JsonResponse
    {
        $c = config('folkcost.citas');
        $horas = [];
        for ($t = strtotime($c['desde']); $t <= strtotime($c['hasta']); $t += $c['cada_minutos'] * 60) {
            $horas[] = date('H:i', $t);
        }

        return response()->json($horas);
    }

    private function puedeReservar(Request $request, Pedido $pedido): void
    {
        abort_unless($pedido->user_id === $request->user()->id, 404);
        abort_if($pedido->estado !== 'pendiente', 422, 'Este pedido ya está reservado o no se puede reservar.');
    }

    /** El cliente puede cancelar mientras el taller no haya empezado. */
    public function cancelar(Request $request, Pedido $pedido): JsonResponse
    {
        abort_unless($pedido->user_id === $request->user()->id, 404);
        abort_if($pedido->estado !== 'pendiente', 422, 'Solo puedes cancelar una solicitud que todavía no tiene adelanto. Si ya reservaste, comunícate con el taller.');

        $this->servicio->cambiarEstado($pedido, 'cancelado', $request->user(), 'Cancelado por el cliente');

        return response()->json(['message' => 'Solicitud cancelada.']);
    }
}
