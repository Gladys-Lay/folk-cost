<?php

namespace Tests\Feature;

use App\Models\Cotizacion;
use App\Models\Material;
use App\Models\User;
use App\Models\Vestimenta;
use Database\Seeders\CatalogoSeeder;
use Database\Seeders\UsuarioSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/** Diseño 2D de la confección: el cliente elige tela y tono por pieza; los tonos dependen de la tela. */
class DisenoConfeccionTest extends TestCase
{
    use RefreshDatabase;

    private User $cliente;
    private User $admin;
    private Vestimenta $caporal;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->seed([UsuarioSeeder::class, CatalogoSeeder::class]);
        $this->cliente = User::where('email', 'cliente@folkcost.test')->first();
        $this->admin = User::where('rol', 'admin')->first();
        $this->caporal = Vestimenta::where('nombre', 'Traje de Caporal')->first();
    }

    private function datos(array $extra = []): array
    {
        return $extra + ['vestimenta_id' => $this->caporal->id, 'tallas' => ['M' => 24],
            'fecha_requerida' => now()->addDays($this->caporal->dias_confeccion + 3)->toDateString()];
    }

    private function enviar(array $extra)
    {
        return $this->actingAs($this->cliente, 'sanctum')->postJson('/api/mis-pedidos/cotizaciones', $this->datos($extra));
    }

    public function test_el_catalogo_trae_tonos_y_colores_por_tela(): void
    {
        $r = $this->getJson("/api/catalogo/vestimentas/{$this->caporal->id}")->assertOk();
        $this->assertCount(8, $r->json('tonos'));
        $chaqueta = collect($r->json('componentes'))->first(fn ($c) => $c['componente'] === 'Chaqueta' && $c['material']['categoria'] === 'Tela');
        $this->assertSame('Terciopelo alemán', $chaqueta['material']['nombre']);
        $this->assertNotContains('perla', $chaqueta['material']['colores']);
        $this->assertContains('perla', collect($chaqueta['opciones'])->firstWhere('nombre', 'Brocado importado')['colores']);
    }

    public function test_tono_valido_se_guarda_y_uno_no_disponible_se_rechaza(): void
    {
        // El terciopelo alemán no viene en blanco perla
        $this->enviar(['colores' => ['Chaqueta' => 'perla']])->assertUnprocessable()->assertJsonValidationErrors('colores');
        // Las botas no tienen tela: no se pintan
        $this->enviar(['colores' => ['Botas' => 'verde']])->assertUnprocessable()->assertJsonValidationErrors('colores');

        // Con brocado sí hay blanco perla; el pantalón (tela satinada) admite cualquier tono
        $chaqueta = $this->caporal->materiales->first(fn ($m) => $m->pivot->componente === 'Chaqueta' && $m->categoria === 'Tela');
        $brocado = Material::where('nombre', 'Brocado importado')->first();
        Material::query()->update(['stock' => 5000]);
        $id = $this->enviar(['elecciones' => [$chaqueta->pivot->id => $brocado->id], 'colores' => ['Chaqueta' => 'perla', 'Pantalón' => 'verde']])->assertCreated()->json('cotizacion.id');
        $colores = collect(Cotizacion::find($id)->colores)->keyBy('componente');
        $this->assertSame('perla', $colores['Chaqueta']['tono']);
        $this->assertSame('Brocado importado', $colores['Chaqueta']['material']);
        $this->assertSame('#1f7a4d', $colores['Pantalón']['hex']);
        // El cliente y el taller ven el diseño
        $this->actingAs($this->cliente, 'sanctum')->getJson("/api/mis-pedidos/cotizaciones/{$id}")->assertJsonPath('colores.0.componente', 'Chaqueta');
        $this->actingAs($this->admin, 'sanctum')->getJson("/api/admin/cotizaciones/{$id}")->assertOk()->assertJsonCount(2, 'colores');
    }

    public function test_sin_tono_elegido_se_usa_el_primero_disponible(): void
    {
        $id = $this->enviar([])->assertCreated()->json('cotizacion.id');
        $colores = collect(Cotizacion::find($id)->colores)->keyBy('componente');
        $this->assertSame('verde', $colores['Chaqueta']['tono']);
    }

    public function test_el_taller_marca_los_tonos_de_cada_tela(): void
    {
        $raso = Material::where('nombre', 'Raso')->first();
        $base = ['nombre' => $raso->nombre, 'categoria' => 'Tela', 'unidad' => $raso->unidad, 'precio_unitario' => $raso->precio_unitario, 'stock_minimo' => 1];
        $this->actingAs($this->admin, 'sanctum')->putJson("/api/admin/materiales/{$raso->id}", $base + ['colores' => ['dorado']])->assertUnprocessable();
        $this->actingAs($this->admin, 'sanctum')->putJson("/api/admin/materiales/{$raso->id}", $base + ['colores' => ['azul', 'negro']])->assertOk();
        $this->assertSame(['azul', 'negro'], $raso->fresh()->colores);
        // Un material que no es tela no lleva tonos
        $galon = Material::where('categoria', 'Decoración')->first();
        $this->actingAs($this->admin, 'sanctum')->putJson("/api/admin/materiales/{$galon->id}", ['nombre' => $galon->nombre, 'categoria' => 'Decoración', 'unidad' => $galon->unidad,
            'precio_unitario' => $galon->precio_unitario, 'stock_minimo' => 1, 'colores' => ['azul']])->assertOk();
        $this->assertNull($galon->fresh()->colores);
    }
}
