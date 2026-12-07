<?php

namespace App\Services;

use App\Models\Acceso;
use App\Models\Pago;
use App\Models\Pedido;
use App\Models\Prenda;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Dashboard y reportes: alquileres, confecciones, cotizaciones, cobros y usuarios.
 * Cada reporte devuelve sus columnas (título y formato) y sus filas; así la pantalla y el CSV son genéricos.
 * La agrupación por fecha usa date_trunc de PostgreSQL (o su equivalente en SQLite para las pruebas).
 */
class ReporteService
{
    public const TIPOS = [
        'alquileres-grandes' => 'Alquileres de grupos grandes',
        'alquileres-pequenos' => 'Alquileres de grupos pequeños',
        'confecciones' => 'Pedidos de confección',
        'cotizaciones' => 'Cotizaciones de confección',
        'prendas-pendientes' => 'Prendas pendientes de confección (grupos grandes)',
        'prendas-alquiladas' => 'Prendas alquiladas (grupos pequeños)',
        'reservas' => 'Reservas y adelantos',
        'cobros' => 'Cobros y adelantos',
        'clientes' => 'Clientes: registro, ingresos y en línea',
        'contrasenas' => 'Cambios de contraseña',
        'pedidos-periodo' => 'Pedidos por día, semana o mes',
        'consultas' => 'Consultas desde la web',
        'materiales' => 'Materiales usados en confecciones',
        'stock-bajo' => 'Materiales con stock bajo',
        'tiendas' => 'Tiendas afiliadas: alquileres y comisión',
        'mas-alquilados' => 'Trajes más alquilados',
    ];

    // ================================================================ Dashboard

    public function resumen(): array
    {
        $hoy = now()->startOfDay();
        $inicioMes = now()->startOfMonth();
        $activos = fn () => Pedido::enCurso();

        $pagado = DB::table('pagos')->select('pedido_id', DB::raw('sum(monto) as pagado'))->groupBy('pedido_id');
        $saldo = DB::table('pedidos')->leftJoinSub($pagado, 'p', 'p.pedido_id', '=', 'pedidos.id')
            ->whereNotIn('estado', ['cancelado'])->selectRaw('coalesce(sum(pedidos.monto_total - coalesce(p.pagado, 0)), 0) as saldo')->value('saldo');

        $lista = fn ($q) => $q->with(['cliente:id,name', 'vestimenta:id,nombre'])->limit(8)->get()
            ->map(fn (Pedido $p) => ['id' => $p->id, 'codigo' => $p->codigo, 'tipo' => $p->tipo, 'cliente' => $p->cliente->name, 'vestimenta' => $p->vestimenta->nombre,
                'grupo' => $p->grupo, 'cantidad' => $p->cantidad, 'estado' => $p->estado, 'fecha_entrega' => $p->fecha_entrega?->toDateString(),
                'fecha_devolucion' => $p->fecha_devolucion?->toDateString(), 'atraso' => $p->atraso, 'evento' => $p->evento]);

        return [
            'en_curso' => ['alquiler' => $activos()->where('tipo', 'alquiler')->count(), 'confeccion' => $activos()->where('tipo', 'confeccion')->count()],
            'fletes_activos' => ['grande' => $activos()->where('grupo', 'grande')->count(), 'pequeno' => $activos()->where('grupo', 'pequeno')->count()],
            'cotizaciones_por_revisar' => \App\Models\Cotizacion::where('estado', 'solicitada')->count(),
            'cotizaciones_esperando' => \App\Models\Cotizacion::where('estado', 'enviada')->count(),
            'consultas_nuevas' => \App\Models\Consulta::where('estado', 'nueva')->count(),
            'comprobantes_por_revisar' => Pedido::where('estado', 'pendiente')->whereNotNull('comprobante_en')->count(),
            'tiendas_activas' => DB::table('tiendas')->where('activo', true)->count(),
            'mas_alquilados' => DB::table('pedidos')->where('pedidos.tipo', 'alquiler')->where('pedidos.estado', '!=', 'cancelado')
                ->join('vestimentas', 'vestimentas.id', '=', 'pedidos.vestimenta_id')
                ->groupBy('vestimentas.id', 'vestimentas.nombre')->select('vestimentas.id', 'vestimentas.nombre')
                ->selectRaw('count(*) as veces, sum(pedidos.cantidad) as prendas')->orderByDesc('veces')->limit(5)->get(),
            'sin_adelanto' => Pedido::where('estado', 'pendiente')->count(),
            'atrasados' => Pedido::atrasados()->count(),
            'prendas' => Prenda::selectRaw('estado, count(*) as total')->groupBy('estado')->pluck('total', 'estado'),
            'cobrado_mes' => round((float) DB::table('pagos')->where('fecha_pago', '>=', $inicioMes->toDateString())->sum('monto'), 2),
            'adelantos_mes' => round((float) DB::table('pagos')->where('tipo', 'adelanto')->where('fecha_pago', '>=', $inicioMes->toDateString())->sum('monto'), 2),
            'saldo_por_cobrar' => round((float) $saldo, 2),
            'clientes' => DB::table('users')->where('rol', 'cliente')->count(),
            'en_linea' => DB::table('accesos')->where('resultado', 'exitoso')->whereNull('salida_en')
                ->where('ultima_actividad_en', '>=', now()->subMinutes(5))->distinct()->count('user_id'),
            'fletes_por' => [
                'dia' => $this->fletesPorPeriodo('dia', $hoy->copy()->subDays(13)),
                'semana' => $this->fletesPorPeriodo('semana', $hoy->copy()->subWeeks(7)->startOfWeek()),
                'mes' => $this->fletesPorPeriodo('mes', $hoy->copy()->subMonths(5)->startOfMonth()),
            ],
            'entregas' => [
                'atrasadas' => Pedido::atrasados()->count(),
                'en_confeccion' => Pedido::where('estado', 'en_confeccion')->count(),
                'terminadas' => Pedido::where(fn ($q) => $q->where('estado', 'listo')
                    ->orWhere(fn ($w) => $w->whereIn('estado', ['entregado', 'devuelto'])->where('entregado_en', '>=', now()->subDays(30))))->count(),
            ],
            'lista_atrasados' => $lista(Pedido::atrasados()->orderBy('fecha_entrega')),
            'proximos_recojos' => $lista(Pedido::whereIn('estado', ['pendiente', 'reservado', 'en_confeccion', 'listo'])
                ->whereBetween('fecha_entrega', [$hoy->toDateString(), $hoy->copy()->addDays(10)->toDateString()])->orderBy('fecha_entrega')),
        ];
    }

    /** Pedidos (no cancelados) por periodo: alquileres y confecciones, y por grupo. */
    private function fletesPorPeriodo(string $agrupar, Carbon $desde): array
    {
        $d = CarbonImmutable::parse($desde)->startOfDay();
        $h = CarbonImmutable::now()->endOfDay();
        $periodo = $this->periodoSql('created_at', $agrupar);
        $filas = DB::table('pedidos')->where('estado', '!=', 'cancelado')->whereBetween('created_at', [$d, $h])
            ->selectRaw("{$periodo} as periodo, tipo, grupo, count(*) as pedidos, sum(cantidad) as prendas, sum(monto_total) as monto")
            ->groupByRaw("{$periodo}, tipo, grupo")->get()->groupBy('periodo');

        return $this->rellenar($d, $h, $agrupar, function ($clave) use ($filas) {
            $f = collect($filas[$clave] ?? []);

            return [
                'periodo' => $clave,
                'alquiler' => (int) $f->where('tipo', 'alquiler')->sum('pedidos'),
                'confeccion' => (int) $f->where('tipo', 'confeccion')->sum('pedidos'),
                'grande' => (int) $f->where('grupo', 'grande')->sum('pedidos'),
                'pequeno' => (int) $f->where('grupo', 'pequeno')->sum('pedidos'),
                'prendas' => (int) $f->sum('prendas'),
                'monto' => round((float) $f->sum('monto'), 2),
            ];
        });
    }

    // ================================================================ Reportes

    public function generar(string $tipo, array $f): array
    {
        [$desde, $hasta, $agrupar] = $this->rango($f);
        $r = match ($tipo) {
            'alquileres-grandes' => $this->alquileres('grande', $desde, $hasta, $f),
            'alquileres-pequenos' => $this->alquileres('pequeno', $desde, $hasta, $f),
            'confecciones' => $this->confecciones($desde, $hasta, $f),
            'cotizaciones' => $this->cotizaciones($desde, $hasta),
            'consultas' => $this->consultas($desde, $hasta),
            'prendas-pendientes' => $this->prendasPendientes(),
            'prendas-alquiladas' => $this->prendasAlquiladas($desde, $hasta),
            'reservas' => $this->reservas($desde, $hasta),
            'cobros' => $this->cobros($desde, $hasta, $f),
            'clientes' => $this->clientes($desde, $hasta),
            'contrasenas' => $this->contrasenas($desde, $hasta),
            'pedidos-periodo' => $this->pedidosPeriodo($desde, $hasta, $agrupar),
            'materiales' => $this->materiales($desde, $hasta),
            'stock-bajo' => $this->stockBajo(),
            'tiendas' => $this->tiendas($desde, $hasta),
            'mas-alquilados' => $this->masAlquilados($desde, $hasta),
            default => abort(404, 'Reporte no encontrado.'),
        };

        return ['tipo' => $tipo, 'titulo' => self::TIPOS[$tipo],
            'filtros' => ['desde' => $desde->toDateString(), 'hasta' => $hasta->toDateString(), 'agrupar' => $agrupar]] + $r;
    }

    private function alquileres(string $grupo, CarbonImmutable $desde, CarbonImmutable $hasta, array $f): array
    {
        $pedidos = Pedido::with(['cliente:id,name', 'vestimenta:id,nombre'])->withSum('pagos', 'monto')
            ->where('tipo', 'alquiler')->where('grupo', $grupo)->whereBetween('fecha_entrega', [$desde->toDateString(), $hasta->toDateString()])
            ->when(! empty($f['estado']), fn ($q) => $q->where('estado', $f['estado']))
            ->orderBy('fecha_entrega')->get();

        $filas = $pedidos->map(fn (Pedido $p) => [
            'codigo' => $p->codigo, 'cliente' => $p->cliente->name, 'evento' => $p->evento ?? '—', 'modelo' => $p->vestimenta->nombre,
            'tipo' => Prenda::nombreSalida($p->salida), 'prendas' => $p->cantidad,
            'recojo' => $p->fecha_entrega->toDateString(), 'devolucion' => $p->fecha_devolucion?->toDateString(),
            'estado' => $p->estado, 'total' => $p->monto_total, 'cobrado' => $p->total_pagado, 'saldo' => $p->estado === 'cancelado' ? 0 : $p->saldo,
        ])->all();

        return [
            'descripcion' => $grupo === 'grande'
                ? 'Alquileres de '.config('folkcost.grupo_grande_desde').' prendas o más (fraternidades, entradas universitarias), por fecha de recojo.'
                : 'Alquileres de menos de '.config('folkcost.grupo_grande_desde').' prendas, por fecha de recojo.',
            'columnas' => [
                $this->col('cliente', 'Cliente'), $this->col('evento', 'Evento'), $this->col('modelo', 'Traje'), $this->col('tipo', 'Salida'),
                $this->col('prendas', 'Prendas', 'num'), $this->col('recojo', 'Recojo', 'fecha'), $this->col('devolucion', 'Devolución', 'fecha'),
                $this->col('estado', 'Estado', 'estado'), $this->col('total', 'Total', 'bs'), $this->col('cobrado', 'Cobrado', 'bs'), $this->col('saldo', 'Saldo', 'bs'),
            ],
            'filas' => $filas,
            'totales' => $this->sumar($filas, ['prendas', 'total', 'cobrado', 'saldo']) + ['cliente' => count($filas).' alquileres'],
        ];
    }

    private function confecciones(CarbonImmutable $desde, CarbonImmutable $hasta, array $f): array
    {
        $pedidos = Pedido::with(['cliente:id,name', 'vestimenta:id,nombre'])->withSum('pagos', 'monto')
            ->where('tipo', 'confeccion')->whereBetween('fecha_entrega', [$desde->toDateString(), $hasta->toDateString()])
            ->when(! empty($f['estado']), fn ($q) => $q->where('estado', $f['estado']))
            ->orderBy('fecha_entrega')->get();

        $filas = $pedidos->map(fn (Pedido $p) => [
            'cliente' => $p->cliente->name, 'grupo_nombre' => $p->nombre_grupo ?? '—', 'grupo' => $p->grupo === 'grande' ? 'Grande' : 'Pequeño',
            'modelo' => $p->vestimenta->nombre, 'prendas' => $p->cantidad, 'entrega' => $p->fecha_entrega->toDateString(),
            'estado' => $p->estado, 'unitario' => $p->precio_unitario, 'total' => $p->monto_total, 'cobrado' => $p->total_pagado,
            'saldo' => $p->estado === 'cancelado' ? 0 : $p->saldo,
        ])->all();

        return [
            'descripcion' => 'Pedidos de confección (nacen de una cotización aceptada), por fecha de entrega.',
            'columnas' => [
                $this->col('cliente', 'Cliente'), $this->col('grupo_nombre', 'Fraternidad / bloque'), $this->col('grupo', 'Grupo'), $this->col('modelo', 'Traje'),
                $this->col('prendas', 'Prendas', 'num'), $this->col('entrega', 'Entrega', 'fecha'), $this->col('estado', 'Estado', 'estado'),
                $this->col('unitario', 'Por prenda', 'bs'), $this->col('total', 'Total', 'bs'), $this->col('cobrado', 'Cobrado', 'bs'), $this->col('saldo', 'Saldo', 'bs'),
            ],
            'filas' => $filas,
            'totales' => ['cliente' => count($filas).' pedidos'] + $this->sumar($filas, ['prendas', 'total', 'cobrado', 'saldo']),
        ];
    }

    private function cotizaciones(CarbonImmutable $desde, CarbonImmutable $hasta): array
    {
        $lista = \App\Models\Cotizacion::with(['cliente:id,name', 'vestimenta:id,nombre'])->whereBetween('created_at', [$desde, $hasta])->latest()->get();
        $filas = $lista->map(fn ($c) => [
            'fecha' => $c->created_at->toIso8601String(), 'cliente' => $c->cliente->name, 'grupo_nombre' => $c->nombre_grupo ?? '—',
            'modelo' => $c->vestimenta->nombre, 'prendas' => $c->cantidad, 'estado' => \App\Models\Cotizacion::NOMBRES_ESTADO[$c->estado],
            'calculado' => $c->precio_calculado, 'ajuste' => $c->ajuste, 'unitario' => $c->precio_unitario, 'total' => $c->monto_total,
        ])->all();
        $aceptadas = $lista->where('estado', 'aceptada')->count();
        $respondidas = $lista->whereIn('estado', ['aceptada', 'rechazada'])->count();

        return [
            'descripcion' => 'Solicitudes de confección del periodo. Aceptadas: '.$aceptadas.' de '.$respondidas.' respondidas'
                .($respondidas ? ' ('.round($aceptadas / $respondidas * 100).' %)' : '').'.',
            'columnas' => [
                $this->col('fecha', 'Solicitada', 'fechahora'), $this->col('cliente', 'Cliente'), $this->col('grupo_nombre', 'Fraternidad / bloque'),
                $this->col('modelo', 'Traje'), $this->col('prendas', 'Prendas', 'num'), $this->col('estado', 'Estado'),
                $this->col('calculado', 'Calculado', 'bs'), $this->col('ajuste', 'Ajuste', 'bs'), $this->col('unitario', 'Por prenda', 'bs'), $this->col('total', 'Total', 'bs'),
            ],
            'filas' => $filas,
            'totales' => ['fecha' => count($filas).' cotizaciones'] + $this->sumar($filas, ['prendas', 'total']),
            'grafico' => ['etiqueta' => 'estado', 'valor' => null, 'titulo' => 'Cotizaciones por estado', 'agrupar' => true],
        ];
    }

    private function consultas(CarbonImmutable $desde, CarbonImmutable $hasta): array
    {
        $filas = \App\Models\Consulta::whereBetween('created_at', [$desde, $hasta])->latest()->get()->map(fn ($c) => [
            'fecha' => $c->created_at->toIso8601String(), 'nombre' => $c->nombre, 'email' => $c->email, 'telefono' => $c->telefono ?? '—',
            'asunto' => \App\Models\Consulta::ASUNTOS[$c->asunto] ?? $c->asunto, 'estado' => $c->estado === 'nueva' ? 'Nueva' : 'Atendida',
            'mensaje' => mb_strimwidth($c->mensaje, 0, 90, '…'),
        ])->all();

        return [
            'descripcion' => 'Mensajes recibidos desde el formulario de Contacto.',
            'columnas' => [
                $this->col('fecha', 'Fecha', 'fechahora'), $this->col('nombre', 'Nombre'), $this->col('email', 'Correo'), $this->col('telefono', 'Celular'),
                $this->col('asunto', 'Asunto'), $this->col('estado', 'Estado'), $this->col('mensaje', 'Mensaje'),
            ],
            'filas' => $filas,
            'totales' => ['fecha' => count($filas).' consultas'],
            'grafico' => ['etiqueta' => 'asunto', 'valor' => null, 'titulo' => 'Consultas por asunto', 'agrupar' => true],
        ];
    }

    private function prendasPendientes(): array
    {
        $pedidos = Pedido::with(['cliente:id,name', 'vestimenta:id,nombre'])->withSum('pagos', 'monto')
            ->where('tipo', 'confeccion')->where('grupo', 'grande')->whereIn('estado', ['pendiente', 'reservado', 'en_confeccion', 'listo'])
            ->orderBy('fecha_entrega')->get();
        $hoy = now()->startOfDay();

        $filas = $pedidos->map(fn (Pedido $p) => [
            'cliente' => $p->nombre_grupo ? "{$p->nombre_grupo} ({$p->cliente->name})" : $p->cliente->name, 'evento' => $p->evento ?? '—', 'modelo' => $p->vestimenta->nombre,
            'tallas' => collect($p->tallas)->map(fn ($n, $t) => "$t: $n")->implode(' · '), 'prendas' => $p->cantidad,
            'recojo' => $p->fecha_entrega->toDateString(), 'dias' => (int) $hoy->diffInDays($p->fecha_entrega, false),
            'estado' => $p->estado, 'saldo' => $p->saldo,
        ])->all();

        return [
            'descripcion' => 'Prendas que el taller todavía debe confeccionar y entregar a grupos grandes (fraternidades, bloques).',
            'columnas' => [
                $this->col('cliente', 'Grupo / cliente'), $this->col('evento', 'Evento'), $this->col('modelo', 'Traje'),
                $this->col('tallas', 'Tallas'), $this->col('prendas', 'Prendas', 'num'), $this->col('recojo', 'Entrega', 'fecha'),
                $this->col('dias', 'Días que faltan', 'dias'), $this->col('estado', 'Estado', 'estado'), $this->col('saldo', 'Saldo', 'bs'),
            ],
            'filas' => $filas,
            'totales' => $this->sumar($filas, ['prendas', 'saldo']) + ['cliente' => count($filas).' pedidos'],
            'grafico' => ['etiqueta' => 'modelo', 'valor' => 'prendas', 'titulo' => 'Prendas pendientes por modelo', 'agrupar' => true],
        ];
    }

    private function prendasAlquiladas(CarbonImmutable $desde, CarbonImmutable $hasta): array
    {
        $filas = DB::table('pedido_prendas')
            ->join('pedidos', 'pedidos.id', '=', 'pedido_prendas.pedido_id')
            ->join('prendas', 'prendas.id', '=', 'pedido_prendas.prenda_id')
            ->join('vestimentas', 'vestimentas.id', '=', 'prendas.vestimenta_id')
            ->join('users', 'users.id', '=', 'pedidos.user_id')
            ->where('pedidos.tipo', 'alquiler')->where('pedidos.grupo', 'pequeno')->where('pedidos.estado', '!=', 'cancelado')
            ->whereBetween('pedidos.fecha_entrega', [$desde->toDateString(), $hasta->toDateString()])
            ->orderBy('pedidos.fecha_entrega')->orderBy('prendas.codigo')
            ->get(['prendas.codigo', 'vestimentas.nombre as modelo', 'prendas.talla', 'pedido_prendas.salida', 'users.name as cliente',
                'pedidos.fecha_entrega', 'pedidos.fecha_devolucion', 'pedidos.estado', 'pedidos.devuelto_en', 'pedidos.precio_unitario'])
            ->map(fn ($r) => [
                'codigo' => $r->codigo, 'modelo' => $r->modelo, 'talla' => $r->talla, 'salida' => Prenda::nombreSalida((int) $r->salida),
                'cliente' => $r->cliente, 'recojo' => substr($r->fecha_entrega, 0, 10), 'devolucion' => substr($r->fecha_devolucion, 0, 10),
                'estado' => $r->estado, 'devuelta' => $r->devuelto_en, 'precio' => (float) $r->precio_unitario,
            ])->all();

        return [
            'descripcion' => 'Cada prenda que salió (o está apartada) en alquileres de grupos pequeños, por fecha de recojo.',
            'columnas' => [
                $this->col('codigo', 'Prenda'), $this->col('modelo', 'Modelo'), $this->col('talla', 'Talla'), $this->col('salida', 'Salida'),
                $this->col('cliente', 'Cliente'), $this->col('recojo', 'Recojo', 'fecha'), $this->col('devolucion', 'Devolución', 'fecha'),
                $this->col('estado', 'Estado del alquiler', 'estado'), $this->col('devuelta', 'Devuelta el', 'fechahora'), $this->col('precio', 'Alquiler', 'bs'),
            ],
            'filas' => $filas,
            'totales' => ['codigo' => count($filas).' prendas'] + $this->sumar($filas, ['precio']),
            'grafico' => ['etiqueta' => 'modelo', 'valor' => null, 'titulo' => 'Prendas alquiladas por traje', 'agrupar' => true],
        ];
    }

    private function reservas(CarbonImmutable $desde, CarbonImmutable $hasta): array
    {
        $adelantos = DB::table('pagos')->where('tipo', 'adelanto')->select('pedido_id', DB::raw('sum(monto) as adelanto'))->groupBy('pedido_id');
        $pedidos = Pedido::with(['cliente:id,name,telefono', 'vestimenta:id,nombre'])->withSum('pagos', 'monto')
            ->leftJoinSub($adelantos, 'a', 'a.pedido_id', '=', 'pedidos.id')
            ->whereNotNull('reservado_en')->whereBetween('reservado_en', [$desde, $hasta])
            ->orderByDesc('reservado_en')->get(['pedidos.*', 'a.adelanto']);

        $filas = $pedidos->map(fn (Pedido $p) => [
            'reservado' => $p->reservado_en->toIso8601String(), 'cliente' => $p->cliente->name, 'telefono' => $p->cliente->telefono,
            'grupo' => $p->grupo === 'grande' ? 'Grande' : 'Pequeño', 'modelo' => $p->vestimenta->nombre, 'prendas' => $p->cantidad,
            'tipo' => \App\Models\Pedido::TIPOS[$p->tipo], 'recojo' => $p->fecha_entrega->toDateString(), 'adelanto' => round((float) $p->adelanto, 2), 'total' => $p->monto_total,
            'saldo' => $p->estado === 'cancelado' ? 0 : $p->saldo, 'estado' => $p->estado,
        ])->all();

        return [
            'descripcion' => 'Pedidos reservados en el periodo y cuánto dejaron de adelanto (el '.round(config('folkcost.porcentaje_reserva') * 100).' % del total).',
            'columnas' => [
                $this->col('reservado', 'Reservado el', 'fechahora'), $this->col('cliente', 'Cliente'), $this->col('telefono', 'Celular'),
                $this->col('tipo', 'Servicio'), $this->col('grupo', 'Grupo'), $this->col('modelo', 'Traje'), $this->col('prendas', 'Prendas', 'num'),
                $this->col('recojo', 'Recojo / entrega', 'fecha'), $this->col('adelanto', 'Adelanto', 'bs'), $this->col('total', 'Total', 'bs'), $this->col('saldo', 'Saldo', 'bs'), $this->col('estado', 'Estado', 'estado'),
            ],
            'filas' => $filas,
            'totales' => ['reservado' => count($filas).' reservas'] + $this->sumar($filas, ['prendas', 'adelanto', 'total', 'saldo']),
        ];
    }

    private function cobros(CarbonImmutable $desde, CarbonImmutable $hasta, array $f): array
    {
        $pagos = Pago::with(['pedido:id,codigo,tipo,user_id,grupo,vestimenta_id', 'pedido.cliente:id,name', 'pedido.vestimenta:id,nombre', 'registradoPor:id,name'])
            ->whereBetween('fecha_pago', [$desde->toDateString(), $hasta->toDateString()])
            ->when(! empty($f['metodo']), fn ($q) => $q->where('metodo', $f['metodo']))
            ->when(! empty($f['tipo_pago']), fn ($q) => $q->where('tipo', $f['tipo_pago']))
            ->orderByDesc('fecha_pago')->orderByDesc('id')->get();

        $filas = $pagos->map(fn (Pago $p) => [
            'fecha' => $p->fecha_pago->toDateString(), 'cliente' => $p->pedido->cliente->name, 'flete' => \App\Models\Pedido::TIPOS[$p->pedido->tipo],
            'modelo' => $p->pedido->vestimenta->nombre, 'grupo' => $p->pedido->grupo === 'grande' ? 'Grande' : 'Pequeño',
            'tipo' => Pago::TIPOS[$p->tipo] ?? $p->tipo, 'metodo' => ['efectivo' => 'Efectivo', 'transferencia' => 'Transferencia', 'qr' => 'QR'][$p->metodo] ?? $p->metodo, 'referencia' => $p->referencia ?? '—',
            'monto' => (float) $p->monto, 'registro' => $p->registradoPor?->name ?? '—',
        ])->all();

        $adelantos = round($pagos->where('tipo', 'adelanto')->sum('monto'), 2);

        return [
            'descripcion' => 'Todos los cobros del periodo: adelantos de reserva y pagos de saldo. Adelantos: Bs '.number_format($adelantos, 2, ',', '.')
                .' · Saldos y otros: Bs '.number_format($pagos->sum('monto') - $adelantos, 2, ',', '.').'.',
            'columnas' => [
                $this->col('fecha', 'Fecha', 'fecha'), $this->col('cliente', 'Cliente'), $this->col('flete', 'Servicio'), $this->col('modelo', 'Traje'),
                $this->col('grupo', 'Grupo'), $this->col('tipo', 'Tipo'), $this->col('metodo', 'Método'), $this->col('referencia', 'Comprobante'),
                $this->col('monto', 'Monto', 'bs'), $this->col('registro', 'Registró'),
            ],
            'filas' => $filas,
            'totales' => ['fecha' => count($filas).' cobros'] + $this->sumar($filas, ['monto']),
            'grafico' => ['etiqueta' => 'tipo', 'valor' => 'monto', 'titulo' => 'Cobrado por tipo', 'agrupar' => true, 'formato' => 'bs'],
        ];
    }

    private function clientes(CarbonImmutable $desde, CarbonImmutable $hasta): array
    {
        $ingresos = DB::table('accesos')->where('resultado', 'exitoso')->whereBetween('ingreso_en', [$desde, $hasta])
            ->select('user_id', DB::raw('count(*) as ingresos'))->groupBy('user_id');
        $ultimo = DB::table('accesos')->where('resultado', 'exitoso')->select('user_id', DB::raw('max(ingreso_en) as ultimo'))->groupBy('user_id');
        $enLinea = DB::table('accesos')->where('resultado', 'exitoso')->whereNull('salida_en')
            ->where('ultima_actividad_en', '>=', now()->subMinutes(Acceso::MINUTOS_INACTIVIDAD))->pluck('ultima_actividad_en', 'user_id');

        $filas = DB::table('users')->where('rol', 'cliente')
            ->leftJoinSub($ingresos, 'i', 'i.user_id', '=', 'users.id')
            ->leftJoinSub($ultimo, 'u', 'u.user_id', '=', 'users.id')
            ->orderByDesc('users.created_at')
            ->get(['users.id', 'users.name', 'users.email', 'users.telefono', 'users.activo', 'users.created_at', 'i.ingresos', 'u.ultimo'])
            ->map(function ($r) use ($enLinea, $desde, $hasta) {
                $activo = $enLinea[$r->id] ?? null;
                $estado = ! $r->activo ? 'Cuenta desactivada' : ($activo && Carbon::parse($activo)->gte(now()->subMinutes(5)) ? 'En línea' : ($activo ? 'Inactivo' : 'Desconectado'));

                return [
                    'cliente' => $r->name, 'email' => $r->email, 'telefono' => $r->telefono,
                    'registrado' => Carbon::parse($r->created_at)->toIso8601String(),
                    'nuevo' => Carbon::parse($r->created_at)->between($desde, $hasta) ? 'Sí' : 'No',
                    'ingresos' => (int) $r->ingresos, 'ultimo' => $r->ultimo ? Carbon::parse($r->ultimo)->toIso8601String() : null,
                    'en_linea' => $estado,
                ];
            })->all();

        return [
            'descripcion' => 'Quiénes se registraron, cuántas veces iniciaron sesión en el periodo, su último ingreso y si están en línea ahora.',
            'columnas' => [
                $this->col('cliente', 'Cliente'), $this->col('email', 'Correo'), $this->col('telefono', 'Celular'), $this->col('registrado', 'Se registró', 'fechahora'),
                $this->col('nuevo', 'Nuevo en el periodo'), $this->col('ingresos', 'Inicios de sesión', 'num'), $this->col('ultimo', 'Último ingreso', 'fechahora'),
                $this->col('en_linea', 'Ahora', 'conexion'),
            ],
            'filas' => $filas,
            'totales' => ['cliente' => count($filas).' clientes', 'nuevo' => collect($filas)->where('nuevo', 'Sí')->count().' nuevos',
                'en_linea' => collect($filas)->where('en_linea', 'En línea')->count().' en línea'] + $this->sumar($filas, ['ingresos']),
        ];
    }

    private function contrasenas(CarbonImmutable $desde, CarbonImmutable $hasta): array
    {
        $cambios = DB::table('cambios_contrasena')->join('users', 'users.id', '=', 'cambios_contrasena.user_id')
            ->whereBetween('cambiado_en', [$desde, $hasta])->orderByDesc('cambiado_en')
            ->get(['cambios_contrasena.*', 'users.name', 'users.email', 'users.rol']);

        $filas = $cambios->map(function ($c) {
            $despues = DB::table('accesos')->where('user_id', $c->user_id)->where('resultado', 'exitoso')
                ->where('ingreso_en', '>=', $c->cambiado_en)->orderBy('ingreso_en')->value('ingreso_en');
            $ultimo = DB::table('accesos')->where('user_id', $c->user_id)->where('resultado', 'exitoso')->max('ingreso_en');

            return [
                'usuario' => $c->name, 'email' => $c->email, 'rol' => $c->rol === 'admin' ? 'Administrador' : 'Cliente',
                'metodo' => $c->metodo === 'perfil' ? 'Desde Mi cuenta' : 'Recuperación por correo',
                'cambiado' => Carbon::parse($c->cambiado_en)->toIso8601String(),
                'ingreso_despues' => $despues ? Carbon::parse($despues)->toIso8601String() : null,
                'ultimo' => $ultimo ? Carbon::parse($ultimo)->toIso8601String() : null,
                'navegador' => $c->navegador ?? '—',
            ];
        })->all();

        return [
            'descripcion' => 'Quién cambió su contraseña, cómo, a qué hora, y cuándo volvió a ingresar al sistema.',
            'columnas' => [
                $this->col('usuario', 'Usuario'), $this->col('email', 'Correo'), $this->col('rol', 'Rol'), $this->col('metodo', 'Cómo'),
                $this->col('cambiado', 'Cambiada el', 'fechahora'), $this->col('ingreso_despues', 'Volvió a ingresar', 'fechahora'),
                $this->col('ultimo', 'Último ingreso', 'fechahora'), $this->col('navegador', 'Navegador'),
            ],
            'filas' => $filas,
            'totales' => ['usuario' => count($filas).' cambios'],
        ];
    }

    private function pedidosPeriodo(CarbonImmutable $desde, CarbonImmutable $hasta, string $agrupar): array
    {
        $filas = $this->fletesPorPeriodo($agrupar, Carbon::parse($desde));
        $filas = array_values(array_filter($filas, fn ($f) => $f['periodo'] <= $hasta->toDateString()));
        $filas = array_map(fn ($f) => $f + ['total' => $f['alquiler'] + $f['confeccion']], $filas);

        return [
            'descripcion' => 'Pedidos de alquiler y confección (sin cancelados) por '.['dia' => 'día', 'semana' => 'semana', 'mes' => 'mes'][$agrupar].'.',
            'columnas' => [
                $this->col('periodo', ['dia' => 'Día', 'semana' => 'Semana del', 'mes' => 'Mes'][$agrupar], $agrupar === 'mes' ? 'mes' : 'fecha'),
                $this->col('alquiler', 'Alquileres', 'num'), $this->col('confeccion', 'Confecciones', 'num'),
                $this->col('grande', 'Grupos grandes', 'num'), $this->col('pequeno', 'Grupos pequeños', 'num'), $this->col('total', 'Pedidos', 'num'),
                $this->col('prendas', 'Prendas', 'num'), $this->col('monto', 'Monto', 'bs'),
            ],
            'filas' => $filas,
            'totales' => ['periodo' => 'Total'] + $this->sumar($filas, ['alquiler', 'confeccion', 'grande', 'pequeno', 'total', 'prendas', 'monto']),
            'grafico' => ['etiqueta' => 'periodo', 'valor' => 'total', 'titulo' => 'Pedidos por periodo', 'agrupar' => false],
        ];
    }

    private function materiales(CarbonImmutable $desde, CarbonImmutable $hasta): array
    {
        $filas = DB::table('pedidos')->where('pedidos.tipo', 'confeccion')
            ->whereIn('pedidos.estado', ['en_confeccion', 'listo', 'entregado', 'devuelto'])
            ->whereBetween('pedidos.created_at', [$desde, $hasta])
            ->join('pedido_detalles', 'pedido_detalles.pedido_id', '=', 'pedidos.id')
            ->join('materiales', 'materiales.id', '=', 'pedido_detalles.material_id')
            ->groupBy('materiales.id', 'materiales.nombre', 'materiales.categoria', 'materiales.unidad')
            ->select('materiales.nombre as material', 'materiales.categoria', 'materiales.unidad')
            ->selectRaw('sum(pedido_detalles.cantidad * pedidos.cantidad) as cantidad, sum(pedido_detalles.subtotal * pedidos.cantidad) as costo')
            ->orderByDesc('costo')->get()
            ->map(fn ($r) => ['material' => $r->material, 'categoria' => $r->categoria, 'unidad' => $r->unidad, 'cantidad' => round((float) $r->cantidad, 2), 'costo' => round((float) $r->costo, 2)])
            ->all();

        return [
            'descripcion' => 'Materiales que consumieron los pedidos de confección.',
            'columnas' => [$this->col('material', 'Material'), $this->col('categoria', 'Categoría'), $this->col('unidad', 'Unidad'),
                $this->col('cantidad', 'Cantidad usada', 'num'), $this->col('costo', 'Costo', 'bs')],
            'filas' => $filas,
            'totales' => ['material' => count($filas).' materiales'] + $this->sumar($filas, ['costo']),
            'grafico' => ['etiqueta' => 'material', 'valor' => 'costo', 'titulo' => 'Costo por material', 'agrupar' => false, 'formato' => 'bs'],
        ];
    }

    private function stockBajo(): array
    {
        $filas = DB::table('materiales')->where('activo', true)->whereColumn('stock', '<=', 'stock_minimo')
            ->orderBy('categoria')->orderBy('nombre')->get()
            ->map(fn ($m) => ['material' => $m->nombre, 'categoria' => $m->categoria, 'unidad' => $m->unidad, 'stock' => (float) $m->stock, 'stock_minimo' => (float) $m->stock_minimo])->all();

        return [
            'descripcion' => 'Materiales que llegaron a su stock mínimo: hay que comprar antes de la próxima confección.',
            'columnas' => [$this->col('material', 'Material'), $this->col('categoria', 'Categoría'), $this->col('unidad', 'Unidad'),
                $this->col('stock', 'Stock', 'num'), $this->col('stock_minimo', 'Stock mínimo', 'num')],
            'filas' => $filas,
            'totales' => ['material' => count($filas).' materiales'],
        ];
    }

    /** Por tienda afiliada (y el taller propio): alquileres, prendas, monto, comisión y lo que le corresponde a la tienda. */
    private function tiendas(CarbonImmutable $desde, CarbonImmutable $hasta): array
    {
        $porTienda = DB::table('pedidos')->where('pedidos.estado', '!=', 'cancelado')
            ->whereBetween('pedidos.created_at', [$desde, $hasta])
            ->selectRaw('pedidos.tienda_id, count(*) as alquileres, sum(pedidos.cantidad) as prendas, sum(pedidos.monto_total) as monto, sum(pedidos.comision) as comision')
            ->groupBy('pedidos.tienda_id')->get()->keyBy(fn ($r) => $r->tienda_id ?? 0);

        $tiendas = DB::table('tiendas')->orderBy('nombre')->get();
        $filas = [];
        foreach ($tiendas as $t) {
            $x = $porTienda[$t->id] ?? null;
            $monto = (float) ($x->monto ?? 0);
            $comision = (float) ($x->comision ?? 0);
            $filas[] = ['tienda' => $t->nombre, 'telefono' => $t->telefono, 'direccion' => $t->direccion,
                'porcentaje' => round($t->comision * 100, 1).' %', 'estado' => $t->activo ? 'Activa' : 'Inactiva',
                'alquileres' => (int) ($x->alquileres ?? 0), 'prendas' => (int) ($x->prendas ?? 0),
                'monto' => $monto, 'comision' => $comision, 'para_tienda' => round($monto - $comision, 2)];
        }
        $propio = $porTienda[0] ?? null;
        $filas[] = ['tienda' => 'Taller Folk Cost (propio)', 'telefono' => '—', 'direccion' => '—', 'porcentaje' => '—', 'estado' => 'Propio',
            'alquileres' => (int) ($propio->alquileres ?? 0), 'prendas' => (int) ($propio->prendas ?? 0),
            'monto' => (float) ($propio->monto ?? 0), 'comision' => 0.0, 'para_tienda' => 0.0];

        return [
            'descripcion' => 'Pedidos por tienda afiliada en el periodo (sin cancelados): monto total, comisión de Folk Cost y lo que le corresponde a cada tienda.',
            'columnas' => [$this->col('tienda', 'Tienda'), $this->col('telefono', 'Celular'), $this->col('estado', 'Estado'), $this->col('porcentaje', 'Comisión'),
                $this->col('alquileres', 'Pedidos', 'num'), $this->col('prendas', 'Prendas', 'num'), $this->col('monto', 'Monto', 'bs'),
                $this->col('comision', 'Comisión Folk Cost', 'bs'), $this->col('para_tienda', 'Para la tienda', 'bs')],
            'filas' => $filas,
            'totales' => ['tienda' => count($tiendas).' tiendas afiliadas'] + $this->sumar($filas, ['alquileres', 'prendas', 'monto', 'comision', 'para_tienda']),
            'grafico' => ['etiqueta' => 'tienda', 'valor' => 'monto', 'titulo' => 'Monto por tienda', 'agrupar' => false, 'formato' => 'bs'],
        ];
    }

    /** Ranking de trajes por cantidad de alquileres en el periodo. */
    private function masAlquilados(CarbonImmutable $desde, CarbonImmutable $hasta): array
    {
        $filas = DB::table('pedidos')->where('pedidos.tipo', 'alquiler')->where('pedidos.estado', '!=', 'cancelado')
            ->whereBetween('pedidos.created_at', [$desde, $hasta])
            ->join('vestimentas', 'vestimentas.id', '=', 'pedidos.vestimenta_id')
            ->join('danzas', 'danzas.id', '=', 'vestimentas.danza_id')
            ->leftJoin('tiendas', 'tiendas.id', '=', 'vestimentas.tienda_id')
            ->groupBy('vestimentas.id', 'vestimentas.nombre', 'vestimentas.tipo', 'danzas.nombre', 'tiendas.nombre')
            ->select('vestimentas.nombre as traje', 'vestimentas.tipo as categoria', 'danzas.nombre as danza', 'tiendas.nombre as tienda')
            ->selectRaw('count(*) as veces, sum(pedidos.cantidad) as prendas, sum(pedidos.monto_total) as monto')
            ->orderByDesc('veces')->orderByDesc('prendas')->get()
            ->values()
            ->map(fn ($r, $i) => ['puesto' => $i + 1, 'traje' => $r->traje, 'danza' => $r->danza, 'categoria' => $r->categoria === 'Unisex' ? 'Ambos' : $r->categoria,
                'tienda' => $r->tienda ?? 'Folk Cost', 'veces' => (int) $r->veces, 'prendas' => (int) $r->prendas, 'monto' => (float) $r->monto])
            ->all();

        return [
            'descripcion' => 'Trajes ordenados por cuántas veces se alquilaron en el periodo (sin cancelados).',
            'columnas' => [$this->col('puesto', '#', 'num'), $this->col('traje', 'Traje'), $this->col('danza', 'Danza'), $this->col('categoria', 'Categoría'),
                $this->col('tienda', 'Tienda'), $this->col('veces', 'Veces alquilado', 'num'), $this->col('prendas', 'Prendas', 'num'), $this->col('monto', 'Monto', 'bs')],
            'filas' => $filas,
            'totales' => ['traje' => count($filas).' trajes'] + $this->sumar($filas, ['veces', 'prendas', 'monto']),
            'grafico' => ['etiqueta' => 'traje', 'valor' => 'veces', 'titulo' => 'Veces alquilado', 'agrupar' => false, 'formato' => 'num'],
        ];
    }

    // ================================================================ Ayudas

    private function col(string $clave, string $titulo, string $formato = 'texto'): array
    {
        return compact('clave', 'titulo', 'formato');
    }

    private function sumar(array $filas, array $claves): array
    {
        return collect($claves)->mapWithKeys(fn ($c) => [$c => round(array_sum(array_column($filas, $c)), 2)])->all();
    }

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable, 2: string} */
    private function rango(array $f): array
    {
        $agrupar = $f['agrupar'] ?? 'semana';
        $hasta = CarbonImmutable::parse($f['hasta'] ?? now()->addMonth())->endOfDay();
        $desde = CarbonImmutable::parse($f['desde'] ?? now()->subMonths(3))->startOfDay();

        return [$desde, $hasta, $agrupar];
    }

    public function periodoSql(string $columna, string $agrupar): string
    {
        if (DB::connection()->getDriverName() === 'pgsql') {
            $unidad = ['dia' => 'day', 'semana' => 'week', 'mes' => 'month'][$agrupar];

            return "to_char(date_trunc('{$unidad}', {$columna}::timestamp), 'YYYY-MM-DD')";
        }

        return match ($agrupar) {
            'dia' => "strftime('%Y-%m-%d', {$columna})",
            'semana' => "date({$columna}, '-' || ((cast(strftime('%w', {$columna}) as integer) + 6) % 7) || ' days')",
            'mes' => "strftime('%Y-%m-01', {$columna})",
        };
    }

    /** Devuelve una fila por cada periodo del rango (con ceros donde no hubo datos). */
    private function rellenar(CarbonImmutable $desde, CarbonImmutable $hasta, string $agrupar, callable $fila): array
    {
        $cursor = match ($agrupar) {
            'dia' => $desde,
            'semana' => $desde->startOfWeek(),
            'mes' => $desde->startOfMonth(),
        };

        $filas = [];
        while ($cursor <= $hasta) {
            $filas[] = $fila($cursor->format('Y-m-d'));
            $cursor = match ($agrupar) {
                'dia' => $cursor->addDay(),
                'semana' => $cursor->addWeek(),
                'mes' => $cursor->addMonth(),
            };
        }

        return $filas;
    }
}
