<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Acceso;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Reporte de accesos: quién ingresó, a qué hora salió, cuánto tiempo estuvo y los intentos fallidos. */
class AccesoController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $pagina = $this->consulta($request)->latest('ingreso_en')->latest('id')->paginate($request->integer('por_pagina', 20));
        $pagina->getCollection()->transform(fn (Acceso $a) => $this->fila($a));

        return response()->json($pagina);
    }

    public function resumen(Request $request): JsonResponse
    {
        $zona = config('folkcost.zona_horaria');
        $todos = $this->consulta($request)->get();
        $exitosos = $todos->where('resultado', 'exitoso')->map(fn ($a) => $this->fila($a));

        $porHora = array_fill(0, 24, 0);
        foreach ($exitosos as $a) {
            $porHora[(int) CarbonImmutable::parse($a['ingreso_en'])->setTimezone($zona)->format('G')]++;
        }

        [$desde, $hasta] = $this->rango($request);
        $porDia = [];
        for ($d = $desde->setTimezone($zona)->startOfDay(); $d <= $hasta->setTimezone($zona); $d = $d->addDay()) {
            $porDia[$d->format('Y-m-d')] = ['dia' => $d->format('Y-m-d'), 'exitosos' => 0, 'fallidos' => 0];
        }
        foreach ($todos as $a) {
            $dia = $a->ingreso_en->setTimezone($zona)->format('Y-m-d');
            if (isset($porDia[$dia])) {
                $porDia[$dia][$a->resultado === 'exitoso' ? 'exitosos' : 'fallidos']++;
            }
        }

        $duraciones = $exitosos->pluck('duracion_minutos')->filter(fn ($m) => $m !== null);

        return response()->json([
            'ingresos' => $exitosos->count(),
            'usuarios_distintos' => $exitosos->pluck('user_id')->unique()->count(),
            'fallidos' => $todos->where('resultado', '!=', 'exitoso')->count(),
            'en_linea' => Acceso::where('resultado', 'exitoso')->whereNull('salida_en')->where('ultima_actividad_en', '>=', now()->subMinutes(5))->distinct('user_id')->count('user_id'),
            'duracion_promedio' => $duraciones->isEmpty() ? 0 : round($duraciones->avg(), 1),
            'por_hora' => array_map(fn ($h, $n) => ['hora' => $h, 'ingresos' => $n], array_keys($porHora), $porHora),
            'por_dia' => array_values($porDia),
            'tipos_salida' => $exitosos->groupBy('tipo_salida')->map->count(),
        ]);
    }

    public function exportar(Request $request): StreamedResponse
    {
        $zona = config('folkcost.zona_horaria');
        $filas = $this->consulta($request)->latest('ingreso_en')->get()->map(fn ($a) => $this->fila($a));
        $hora = fn ($v) => $v ? CarbonImmutable::parse($v)->setTimezone($zona)->format('d/m/Y H:i:s') : '';

        return response()->streamDownload(function () use ($filas, $hora) {
            $s = fopen('php://output', 'w');
            fwrite($s, "\xEF\xBB\xBF");
            fputcsv($s, ['Usuario', 'Correo', 'Rol', 'Resultado', 'Ingreso', 'Salida', 'Duración (min)', 'Cómo salió'], ';');
            foreach ($filas as $f) {
                fputcsv($s, [
                    $f['usuario'] ?? '—', $f['email'], $f['rol'] ?? '—', $f['resultado'], $hora($f['ingreso_en']), $hora($f['salida_en']),
                    $f['duracion_minutos'] ?? '', $f['estado'],
                ], ';');
            }
            fclose($s);
        }, 'reporte-accesos-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** Calcula la salida efectiva: si la visita sigue abierta pero lleva 30 min sin actividad, cuenta como salida por inactividad. */
    private function fila(Acceso $a): array
    {
        $salida = $a->salida_en;
        $tipo = $a->tipo_salida;
        $estado = 'Sin salida';

        if ($a->resultado !== 'exitoso') {
            $estado = $a->resultado === 'bloqueado' ? 'Cuenta desactivada' : 'Contraseña incorrecta';
        } elseif ($salida) {
            $estado = Acceso::TIPOS_SALIDA[$tipo] ?? 'Salió';
        } elseif ($a->ultima_actividad_en && $a->ultima_actividad_en->lt(now()->subMinutes(Acceso::MINUTOS_INACTIVIDAD))) {
            $salida = $a->ultima_actividad_en;
            $tipo = 'inactividad';
            $estado = Acceso::TIPOS_SALIDA['inactividad'];
        } else {
            $estado = $a->ultima_actividad_en && $a->ultima_actividad_en->gte(now()->subMinutes(5)) ? 'En línea' : 'Inactivo';
        }

        $fin = $a->resultado === 'exitoso' ? ($salida ?? now()) : null;

        return [
            'id' => $a->id,
            'user_id' => $a->user_id,
            'usuario' => $a->usuario?->name,
            'rol' => $a->usuario?->rol,
            'email' => $a->email,
            'resultado' => $a->resultado,
            'metodo' => $a->metodo,
            'ingreso_en' => $a->ingreso_en->toIso8601String(),
            'ultima_actividad_en' => $a->ultima_actividad_en?->toIso8601String(),
            'salida_en' => $salida?->toIso8601String(),
            'tipo_salida' => $tipo,
            'estado' => $estado,
            'en_linea' => $estado === 'En línea',
            'duracion_minutos' => $fin ? round($a->ingreso_en->diffInSeconds($fin) / 60, 1) : null,
        ];
    }

    private function consulta(Request $request): Builder
    {
        $request->validate([
            'desde' => ['nullable', 'date'],
            'hasta' => ['nullable', 'date', 'after_or_equal:desde'],
            'resultado' => ['nullable', Rule::in(['exitoso', 'fallido', 'bloqueado', 'no_exitoso'])],
            'rol' => ['nullable', Rule::in(['admin', 'cliente'])],
            'q' => ['nullable', 'string', 'max:100'],
            'user_id' => ['nullable', 'integer'],
        ]);
        [$desde, $hasta] = $this->rango($request);

        return Acceso::with('usuario:id,name,rol')
            ->whereBetween('ingreso_en', [$desde, $hasta])
            ->when($request->resultado === 'no_exitoso', fn ($q) => $q->where('resultado', '!=', 'exitoso'))
            ->when($request->resultado && $request->resultado !== 'no_exitoso', fn ($q) => $q->where('resultado', $request->resultado))
            ->when($request->rol, fn ($q, $r) => $q->whereHas('usuario', fn ($u) => $u->where('rol', $r)))
            ->when($request->user_id, fn ($q, $id) => $q->where('user_id', $id))
            ->when($request->q, fn ($q, $t) => $q->where(fn ($w) => $w->where('email', 'like', '%'.mb_strtolower($t).'%')
                ->orWhereHas('usuario', fn ($u) => $u->whereRaw('lower(name) like ?', ['%'.mb_strtolower($t).'%']))));
    }

    /** Fechas del filtro en la hora de Bolivia, convertidas a UTC para consultar. */
    private function rango(Request $request): array
    {
        $zona = config('folkcost.zona_horaria');
        $hasta = CarbonImmutable::parse($request->input('hasta', now($zona)->toDateString()), $zona)->endOfDay()->utc();
        $desde = CarbonImmutable::parse($request->input('desde', now($zona)->subDays(6)->toDateString()), $zona)->startOfDay()->utc();

        return [$desde, $hasta];
    }
}
