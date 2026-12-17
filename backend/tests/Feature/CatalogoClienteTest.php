<?php

namespace Tests\Feature;

use App\Models\Evento;
use App\Models\User;
use App\Models\Vestimenta;
use Database\Seeders\CatalogoSeeder;
use Database\Seeders\NegocioSeeder;
use Database\Seeders\UsuarioSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/** Parte del cliente: buscador del catálogo, etiqueta «Novedad» y evento elegido de la lista o escrito. */
class CatalogoClienteTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->seed([UsuarioSeeder::class, CatalogoSeeder::class, NegocioSeeder::class]);
    }

    public function test_buscador_por_nombre_del_traje_o_de_la_danza(): void
    {
        $nombres = collect($this->getJson('/api/catalogo/vestimentas?q=CAPORAL')->assertOk()->json())->pluck('nombre');
        $this->assertNotEmpty($nombres);
        $this->assertTrue($nombres->every(fn ($n) => str_contains(mb_strtolower($n), 'caporal')));

        $this->getJson('/api/catalogo/vestimentas?q=zzznoexiste')->assertOk()->assertJsonCount(0);
    }

    public function test_novedad_solo_para_trajes_de_los_ultimos_30_dias(): void
    {
        $lista = collect($this->getJson('/api/catalogo/vestimentas?todos=1')->assertOk()->json());
        $nuevos = $lista->where('novedad', true)->pluck('nombre')->sort()->values()->all();
        $this->assertSame(['Traje de China Supay', 'Traje de Kullawada (mujer)'], $nuevos);

        // Un traje destacado pero antiguo no es «Novedad»
        $this->assertFalse($lista->firstWhere('nombre', 'Traje de Caporal')['novedad']);

        Vestimenta::where('nombre', 'Traje de Caporal')->first()->forceFill(['created_at' => now()->subDays(2)])->saveQuietly();
        $this->assertTrue(collect($this->getJson('/api/catalogo/vestimentas?todos=1')->json())->firstWhere('nombre', 'Traje de Caporal')['novedad']);
    }

    public function test_cotizacion_con_evento_de_la_lista_o_escrito(): void
    {
        $cliente = User::where('email', 'cliente@folkcost.test')->first();
        $traje = Vestimenta::where('nombre', 'Traje de Caporal')->first();
        $evento = Evento::where('activo', true)->first() ?? Evento::create(['nombre' => 'Entrada de prueba', 'fecha_inicio' => now()->addMonths(2)->toDateString(), 'ciudad' => 'La Paz', 'activo' => true]);
        $base = ['vestimenta_id' => $traje->id, 'tallas' => ['M' => 24], 'fecha_requerida' => now()->addDays(60)->toDateString()];

        $conLista = $this->actingAs($cliente)->postJson('/api/mis-pedidos/cotizaciones', $base + ['evento_id' => $evento->id])->assertCreated()->json('cotizacion');
        $this->assertSame($evento->id, $conLista['evento_id']);
        $this->assertNull($conLista['otro_evento']);

        $escrito = $this->actingAs($cliente)->postJson('/api/mis-pedidos/cotizaciones', $base + ['evento' => 'Aniversario del colegio'])->assertCreated()->json('cotizacion');
        $this->assertNull($escrito['evento_id']);
        $this->assertSame('Aniversario del colegio', $escrito['otro_evento']);
    }

    public function test_filtro_por_talla_y_enlace_de_pago_inexistente(): void
    {
        // Solo aparecen trajes con alguna prenda disponible de esa talla
        $ids = collect($this->getJson('/api/catalogo/vestimentas?talla=XL')->assertOk()->json())->pluck('id');
        $this->assertNotEmpty($ids);
        foreach ($ids as $id) {
            $this->assertTrue(\App\Models\Prenda::where('vestimenta_id', $id)->where('talla', 'XL')->where('estado', 'disponible')->exists());
        }
        $this->getJson('/api/catalogo/vestimentas?talla=XXL')->assertUnprocessable();

        // Un enlace de pago que no existe responde «No encontrado» (404) con la página de QR no válido
        $this->get('/pago/NOEXISTE1234')->assertNotFound()->assertSee('Enlace no válido');
    }

    public function test_de_noche_en_bolivia_la_fecha_es_la_de_la_paz_no_la_del_servidor(): void
    {
        // 16/12 a las 23:30 en La Paz = 17/12 a las 03:30 en UTC
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-17 03:30:00', 'UTC'));
        $this->assertSame('2026-12-16', \App\Support\Hoy::fecha());

        // El cliente puede pedir el recojo para «mañana» (17/12), que en UTC ya sería «hoy»
        $cliente = User::where('email', 'cliente@folkcost.test')->first();
        $v = Vestimenta::where('nombre', 'Traje de Caporal')->first();
        $talla = \App\Models\Prenda::where('vestimenta_id', $v->id)->where('estado', 'disponible')->value('talla');
        $salidas = (int) \App\Models\Prenda::where('vestimenta_id', $v->id)->where('talla', $talla)->where('estado', 'disponible')->value('salidas');
        $this->actingAs($cliente, 'sanctum')->postJson('/api/mis-pedidos', [
            'vestimenta_id' => $v->id, 'salida' => min($salidas + 1, 3), 'tallas' => [$talla => 1],
            'fecha_entrega' => '2026-12-17', 'fecha_devolucion' => '2026-12-18', 'acepta_terminos' => true,
        ])->assertCreated();
    }
}
