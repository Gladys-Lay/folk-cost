<?php

namespace Tests\Feature;

use App\Models\Material;
use App\Models\User;
use Database\Seeders\CatalogoSeeder;
use Database\Seeders\UsuarioSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** El administrador corrige el precio de un material desde la receta de un traje. */
class MaterialPrecioTest extends TestCase
{
    use RefreshDatabase;

    public function test_cambiar_solo_el_precio_del_material(): void
    {
        $this->seed([UsuarioSeeder::class, CatalogoSeeder::class]);
        $admin = User::where('rol', 'admin')->first();
        $cliente = User::where('rol', 'cliente')->first();
        $m = Material::first();
        $stock = $m->stock;

        $this->actingAs($cliente, 'sanctum')->patchJson("/api/admin/materiales/{$m->id}/precio", ['precio_unitario' => 99])->assertForbidden();
        $this->actingAs($admin, 'sanctum')->patchJson("/api/admin/materiales/{$m->id}/precio", ['precio_unitario' => 0])->assertUnprocessable();
        $this->actingAs($admin, 'sanctum')->patchJson("/api/admin/materiales/{$m->id}/precio", ['precio_unitario' => 21.5])
            ->assertOk()->assertJsonPath('precio_unitario', 21.5);

        $m->refresh();
        $this->assertEquals(21.5, $m->precio_unitario);
        $this->assertEquals($stock, $m->stock);   // el stock no cambia
    }
}
