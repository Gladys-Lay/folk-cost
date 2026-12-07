<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\CotizacionRequest;
use App\Models\Cotizacion;
use App\Models\User;
use App\Models\Vestimenta;
use App\Notifications\CitaCotizacion;
use App\Services\CotizacionService;
use App\Services\Notificador;
use App\Services\PedidoService;
use App\Services\Recibos;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Solicitudes de confección (cotizaciones) del cliente que inició sesión. */
class MisCotizacionesController extends Controller
{
    public function __construct(private CotizacionService $servicio, private PedidoService $pedidos) {}

    public function index(Request $request): JsonResponse
    {
        $this->servicio->marcarVencidas();

        return response()->json(
            Cotizacion::where('user_id', $request->user()->id)->with(['vestimenta:id,nombre,imagen,tipo', 'pedido:id,cotizacion_id,codigo,estado'])
                ->latest()->latest('id')->get()
        );
    }

    public function store(CotizacionRequest $request): JsonResponse
    {
        $cot = $this->servicio->solicitar($request->user(), Vestimenta::findOrFail($request->integer('vestimenta_id')), $request->validated());

        return response()->json([
            'message' => "Solicitud de confección {$cot->codigo} enviada. El taller revisará el precio y te enviará la cotización por correo.",
            'cotizacion' => $cot,
        ], 201);
    }

    public function show(Request $request, Cotizacion $cotizacion): JsonResponse
    {
        abort_unless($cotizacion->user_id === $request->user()->id, 404);
        $this->servicio->marcarVencidas();

        return response()->json($cotizacion->refresh()->load(['vestimenta.danza', 'pedido:id,cotizacion_id,codigo,estado']));
    }

    public function responder(Request $request, Cotizacion $cotizacion): JsonResponse
    {
        abort_unless($cotizacion->user_id === $request->user()->id, 404);
        $datos = $request->validate(['acepta' => ['required', 'boolean']]);
        $cot = $this->servicio->responder($cotizacion, $request->user(), (bool) $datos['acepta']);

        return response()->json([
            'message' => $cot->estado === 'aceptada'
                ? "¡Listo! Se creó tu pedido de confección {$cot->pedido->codigo}. Deja el adelanto en el taller para empezar."
                : 'Cotización rechazada. Si quieres, puedes pedir otra con otros materiales o cantidades.',
            'cotizacion' => $cot,
        ]);
    }

    /**
     * POST /mis-pedidos/cotizaciones/{c}/cita {fecha, hora} — el cliente agenda (o cambia) su cita en el taller
     * para ver en detalle modelos, telas y tallas. Le llega un correo con el archivo de calendario.
     */
    public function cita(Request $request, Cotizacion $cotizacion): JsonResponse
    {
        abort_unless($cotizacion->user_id === $request->user()->id, 404);
        abort_if(in_array($cotizacion->estado, ['rechazada', 'vencida'], true), 422, 'Esta cotización ya no está vigente.');
        abort_if($cotizacion->cita_estado === 'atendida', 422, 'Tu cita ya fue atendida. Si necesitas otra, escríbenos por WhatsApp.');
        abort_if($cotizacion->cita_estado === 'pendiente', 422, 'Tu cita ya está reservada. Si necesitas cambiarla, escríbenos por WhatsApp.');

        $horas = self::horas();
        $zona = config('folkcost.zona_horaria');
        $hoy = now($zona)->toDateString();
        $datos = $request->validate([
            'fecha' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.$hoy, 'before_or_equal:'.now($zona)->addDays(60)->toDateString()],
            'hora' => ['required', Rule::in($horas)],
        ], [
            'fecha.required' => 'Elige el día de tu cita.', 'fecha.after_or_equal' => 'Elige un día desde hoy.',
            'fecha.before_or_equal' => 'Elige un día dentro de los próximos 60 días.',
            'hora.required' => 'Elige la hora de tu cita.', 'hora.in' => 'Elige una hora entre '.reset($horas).' y '.end($horas).'.',
        ]);

        $cita = Carbon::parse($datos['fecha'].' '.$datos['hora'], $zona);
        abort_if($cita->isSunday(), 422, 'Los domingos el taller no atiende. Elige otro día.');
        abort_if($cita->isPast(), 422, 'Esa hora ya pasó. Elige otra.');

        $cotizacion->update(['cita_en' => $cita->copy()->utc(), 'cita_estado' => 'pendiente']);
        Notificador::enviar($request->user(), new CitaCotizacion($cotizacion));
        Notificador::enviar(User::where('rol', User::ROL_ADMIN)->where('activo', true)->get(), new CitaCotizacion($cotizacion, true));

        return response()->json([
            'message' => 'Cita agendada para el '.$cita->format('d/m/Y').' a las '.$cita->format('H:i').'. Te enviamos los datos por correo.',
            'cotizacion' => $this->cargar($cotizacion),
        ]);
    }

    /**
     * POST /mis-pedidos/cotizaciones/{c}/adelanto (comprobante, confirmo) — el cliente paga el adelanto por QR.
     * Si la cotización estaba enviada, pagar el adelanto la acepta y crea el pedido de confección;
     * el cobro queda registrado en ese pedido y recién entonces se puede ver el recibo del adelanto.
     */
    public function adelanto(Request $request, Cotizacion $cotizacion): JsonResponse
    {
        abort_unless($cotizacion->user_id === $request->user()->id, 404);
        $this->servicio->marcarVencidas();
        $cotizacion->refresh();
        abort_if($cotizacion->adelanto_en, 422, 'Ya pagaste el adelanto de esta cotización.');
        abort_unless(in_array($cotizacion->estado, ['enviada', 'aceptada'], true), 422, $cotizacion->estado === 'solicitada'
            ? 'El adelanto se habilita cuando el taller te envíe el precio final.'
            : 'Esta cotización ya no está vigente.');
        $request->validate([
            'comprobante' => ['required', 'image', 'mimes:jpeg,png,webp', 'max:4096'],
            'confirmo' => ['accepted'],
        ], ['comprobante.max' => 'La foto no debe pesar más de 4 MB.', 'confirmo.accepted' => 'Confirma que estás seguro de pagar el adelanto.'],
            ['comprobante' => 'foto del comprobante']);

        $ruta = $request->file('comprobante')->store('comprobantes', 'local');
        try {
            if ($cotizacion->estado === 'enviada') {
                $cotizacion = $this->servicio->responder($cotizacion, $request->user(), true);
            }
            $pedido = $cotizacion->pedido()->firstOrFail();
            abort_if($pedido->estado !== 'pendiente', 422, 'Tu pedido de confección ya tiene adelanto registrado.');
            $monto = $pedido->adelanto_requerido;

            DB::transaction(function () use ($cotizacion, $pedido, $request, $ruta, $monto) {
                $this->pedidos->registrarPago($pedido, $request->user(), [
                    'tipo' => 'adelanto', 'metodo' => 'qr', 'monto' => $monto, 'fecha_pago' => now()->toDateString(),
                    'referencia' => "Pago QR de la cotización {$cotizacion->codigo}",
                ]);
                $pedido->update(['comprobante' => $ruta, 'comprobante_en' => now()]);
                $cotizacion->update(['adelanto_monto' => $monto, 'adelanto_en' => now(), 'adelanto_comprobante' => $ruta]);
            });
        } catch (\Throwable $e) {
            Storage::disk('local')->delete($ruta);
            throw $e;
        }

        return response()->json([
            'message' => 'Adelanto registrado. Ya puedes ver e imprimir tu recibo.',
            'cotizacion' => $this->cargar($cotizacion),
        ]);
    }

    /** GET /mis-pedidos/cotizaciones/{c}/recibo-adelanto — solo existe después de pagar el adelanto. */
    public function reciboAdelanto(Request $request, Cotizacion $cotizacion): JsonResponse
    {
        abort_unless($cotizacion->user_id === $request->user()->id, 404);
        abort_unless($cotizacion->adelanto_en, 404, 'El recibo aparece cuando pagas el adelanto.');

        return response()->json(Recibos::reciboAdelanto($cotizacion));
    }

    /** GET /mis-pedidos/cotizaciones/{c}/qr-pago — QR generado con el monto exacto del adelanto. */
    public function qrPago(Request $request, Cotizacion $cotizacion): JsonResponse
    {
        abort_unless($cotizacion->user_id === $request->user()->id, 404);
        abort_unless(in_array($cotizacion->estado, ['enviada', 'aceptada'], true) && ! $cotizacion->adelanto_en, 422, 'No hay un adelanto por pagar.');

        return response()->json(Recibos::qrPago($cotizacion->adelanto_requerido, 'Adelanto '.$cotizacion->codigo, $cotizacion->codigo));
    }

    /** GET /mis-pedidos/cotizaciones/horas — horas disponibles para la cita. */
    public function horasCita(): JsonResponse
    {
        return response()->json(self::horas());
    }

    /** GET /comprobantes/cotizacion/{c} — foto del pago del adelanto (dueño o taller). */
    public function comprobante(Request $request, Cotizacion $cotizacion): StreamedResponse
    {
        $u = $request->user();
        abort_unless($u->rol === User::ROL_ADMIN || $cotizacion->user_id === $u->id, 404);
        abort_unless($cotizacion->adelanto_comprobante && Storage::disk('local')->exists($cotizacion->adelanto_comprobante), 404);

        return Storage::disk('local')->response($cotizacion->adelanto_comprobante,
            'comprobante-'.$cotizacion->codigo.'.'.pathinfo($cotizacion->adelanto_comprobante, PATHINFO_EXTENSION), ['Cache-Control' => 'private, no-store']);
    }

    private function cargar(Cotizacion $cotizacion): Cotizacion
    {
        return $cotizacion->refresh()->load(['vestimenta.danza', 'pedido:id,cotizacion_id,codigo,estado']);
    }

    public static function horas(): array
    {
        $c = config('folkcost.citas');
        $horas = [];
        for ($t = strtotime($c['desde']); $t <= strtotime($c['hasta']); $t += $c['cada_minutos'] * 60) {
            $horas[] = date('H:i', $t);
        }

        return $horas;
    }
}
