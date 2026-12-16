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
}
