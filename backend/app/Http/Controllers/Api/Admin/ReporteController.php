<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Pago;
use App\Models\Pedido;
use App\Services\ReporteService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReporteController extends Controller
{
    public function __construct(private ReporteService $reportes) {}

    public function resumen(): JsonResponse
    {
        return response()->json($this->reportes->resumen());
    }

    /** Lista de reportes disponibles. */
    public function tipos(): JsonResponse
    {
        return response()->json(collect(ReporteService::TIPOS)->map(fn ($t, $k) => ['tipo' => $k, 'titulo' => $t])->values());
    }

    public function ver(Request $request, string $tipo): JsonResponse
    {
        return response()->json($this->reportes->generar($tipo, $this->filtros($request)));
    }

    /** Descarga en CSV (se abre con Excel), con las mismas columnas que se ven en pantalla. */
    public function exportar(Request $request, string $tipo): StreamedResponse
    {
        $r = $this->reportes->generar($tipo, $this->filtros($request));
        $zona = config('folkcost.zona_horaria');

        $valor = function ($v, string $formato) use ($zona) {
            if ($v === null) {
                return '';
            }

            return match ($formato) {
                'fecha' => Carbon::parse($v)->format('d/m/Y'),
                'mes' => Carbon::parse($v)->translatedFormat('F Y'),
                'fechahora' => Carbon::parse($v)->setTimezone($zona)->format('d/m/Y H:i'),
                'estado' => Pedido::NOMBRES_ESTADO[$v] ?? $v,
                'bs', 'num', 'dias' => str_replace('.', ',', (string) $v),
                default => $v,
            };
        };

        return response()->streamDownload(function () use ($r, $valor) {
            $salida = fopen('php://output', 'w');
            fwrite($salida, "\xEF\xBB\xBF"); // BOM: Excel reconoce las tildes
            fputcsv($salida, [$r['titulo'].' ('.Carbon::parse($r['filtros']['desde'])->format('d/m/Y').' al '.Carbon::parse($r['filtros']['hasta'])->format('d/m/Y').')'], ';');
            fputcsv($salida, array_column($r['columnas'], 'titulo'), ';');
            foreach ($r['filas'] as $fila) {
                fputcsv($salida, array_map(fn ($c) => $valor($fila[$c['clave']] ?? null, $c['formato']), $r['columnas']), ';');
            }
            if (! empty($r['totales'])) {
                fputcsv($salida, array_map(fn ($c) => isset($r['totales'][$c['clave']]) ? $valor($r['totales'][$c['clave']], in_array($c['formato'], ['bs', 'num']) ? $c['formato'] : 'texto') : '', $r['columnas']), ';');
            }
            fclose($salida);
        }, "reporte-{$tipo}-".now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function filtros(Request $request): array
    {
        return $request->validate([
            'agrupar' => ['nullable', Rule::in(['dia', 'semana', 'mes'])],
            'desde' => ['nullable', 'date'],
            'hasta' => ['nullable', 'date', 'after_or_equal:desde'],
            'estado' => ['nullable', Rule::in(Pedido::ESTADOS)],
            'metodo' => ['nullable', Rule::in(Pago::METODOS)],
            'tipo_pago' => ['nullable', Rule::in(array_keys(Pago::TIPOS))],
        ]);
    }
}
