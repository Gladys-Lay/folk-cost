<?php

namespace Tests\Feature;

use App\Models\Danza;
use App\Models\Material;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AdministracionTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        $this->seed(DatabaseSeeder::class);
        $this->admin = User::where('rol', 'admin')->first();
    }

    public function test_vestimenta_con_foto_y_receta(): void
    {
        Storage::fake('public');
        $tela = Material::where('nombre', 'Pana')->first();

        $this->actingAs($this->admin, 'sanctum')->post('/api/admin/vestimentas', [
            'danza_id' => Danza::first()->id, 'nombre' => 'X', 'tipo' => 'Otro', 'complejidad' => 'media',
            'costo_mano_obra' => -1, 'dias_confeccion' => 0, 'receta' => '[]',
            'precio_salida_1' => 50, 'precio_salida_2' => 60, 'precio_salida_3' => 0,
        ], ['Accept' => 'application/json'])->assertUnprocessable()
            ->assertJsonValidationErrors(['nombre', 'tipo', 'costo_mano_obra', 'dias_confeccion', 'receta', 'precio_salida_2', 'precio_salida_3']);

        $id = $this->actingAs($this->admin, 'sanctum')->post('/api/admin/vestimentas', [
            'danza_id' => Danza::first()->id, 'nombre' => 'Traje de prueba', 'tipo' => 'Unisex', 'complejidad' => 'baja',
            'costo_mano_obra' => 100, 'dias_confeccion' => 5, 'activo' => '1',
            'precio_salida_1' => 70, 'precio_salida_2' => 56, 'precio_salida_3' => 42,
            'imagen' => UploadedFile::fake()->image('foto.jpg', 600, 800),
            'receta' => json_encode([['material_id' => $tela->id, 'componente' => 'Saco', 'cantidad' => 2, 'personalizable' => true]]),
        ], ['Accept' => 'application/json'])->assertCreated()->json('id');

        $v = $this->getJson("/api/catalogo/vestimentas/{$id}")->assertOk();
        $this->assertNotNull($v->json('vestimenta.imagen_url'));
        $this->assertSame(0, $v->json('disponibles'));
        // Sin prendas no aparece en el catálogo de alquiler, pero sí para pedir confección
        $this->assertNotContains($id, array_column($this->getJson('/api/catalogo/vestimentas')->json(), 'id'));
        $this->assertContains($id, array_column($this->getJson('/api/catalogo/vestimentas?todos=1')->json(), 'id'));

        // El taller agrega prendas → aparece con su salida
        $this->actingAs($this->admin, 'sanctum')->postJson('/api/admin/prendas', ['vestimenta_id' => $id, 'tallas' => ['M' => 2, 'L' => 1], 'salidas' => 1])->assertCreated();
        $item = collect($this->getJson('/api/catalogo/vestimentas')->json())->firstWhere('id', $id);
        $this->assertSame(3, $item['disponibles']);
        $this->assertEquals(56, $item['precio_desde']); // 2da salida

        // Confección de 24 (grupo grande): materiales (2 m de Pana = 36) + mano de obra (100, complejidad baja) + 20 % de utilidad
        $c = $this->postJson('/api/catalogo/cotizar-confeccion', ['vestimenta_id' => $id, 'cantidad' => 24])->assertOk();
        $this->assertSame('grande', $c->json('grupo'));
        $this->assertEquals(ceil(136 * 1.2), $c->json('precio_unitario')); // 163,2 → Bs 164 (enteros)
    }

    /** Todas las pantallas del panel y de la web cargan sin errores con los datos de demostración. */
    public function test_todas_las_pantallas_responden(): void
    {
        foreach (['/api/catalogo/categorias', '/api/catalogo/vestimentas', '/api/catalogo/vestimentas?destacados=1', '/api/catalogo/vestimentas?todos=1&tipo=Niño',
            '/api/catalogo/danzas', '/api/configuracion'] as $url) {
            $this->getJson($url)->assertOk();
        }
        $this->actingAs($this->admin, 'sanctum');
        $cot = \App\Models\Cotizacion::first();
        $ped = \App\Models\Pedido::where('tipo', 'confeccion')->first();
        $ves = \App\Models\Vestimenta::first();
        foreach (['vestimentas', "vestimentas/{$ves->id}", 'prendas', 'prendas?talla=8', 'danzas', 'materiales', 'clientes', "clientes/{$ped->user_id}",
            'pedidos', 'pedidos?tipo=alquiler&grupo=pequeno', 'pedidos?tipo=confeccion', "pedidos/{$ped->id}", 'cotizaciones', "cotizaciones/{$cot->id}",
            'consultas', 'configuracion', 'reportes/resumen', 'accesos'] as $url) {
            $this->getJson("/api/admin/{$url}")->assertOk();
        }
        foreach (array_keys(\App\Services\ReporteService::TIPOS) as $tipo) {
            $this->getJson("/api/admin/reportes/{$tipo}")->assertOk();
        }
        $this->assertNotNull(collect($this->getJson('/api/admin/vestimentas')->json())->firstWhere('precio_base', '!=', null));
    }

    public function test_material_e_inventario(): void
    {
        $this->actingAs($this->admin, 'sanctum')->postJson('/api/admin/materiales', [
            'nombre' => 'Pana', 'categoria' => 'Tela', 'unidad' => 'metro', 'precio_unitario' => 10, 'stock' => 5, 'stock_minimo' => 1,
        ])->assertUnprocessable()->assertJsonValidationErrors('nombre');

        $id = $this->actingAs($this->admin, 'sanctum')->postJson('/api/admin/materiales', [
            'nombre' => 'Seda', 'categoria' => 'Tela', 'unidad' => 'metro', 'precio_unitario' => 70, 'stock' => 10, 'stock_minimo' => 2,
        ])->assertCreated()->json('id');

        $this->actingAs($this->admin, 'sanctum')->putJson("/api/admin/materiales/{$id}", [
            'nombre' => 'Seda', 'categoria' => 'Tela', 'unidad' => 'metro', 'precio_unitario' => 75, 'stock' => 99, 'stock_minimo' => 2,
        ])->assertUnprocessable()->assertJsonValidationErrors('stock');

        $this->actingAs($this->admin, 'sanctum')->postJson("/api/admin/materiales/{$id}/movimientos", ['tipo' => 'salida', 'cantidad' => 50, 'motivo' => 'Merma'])->assertUnprocessable();
        $this->actingAs($this->admin, 'sanctum')->postJson("/api/admin/materiales/{$id}/movimientos", ['tipo' => 'entrada', 'cantidad' => 5, 'motivo' => 'Compra'])->assertCreated();
        $this->actingAs($this->admin, 'sanctum')->getJson("/api/admin/materiales/{$id}")->assertOk()
            ->assertJsonPath('material.stock', 15)->assertJsonCount(2, 'movimientos');
    }

    public function test_reportes_y_exportacion(): void
    {
        $resumen = $this->actingAs($this->admin, 'sanctum')->getJson('/api/admin/reportes/resumen')->assertOk();
        $this->assertGreaterThan(0, $resumen->json('clientes'));

        $this->assertArrayHasKey('semana', $resumen->json('fletes_por'));
        $this->assertArrayHasKey('atrasadas', $resumen->json('entregas'));

        foreach (array_keys(\App\Services\ReporteService::TIPOS) as $tipo) {
            $r = $this->actingAs($this->admin, 'sanctum')->getJson("/api/admin/reportes/{$tipo}?agrupar=mes")->assertOk();
            $this->assertNotEmpty($r->json('columnas'), $tipo);
            $csv = $this->actingAs($this->admin, 'sanctum')->get("/api/admin/reportes/{$tipo}/exportar")->assertOk();
            $this->assertStringContainsString(';', $csv->streamedContent());
        }

        $grandes = $this->actingAs($this->admin, 'sanctum')->getJson('/api/admin/reportes/alquileres-grandes')->json();
        $this->assertSame((float) $grandes['totales']['prendas'], (float) array_sum(array_column($grandes['filas'], 'prendas')));
        $this->assertNotEmpty($this->actingAs($this->admin, 'sanctum')->getJson('/api/admin/reportes/contrasenas?desde=2026-01-01')->json('filas'));

        $this->actingAs($this->admin, 'sanctum')->getJson('/api/admin/reportes/cobros?desde=2026-02-01&hasta=2026-01-01')->assertUnprocessable();
        $this->actingAs($this->admin, 'sanctum')->getJson('/api/admin/reportes/inventado')->assertNotFound();
    }

    public function test_clientes(): void
    {
        $cliente = User::where('email', 'cliente@folkcost.test')->first();
        $this->actingAs($this->admin, 'sanctum')->getJson('/api/admin/clientes?q=prueba')->assertOk()->assertJsonPath('data.0.email', 'cliente@folkcost.test');
        $this->actingAs($this->admin, 'sanctum')->patchJson("/api/admin/clientes/{$cliente->id}", ['activo' => false])->assertOk();
        $this->postJson('/api/auth/login', ['acepta_terminos' => true, 'email' => 'cliente@folkcost.test', 'password' => 'Cliente12345'])->assertUnprocessable();
    }
}
