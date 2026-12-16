<?php

namespace Tests\Feature;

use App\Models\Material;
use App\Models\User;
use App\Models\Vestimenta;
use Database\Seeders\CatalogoSeeder;
use Database\Seeders\UsuarioSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Precio editable en la receta, «¿Cuánto queda?» y aviso al deshabilitar un material: todo o nada. */
class MaterialPrecioTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([UsuarioSeeder::class, CatalogoSeeder::class]);
        $this->admin = User::where('rol', 'admin')->first();
    }

    private function datosTraje(Vestimenta $v, array $extra = []): array
    {
        $receta = $v->materiales->map(fn ($m) => ['material_id' => $m->id, 'componente' => $m->pivot->componente, 'cantidad' => (int) ceil($m->pivot->cantidad), 'personalizable' => (bool) $m->pivot->personalizable])->all();

        return array_merge([
            '_method' => 'PUT', 'nombre' => $v->nombre, 'danza_id' => $v->danza_id, 'tipo' => $v->tipo, 'descripcion' => $v->descripcion,
            'complejidad' => $v->complejidad, 'costo_mano_obra' => $v->costo_mano_obra, 'dias_confeccion' => $v->dias_confeccion,
            'precio_salida_1' => $v->precio_salida_1, 'precio_salida_2' => $v->precio_salida_2, 'precio_salida_3' => $v->precio_salida_3,
            'oferta' => 0, 'activo' => 1, 'destacado' => 0, 'recargo_tallas' => '{}', 'receta' => json_encode($receta),
        ], $extra);
    }

    public function test_el_precio_de_la_receta_se_guarda_junto_con_el_traje_o_no_se_guarda(): void
    {
        $v = Vestimenta::with('materiales')->where('nombre', 'Traje de Caporal')->first();
        $m = $v->materiales->first();
        $antes = $m->precio_unitario;

        // El traje falla (sin nombre): el precio del material NO debe cambiar
        $this->actingAs($this->admin, 'sanctum')->post("/api/admin/vestimentas/{$v->id}", $this->datosTraje($v, ['nombre' => '', 'precios_materiales' => json_encode([$m->id => 77])]), ['Accept' => 'application/json'])
            ->assertUnprocessable();
        $this->assertEquals($antes, $m->fresh()->precio_unitario);

        // El traje se guarda bien: el precio cambia en la misma operación
        $this->actingAs($this->admin, 'sanctum')->post("/api/admin/vestimentas/{$v->id}", $this->datosTraje($v, ['precios_materiales' => json_encode([$m->id => 77])]), ['Accept' => 'application/json'])
            ->assertOk();
        $this->assertEquals(77, $m->fresh()->precio_unitario);
    }

    public function test_cuanto_queda_se_guarda_como_ajuste_en_la_misma_operacion(): void
    {
        $m = Material::first();
        $base = ['nombre' => $m->nombre, 'categoria' => $m->categoria, 'unidad' => $m->unidad, 'precio_unitario' => $m->precio_unitario, 'stock_minimo' => $m->stock_minimo, 'activo' => true];

        // Precio inválido: no cambia nada (ni el stock)
        $this->actingAs($this->admin, 'sanctum')->putJson("/api/admin/materiales/{$m->id}", ['precio_unitario' => 0, 'stock_contado' => 3] + $base)->assertUnprocessable();
        $this->assertNotEquals(3, $m->fresh()->stock);
        $this->assertSame(0, $m->movimientos()->where('tipo', 'ajuste')->count());

        $this->actingAs($this->admin, 'sanctum')->putJson("/api/admin/materiales/{$m->id}", ['stock_contado' => 3, 'motivo_ajuste' => 'Conteo de fin de mes'] + $base)
            ->assertOk()->assertJsonPath('stock', 3);
        $this->assertSame(1, $m->movimientos()->where('tipo', 'ajuste')->where('motivo', 'Conteo de fin de mes')->count());
    }

    public function test_al_deshabilitar_se_ven_los_trajes_afectados(): void
    {
        $m = Material::where('nombre', 'Tela satinada')->first();
        $afectados = $this->actingAs($this->admin, 'sanctum')->getJson("/api/admin/materiales/{$m->id}")->assertOk()->json('trajes_afectados');
        $this->assertNotEmpty($afectados);
        $this->assertContains('Traje de Caporal', $afectados);
    }
}
