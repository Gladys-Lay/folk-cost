<?php

namespace Tests\Feature;

use App\Models\Cotizacion;
use App\Models\Material;
use App\Models\Pedido;
use App\Models\Prenda;
use App\Models\User;
use App\Models\Vestimenta;
use Database\Seeders\CatalogoSeeder;
use Database\Seeders\UsuarioSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class AlquilerConfeccionTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $cliente;
    private Vestimenta $saya;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->seed([UsuarioSeeder::class, CatalogoSeeder::class]);
        $this->admin = User::where('rol', 'admin')->first();
        $this->cliente = User::where('email', 'cliente@folkcost.test')->first();
        $this->saya = Vestimenta::where('nombre', 'Traje femenino de Saya')->first();
        $this->saya->update(['oferta' => 0, 'recargo_tallas' => null]); // precios sin oferta para controlar la prueba
        // Saya: 4 prendas M de 2da salida, nada más (para controlar la prueba)
        Prenda::where('vestimenta_id', $this->saya->id)->delete();
        foreach (range(1, 4) as $i) {
            Prenda::create(['vestimenta_id' => $this->saya->id, 'codigo' => "SAY-T$i", 'talla' => 'M', 'salidas' => 1]);
        }
    }

    private function datos(array $extra = []): array
    {
        return $extra + ['vestimenta_id' => $this->saya->id, 'salida' => 2, 'tallas' => ['M' => 2], 'evento' => 'Entrada escolar',
            'fecha_entrega' => now()->addDays(3)->toDateString(), 'fecha_devolucion' => now()->addDays(4)->toDateString()];
    }

    private function cobrar(Pedido $p, int|float $monto)
    {
        return $this->actingAs($this->admin, 'sanctum')->postJson("/api/admin/pedidos/{$p->id}/pagos",
            ['monto' => $monto, 'metodo' => 'efectivo', 'fecha_pago' => \App\Support\Hoy::fecha()]);
    }

    private function estado(Pedido $p, string $estado)
    {
        return $this->actingAs($this->admin, 'sanctum')->patchJson("/api/admin/pedidos/{$p->id}/estado",
            ['estado' => $estado] + ($estado === 'entregado' ? ['recibido_por' => 'Rosa Quispe'] + ($p->tipo === 'alquiler' ? ['garantia' => ['tipo_documento' => 'carnet_factura_luz', 'monto_efectivo' => 100]] : []) : []));
    }

    public function test_ciclo_completo_de_un_alquiler(): void
    {
        // Solo lo que hay: 5 prendas M de 2da salida no existen
        $this->actingAs($this->cliente, 'sanctum')->postJson('/api/mis-pedidos', $this->datos(['tallas' => ['M' => 5]]))
            ->assertUnprocessable()->assertJsonValidationErrors('tallas');

        $id = $this->actingAs($this->cliente, 'sanctum')->postJson('/api/mis-pedidos', $this->datos())->assertCreated()->json('pedido.id');
        $p = Pedido::find($id);
        $this->assertSame('pequeno', $p->grupo);
        $this->assertEquals($this->saya->precio_salida_2 * 2, $p->monto_total);
        $this->assertSame(0, $p->prendas()->count());

        // Sin adelanto no se reserva; el adelanto es el 30 % del total redondeado hacia arriba (96 × 0,30 = 28,8 → Bs 29)
        $this->assertEquals(29, $p->adelanto_requerido);
        $this->estado($p, 'reservado')->assertUnprocessable();
        $this->cobrar($p, 28)->assertUnprocessable()->assertJsonValidationErrors('monto');
        $this->cobrar($p, 28.5)->assertUnprocessable()->assertJsonValidationErrors('monto'); // solo bolivianos enteros
        $this->cobrar($p, 29)->assertCreated();
        $p->refresh();
        $this->assertSame('reservado', $p->estado);
        $this->assertSame(2, $p->prendas()->where('estado', 'reservada')->count());
        $this->assertSame('adelanto', $p->pagos()->first()->tipo);

        // Quedan 2 disponibles en el catálogo
        $this->assertSame(2, collect($this->getJson('/api/catalogo/vestimentas')->json())->firstWhere('id', $this->saya->id)['disponibles']);

        // No se entrega con saldo pendiente
        $this->estado($p, 'entregado')->assertUnprocessable();
        $this->cobrar($p, $p->saldo)->assertCreated();
        $this->assertSame('saldo', \App\Models\Pago::where('pedido_id', $p->id)->orderByDesc('id')->value('tipo'));
        $this->estado($p, 'entregado')->assertOk();
        $this->assertSame(2, Prenda::where('estado', 'alquilada')->count());

        // Al devolver vuelven al catálogo como 3ra salida
        $this->estado($p, 'devuelto')->assertOk();
        $item = collect($this->getJson('/api/catalogo/vestimentas')->json())->firstWhere('id', $this->saya->id);
        $this->assertSame(4, $item['disponibles']);
        $this->assertSame(2, collect($item['salidas'])->firstWhere('salida', 3)['disponibles']);
    }

    public function test_modelo_todo_reservado_desaparece_del_catalogo(): void
    {
        $id = $this->actingAs($this->cliente, 'sanctum')->postJson('/api/mis-pedidos', $this->datos(['tallas' => ['M' => 4]]))->assertCreated()->json('pedido.id');
        $this->cobrar(Pedido::find($id), Pedido::find($id)->adelanto_requerido)->assertCreated();

        $this->assertNotContains($this->saya->id, array_column($this->getJson('/api/catalogo/vestimentas')->json(), 'id'));

        // Al cancelar, vuelve
        $this->actingAs($this->admin, 'sanctum')->patchJson("/api/admin/pedidos/{$id}/estado", ['estado' => 'cancelado', 'comentario' => 'Prueba'])->assertOk();
        $this->assertContains($this->saya->id, array_column($this->getJson('/api/catalogo/vestimentas')->json(), 'id'));
    }

    public function test_confeccion_grupal_con_cotizacion_del_taller(): void
    {
        $caporal = Vestimenta::where('nombre', 'Traje de Caporal')->first();
        $tela = $caporal->materiales->firstWhere('pivot.componente', 'Chaqueta');
        $brocado = Material::where('nombre', 'Brocado importado')->first();
        Material::query()->update(['stock' => 5000]);

        $datos = ['vestimenta_id' => $caporal->id, 'tallas' => ['M' => 14, 'L' => 10], 'nombre_grupo' => 'Fraternidad Caporales', 'evento' => 'Gran Poder',
            'elecciones' => [$tela->pivot->id => $brocado->id], 'fecha_requerida' => now()->addDays(2)->toDateString()];

        // Confeccionar toma días
        $this->actingAs($this->cliente, 'sanctum')->postJson('/api/mis-pedidos/cotizaciones', $datos)->assertUnprocessable()->assertJsonValidationErrors('fecha_requerida');
        $datos['fecha_requerida'] = now()->addDays($caporal->dias_confeccion + 5)->toDateString();
        $cot = Cotizacion::find($this->actingAs($this->cliente, 'sanctum')->postJson('/api/mis-pedidos/cotizaciones', $datos)->assertCreated()->json('cotizacion.id'));

        // materiales (con el brocado en la chaqueta) + mano de obra × 1,25 (alta) + 20 % de utilidad; sin recargo (24 prendas)
        $materiales = collect($cot->calculo['lineas'])->sum('subtotal');
        $esperado = ($materiales + $caporal->costo_mano_obra * 1.25) * 1.2;
        $this->assertSame('grande', $cot->grupo);
        $this->assertSame('solicitada', $cot->estado);
        $this->assertEqualsWithDelta($esperado, $cot->precio_calculado, 0.02);
        $this->assertEquals(0, $cot->calculo['recargo_grupo']);
        $this->assertContains($brocado->id, array_column($cot->calculo['lineas'], 'material_id'));

        // No se puede aceptar antes de que el taller la envíe
        $this->actingAs($this->cliente, 'sanctum')->postJson("/api/mis-pedidos/cotizaciones/{$cot->id}/responder", ['acepta' => true])->assertUnprocessable();

        // El taller la envía con un descuento de Bs 10 por prenda
        $this->actingAs($this->admin, 'sanctum')->postJson("/api/admin/cotizaciones/{$cot->id}/enviar", ['ajuste' => -10, 'mensaje_taller' => 'Precio por cantidad'])->assertOk();
        $cot->refresh();
        $this->assertSame('enviada', $cot->estado);
        $this->assertEquals(ceil($cot->precio_calculado - 10), $cot->precio_unitario);
        $this->assertNotNull($cot->valida_hasta);

        // El cliente acepta → pedido de confección
        $this->actingAs($this->cliente, 'sanctum')->postJson("/api/mis-pedidos/cotizaciones/{$cot->id}/responder", ['acepta' => true])->assertOk();
        $p = Pedido::where('cotizacion_id', $cot->id)->first();
        $this->assertSame('confeccion', $p->tipo);
        $this->assertStringStartsWith('CON-', $p->codigo);
        $this->assertEqualsWithDelta($cot->monto_total, $p->monto_total, 0.01);

        // Adelanto → confección (descuenta materiales) → listo → entregado (no se devuelve)
        $this->assertEquals(ceil(round($p->monto_total * 0.10, 2)), $p->adelanto_requerido);   // confección: 10 %
        $this->cobrar($p, $p->adelanto_requerido - 1)->assertUnprocessable();   // menos del 10 %
        $this->cobrar($p, $p->adelanto_requerido)->assertCreated();
        $this->estado($p->refresh(), 'entregado')->assertUnprocessable();
        $this->estado($p, 'en_confeccion')->assertOk();
        $this->assertEquals(5000 - 3 * 24, $brocado->fresh()->stock);
        $this->estado($p, 'listo')->assertOk();
        $this->cobrar($p, $p->refresh()->saldo)->assertCreated();
        $this->estado($p, 'entregado')->assertOk();
        $this->estado($p, 'devuelto')->assertUnprocessable();
    }

    public function test_grupo_pequeno_que_pide_confeccion_paga_30_por_ciento_mas(): void
    {
        $c = $this->postJson('/api/catalogo/cotizar-confeccion', ['vestimenta_id' => $this->saya->id, 'cantidad' => 3])->assertOk()->json();
        $this->assertSame('pequeno', $c['grupo']);
        $base = ($c['costo_materiales'] + $this->saya->costo_mano_obra * 1.10) * 1.2;   // complejidad media + 20 % utilidad
        $this->assertEqualsWithDelta($base * 0.30, $c['recargo_grupo'], 0.02);
        // El precio por prenda se redondea al boliviano entero hacia arriba
        $this->assertEquals(ceil(round($base * 1.30, 2)), $c['precio_unitario']);
        $this->assertSame(0.0, fmod($c['monto_total'], 1.0));
    }

    public function test_trajes_de_ninos_usan_tallas_infantiles(): void
    {
        $nino = Vestimenta::where('nombre', 'Caporal infantil')->first();
        $this->assertSame(['4', '6', '8', '10', '12', '14'], $this->getJson("/api/catalogo/vestimentas/{$nino->id}")->json('reglas.tallas'));
        $this->assertSame('Niño', collect($this->getJson('/api/catalogo/vestimentas?tipo=Niño')->json())->first()['tipo']);
        $this->actingAs($this->cliente, 'sanctum')->postJson('/api/mis-pedidos', $this->datos(['vestimenta_id' => $nino->id, 'salida' => 1, 'tallas' => ['M' => 1]]))
            ->assertUnprocessable()->assertJsonValidationErrors('tallas');
    }

    public function test_contacto_y_configuracion(): void
    {
        $this->postJson('/api/consultas', ['nombre' => 'Ana 1', 'email' => 'x', 'asunto' => 'otro', 'mensaje' => 'hola'])
            ->assertUnprocessable()->assertJsonValidationErrors(['nombre', 'email', 'mensaje']);
        $this->postJson('/api/consultas', ['nombre' => 'Ana Mamani', 'email' => 'ana@correo.com', 'asunto' => 'confeccion', 'mensaje' => 'Somos 30 para el Gran Poder.'])->assertCreated();
        $this->actingAs($this->admin, 'sanctum')->getJson('/api/admin/consultas')->assertOk()->assertJsonPath('nuevas', 1);

        $config = $this->actingAs($this->admin, 'sanctum')->getJson('/api/admin/configuracion')->json();
        $this->actingAs($this->admin, 'sanctum')->putJson('/api/admin/configuracion', ['whatsapp' => '123'] + $config)->assertUnprocessable()->assertJsonValidationErrors('whatsapp');
        $this->actingAs($this->admin, 'sanctum')->putJson('/api/admin/configuracion', ['porcentaje_reserva' => 0.40, 'whatsapp' => '59170000000'] + $config)->assertOk();
        $this->assertEquals(0.40, $this->getJson('/api/configuracion')->json('porcentaje_reserva'));
        $this->assertEquals(0.40, config('folkcost.porcentaje_reserva'));
        // Los parámetros de seguridad se muestran pero no se pueden cambiar desde el panel
        $this->assertSame(6, $config['seguridad']['codigo_otp_digitos']);
        $this->actingAs($this->admin, 'sanctum')->putJson('/api/admin/configuracion', ['seguridad' => ['codigo_otp_digitos' => 2]] + $config)->assertOk();
        $this->assertSame(6, config('folkcost.seguridad.codigo_otp_digitos'));
    }

    public function test_ya_no_hay_carrito(): void
    {
        // El alquiler se solicita directo, un traje a la vez
        $this->actingAs($this->cliente, 'sanctum')->postJson('/api/mis-pedidos/carrito', ['items' => [$this->datos()]])->assertStatus(405);
        $this->assertSame(0, Pedido::count());
    }

    public function test_tallas_y_nombre_validos(): void
    {
        $this->actingAs($this->cliente, 'sanctum')->postJson('/api/mis-pedidos', $this->datos(['tallas' => ['XXXL' => 2]]))
            ->assertUnprocessable()->assertJsonValidationErrors('tallas');
        $this->postJson('/api/auth/registro', ['acepta_terminos' => true, 'name' => 'Ana 123', 'email' => 'ana@test.com', 'password' => 'Clave1234', 'password_confirmation' => 'Clave1234'])
            ->assertUnprocessable()->assertJsonValidationErrors('name');
    }
}
