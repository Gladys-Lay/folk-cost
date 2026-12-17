<?php

namespace App\Http\Controllers\Api;

use App\Support\Hoy;
use App\Http\Controllers\Controller;
use App\Models\Danza;
use App\Models\Material;
use App\Models\Prenda;
use App\Models\Vestimenta;
use App\Services\Cotizador;
use App\Services\PedidoService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Rutas públicas: lo que ve cualquier visitante. */
class CatalogoController extends Controller
{
    public function __construct(private Cotizador $cotizador, private PedidoService $pedidos) {}

    public function danzas(): JsonResponse
    {
        return response()->json(
            Danza::withCount(['vestimentas' => fn ($q) => $q->activas()])->orderBy('nombre')->get()
        );
    }

    /** Categorías (Mujer, Hombre, Niño, Unisex) con cuántos trajes tiene cada una. */
    public function categorias(): JsonResponse
    {
        $conteo = Vestimenta::activas()->selectRaw('tipo, count(*) as total')->groupBy('tipo')->pluck('total', 'tipo');

        return response()->json(collect(Vestimenta::TIPOS)->map(fn ($t) => ['tipo' => $t, 'total' => (int) ($conteo[$t] ?? 0)]));
    }

    /**
     * Trajes con prendas disponibles para alquilar (los que están todos reservados no se muestran;
     * vuelven a aparecer cuando se devuelven, con su nueva salida).
     * ?todos=1 lista todos (para pedir confección) · ?destacados=1 novedades para la página principal.
     */
    public function vestimentas(Request $request): JsonResponse
    {
        $request->validate([
            'danza_id' => ['nullable', 'integer'],
            'tipo' => ['nullable', Rule::in(Vestimenta::TIPOS)],
            'orden' => ['nullable', Rule::in(['nombre', 'precio_asc', 'precio_desc', 'populares'])],
            'ofertas' => ['nullable', 'boolean'],
            'todos' => ['nullable', 'boolean'],
            'destacados' => ['nullable', 'boolean'],
            'q' => ['nullable', 'string', 'max:60'],
            'talla' => ['nullable', Rule::in([...Vestimenta::TALLAS_ADULTO, ...Vestimenta::TALLAS_NINO])],
        ]);
        $buscar = mb_strtolower(trim((string) $request->q));

        $vestimentas = Vestimenta::activas()
            ->with(['danza:id,nombre'])
            ->withCount(['pedidos as veces_alquilado' => fn ($q) => $q->where('tipo', 'alquiler')->where('estado', '!=', 'cancelado')])
            ->whereHas('materiales')
            // Filtro por talla: trajes con al menos una prenda disponible de esa talla
            ->when($request->talla, fn ($q, $t) => $q->whereHas('prendas', fn ($p) => $p->where('talla', $t)->where('estado', 'disponible')))
            ->when($request->boolean('ofertas'), fn ($q) => $q->where('oferta', '>', 0)
                ->where(fn ($w) => $w->whereNull('oferta_hasta')->orWhereDate('oferta_hasta', '>=', Hoy::fecha())))
            ->when($request->danza_id, fn ($q, $id) => $q->where('danza_id', $id))
            ->when($request->tipo, fn ($q, $t) => $q->where('tipo', $t))
            // Buscador: por nombre del traje o de la danza
            ->when($buscar !== '', fn ($q) => $q->where(fn ($w) => $w->whereRaw('lower(nombre) like ?', ["%{$buscar}%"])
                ->orWhereHas('danza', fn ($d) => $d->whereRaw('lower(nombre) like ?', ["%{$buscar}%"]))))
            ->when($request->boolean('destacados'), fn ($q) => $q->orderByDesc('destacado')->orderByDesc('created_at'))
            ->orderBy('nombre')
            ->get();

        $disponibilidad = self::disponibilidad($vestimentas->pluck('id')->all());

        $lista = $vestimentas->map(function (Vestimenta $v) use ($disponibilidad) {
            $salidas = self::salidasDe($v, $disponibilidad[$v->id] ?? []);
            $conStock = array_filter($salidas, fn ($s) => $s['disponibles'] > 0);

            return $v->toArray() + [
                // «Novedad» solo para trajes agregados al catálogo en los últimos 30 días
                'novedad' => (bool) $v->created_at?->gt(now()->subDays(Vestimenta::DIAS_NOVEDAD)),
                'salidas' => $salidas,
                'disponibles' => array_sum(array_column($salidas, 'disponibles')),
                'precio_desde' => $conStock ? min(array_column($conStock, 'precio')) : self::conOferta($v, $v->precio_salida_3),
            ];
        });

        if (! $request->boolean('todos') && ! $request->boolean('destacados')) {
            $lista = $lista->filter(fn ($v) => $v['disponibles'] > 0)->values();
        }

        $lista = match ($request->orden) {
            'precio_asc' => $lista->sortBy('precio_desde')->values(),
            'precio_desc' => $lista->sortByDesc('precio_desde')->values(),
            'populares' => $lista->sortByDesc('veces_alquilado')->values(),
            default => $lista,
        };

        return response()->json($lista);
    }

    /** [vestimenta_id => [salida => [talla => cantidad]]] de prendas disponibles. */
    private static function disponibilidad(array $ids): array
    {
        $filas = Prenda::whereIn('vestimenta_id', $ids)->where('estado', 'disponible')
            ->selectRaw('vestimenta_id, talla, CASE WHEN salidas >= 2 THEN 3 ELSE salidas + 1 END as salida, count(*) as total')
            ->groupBy('vestimenta_id', 'talla', DB::raw('CASE WHEN salidas >= 2 THEN 3 ELSE salidas + 1 END'))
            ->get();

        $r = [];
        foreach ($filas as $f) {
            $r[$f->vestimenta_id][(int) $f->salida][$f->talla] = (int) $f->total;
        }

        return $r;
    }

    private static function salidasDe(Vestimenta $v, array $porSalida): array
    {
        return array_map(fn ($n) => [
            'salida' => $n,
            'nombre' => [1 => '1ra salida (estreno)', 2 => '2da salida', 3 => '3ra salida o más'][$n],
            'precio_lista' => (int) round($v->precioSalida($n)),
            'precio' => self::conOferta($v, $v->precioSalida($n)),
            'tallas' => collect($v->tallas)->mapWithKeys(fn ($t) => [$t => $porSalida[$n][$t] ?? 0])->all(),
            'disponibles' => array_sum($porSalida[$n] ?? []),
        ], [1, 2, 3]);
    }

    /** Precio con la oferta vigente, en bolivianos enteros. */
    private static function conOferta(Vestimenta $v, float $precio): int
    {
        return (int) round(round($precio) * (100 - $v->oferta_vigente) / 100);
    }

    /** Detalle: disponibilidad por salida y talla, y los materiales que se pueden cambiar al personalizar. */
    public function vestimenta(Vestimenta $vestimenta): JsonResponse
    {
        abort_unless($vestimenta->activo, 404);
        $vestimenta->load(['danza', 'materiales', 'fotos']);

        $categorias = $vestimenta->materiales->filter(fn ($m) => $m->pivot->personalizable)->pluck('categoria')->unique();
        $opciones = Material::activos()->whereIn('categoria', $categorias)->orderBy('precio_unitario')
            ->get(['id', 'nombre', 'categoria', 'unidad', 'precio_unitario', 'colores'])
            ->each(fn ($o) => $o->colores = $o->categoria === 'Tela' ? \App\Services\Cotizador::coloresDe($o->colores) : [])->groupBy('categoria');

        $componentes = $vestimenta->materiales->map(fn ($m) => [
            'receta_id' => $m->pivot->id,
            'componente' => $m->pivot->componente,
            'cantidad' => (float) $m->pivot->cantidad,
            'personalizable' => (bool) $m->pivot->personalizable,
            'material' => ['id' => $m->id, 'nombre' => $m->nombre, 'categoria' => $m->categoria, 'unidad' => $m->unidad, 'precio_unitario' => $m->precio_unitario,
                'colores' => $m->categoria === 'Tela' ? \App\Services\Cotizador::coloresDe($m->colores) : []],
            'opciones' => $m->pivot->personalizable ? ($opciones[$m->categoria] ?? collect())->values() : [],
        ])->values();

        $datos = $vestimenta->toArray();
        unset($datos['materiales']);
        $salidas = self::salidasDe($vestimenta, self::disponibilidad([$vestimenta->id])[$vestimenta->id] ?? []);

        return response()->json([
            'vestimenta' => $datos,
            'salidas' => $salidas,
            'disponibles' => array_sum(array_column($salidas, 'disponibles')),
            'componentes' => $componentes,
            'tonos' => config('folkcost.tonos'),
            'reglas' => [
                'grupo_grande_desde' => config('folkcost.grupo_grande_desde'),
                'recargo_grupo_pequeno' => config('folkcost.recargo_grupo_pequeno'),
                'porcentaje_reserva' => config('folkcost.porcentaje_reserva'),
                'porcentaje_adelanto_confeccion' => config('folkcost.porcentaje_adelanto_confeccion'),
                'recargo_tallas' => (object) ($vestimenta->recargo_tallas ?? []),
                'dias_max_flete' => config('folkcost.dias_max_flete'),
                'tallas' => $vestimenta->tallas,
                'margen_confeccion' => config('folkcost.margen_confeccion'),
            ],
        ]);
    }

    /** POST /api/catalogo/cotizar — precio de un alquiler (no guarda nada). */
    public function cotizar(Request $request): JsonResponse
    {
        $datos = $request->validate([
            'vestimenta_id' => ['required', 'integer', Rule::exists('vestimentas', 'id')->where('activo', true)],
            'cantidad' => ['required_without:tallas', 'integer', 'min:1', 'max:2000'],
            'tallas' => ['nullable', 'array'],
            'tallas.*' => ['integer', 'min:0', 'max:500'],
            'salida' => ['nullable', 'integer', 'between:1,3'],
        ], ['vestimenta_id.exists' => 'Este traje no está disponible.', 'tallas.*.integer' => 'Las cantidades deben ser números enteros.']);
        $v = Vestimenta::findOrFail($datos['vestimenta_id']);
        $tallas = isset($datos['tallas']) ? $this->pedidos->tallas($v, $datos['tallas']) : (int) $datos['cantidad'];

        return response()->json($this->cotizador->alquiler($v, $tallas, (int) ($datos['salida'] ?? 1)));
    }

    /** POST /api/catalogo/cotizar-confeccion — precio estimado de una confección (el taller lo confirma en la cotización). */
    public function cotizarConfeccion(Request $request): JsonResponse
    {
        $datos = $request->validate([
            'vestimenta_id' => ['required', 'integer', Rule::exists('vestimentas', 'id')->where('activo', true)],
            'cantidad' => ['required', 'integer', 'min:1', 'max:2000'],
            'elecciones' => ['nullable', 'array'],
            'elecciones.*' => ['integer'],
        ], ['vestimenta_id.exists' => 'Este traje no está disponible.']);

        return response()->json($this->cotizador->confeccion(Vestimenta::findOrFail($datos['vestimenta_id']), (int) $datos['cantidad'], $datos['elecciones'] ?? []));
    }

    /** GET /api/configuracion — datos públicos del negocio (WhatsApp, redes, dirección, reglas). */
    public function configuracion(): JsonResponse
    {
        return response()->json(\App\Models\Configuracion::publicos());
    }
}
