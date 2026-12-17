<?php

namespace Tests\Feature;

use App\Models\Garantia;
use App\Models\Pedido;
use App\Models\Prenda;
use App\Models\User;
use App\Models\Vestimenta;
use App\Notifications\PedidoEstadoActualizado;
use Database\Seeders\CatalogoSeeder;
use Database\Seeders\UsuarioSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/** RF-13: la garantía se registra al entregar el alquiler, se envía al correo y se devuelve al recibir los trajes. */
class GarantiaTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $cliente;
    private Pedido $pedido;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->seed([UsuarioSeeder::class, CatalogoSeeder::class]);
        $this->admin = User::where('rol', 'admin')->first();
        $this->cliente = User::where('email', 'cliente@folkcost.test')->first();
        $v = Vestimenta::where('nombre', 'Traje femenino de Saya')->first();
        Prenda::where('vestimenta_id', $v->id)->delete();
        foreach (range(1, 2) as $i) {
            Prenda::create(['vestimenta_id' => $v->id, 'codigo' => "SAY-G$i", 'talla' => 'M', 'salidas' => 1]);
        }
        $id = $this->actingAs($this->cliente, 'sanctum')->postJson('/api/mis-pedidos', ['vestimenta_id' => $v->id, 'salida' => 2, 'tallas' => ['M' => 2],
            'fecha_entrega' => now()->addDays(2)->toDateString(), 'fecha_devolucion' => now()->addDays(3)->toDateString()])->assertCreated()->json('pedido.id');
        $this->pedido = Pedido::find($id);
        // Todo pagado: listo para entregar
        $this->actingAs($this->admin, 'sanctum')->postJson("/api/admin/pedidos/{$id}/pagos", ['monto' => (int) $this->pedido->monto_total, 'metodo' => 'efectivo', 'fecha_pago' => \App\Support\Hoy::fecha()])->assertCreated();
    }

    private function entregar(array $extra)
    {
        return $this->actingAs($this->admin, 'sanctum')->patchJson("/api/admin/pedidos/{$this->pedido->id}/estado", ['estado' => 'entregado', 'recibido_por' => 'Rosa Quispe'] + $extra);
    }

    public function test_no_se_entrega_un_alquiler_sin_garantia_valida(): void
    {
        $this->entregar([])->assertUnprocessable()->assertJsonValidationErrors('garantia');
        $this->entregar(['garantia' => ['tipo_documento' => 'pasaporte']])->assertUnprocessable()->assertJsonValidationErrors('garantia.tipo_documento');
        $this->entregar(['garantia' => ['tipo_documento' => 'carnet', 'monto_efectivo' => -5]])->assertUnprocessable()->assertJsonValidationErrors('garantia.monto_efectivo');
        // "Ningún documento" exige dejar objetos o efectivo
        $this->entregar(['garantia' => ['tipo_documento' => 'ninguno']])->assertUnprocessable()->assertJsonValidationErrors('garantia.tipo_documento');
        $this->assertSame('reservado', $this->pedido->fresh()->estado);
        $this->assertSame(0, Garantia::count());
    }

    public function test_ciclo_completo_registrar_corregir_y_devolver(): void
    {
        $this->entregar(['garantia' => ['tipo_documento' => 'carnet_factura_luz', 'monto_efectivo' => 100, 'objetos_dejados' => 'Celular']])->assertOk();
        $g = $this->pedido->garantia()->first();
        $this->assertSame('carnet_factura_luz', $g->tipo_documento);
        $this->assertEquals(100, $g->monto_efectivo);
        $this->assertNotNull($g->registrada_en);
        $this->assertNull($g->devuelta_en);

        // Constancia al correo del cliente
        Notification::assertSentTo($this->cliente, PedidoEstadoActualizado::class, function ($n) {
            $texto = implode("\n", $n->toMail($this->cliente)->introLines);

            return $n->pedido->estado === 'entregado' && str_contains($texto, 'Constancia de tu garantía') && str_contains($texto, 'Carnet de identidad + factura de luz');
        });

        // El cliente la ve en su pedido y en su recibo
        $this->actingAs($this->cliente, 'sanctum')->getJson("/api/mis-pedidos/{$this->pedido->id}")->assertOk()->assertJsonPath('garantia.documento', 'Carnet de identidad + factura de luz');
        $this->actingAs($this->cliente, 'sanctum')->getJson("/api/mis-pedidos/{$this->pedido->id}/recibo")->assertOk()->assertJsonPath('garantia.monto_efectivo', 100);
        // El cliente no puede tocarla
        $this->actingAs($this->cliente, 'sanctum')->patchJson("/api/admin/pedidos/{$this->pedido->id}/garantia", ['garantia' => ['tipo_documento' => 'ninguno', 'monto_efectivo' => 1]])->assertForbidden();

        // El admin corrige un dato
        $this->actingAs($this->admin, 'sanctum')->patchJson("/api/admin/pedidos/{$this->pedido->id}/garantia", ['garantia' => ['tipo_documento' => 'carnet_factura_agua', 'monto_efectivo' => 150]])->assertOk();
        $this->assertSame('carnet_factura_agua', $g->fresh()->tipo_documento);
        // Cada modificación le llega al cliente con lo de antes, lo de ahora y la fecha y hora
        $correo = fn (string $titulo) => Notification::assertSentTo($this->cliente, \App\Notifications\PedidoModificado::class, function ($n) use ($titulo) {
            $html = implode("\n", array_map('strval', $n->toMail($this->cliente)->introLines));

            return $n->titulo === $titulo && str_contains($html, now(config('folkcost.zona_horaria'))->format('d/m/Y')) && str_contains($html, 'Antes');
        });
        $correo('Corrección de tu garantía');
        $n = collect(Notification::sent($this->cliente, \App\Notifications\PedidoModificado::class))->last();
        $this->assertSame(['Documento de la garantía', 'Carnet de identidad + factura de luz', 'Carnet de identidad + factura de agua'], $n->cambios[0]);
        $this->assertSame(['Efectivo de la garantía', 'Bs 100', 'Bs 150'], $n->cambios[1]);

        // Editar quién recogió
        $this->actingAs($this->admin, 'sanctum')->patchJson("/api/admin/pedidos/{$this->pedido->id}/entrega", ['entregado_en' => now()->subMinutes(5)->toIso8601String(), 'recibido_por' => 'Pedro Limachi', 'motivo' => 'Recogió su hermano'])->assertOk();
        $correo('Registro del recojo');

        // Al devolver los trajes, la garantía queda devuelta y ya no se edita
        $this->actingAs($this->admin, 'sanctum')->patchJson("/api/admin/pedidos/{$this->pedido->id}/estado", ['estado' => 'devuelto'])->assertOk();
        $this->assertNotNull($g->fresh()->devuelta_en);
        $this->actingAs($this->admin, 'sanctum')->patchJson("/api/admin/pedidos/{$this->pedido->id}/garantia", ['garantia' => ['tipo_documento' => 'carnet']])->assertUnprocessable();

        // Corregir "Devuelto" por error → la tienda vuelve a tener la garantía
        $this->actingAs($this->admin, 'sanctum')->patchJson("/api/admin/pedidos/{$this->pedido->id}/corregir", ['motivo' => 'Aún no devolvieron'])->assertOk();
        $this->assertNull($g->fresh()->devuelta_en);
        // Corregir "Entregado" por error → no hubo entrega, se borra la garantía
        $this->actingAs($this->admin, 'sanctum')->patchJson("/api/admin/pedidos/{$this->pedido->id}/corregir", ['motivo' => 'No recogieron todavía'])->assertOk();
        $this->assertSame(0, Garantia::count());
        $correo('Corrección del estado');
        // El cambio de estado también dice cómo estaba antes y la fecha y hora
        Notification::assertSentTo($this->cliente, PedidoEstadoActualizado::class, fn ($n) => $n->anterior === 'entregado' && $n->pedido->estado === 'devuelto'
            && str_contains(implode("\n", $n->toMail($this->cliente)->introLines), 'Antes: Entregado'));
    }

    public function test_corregir_eligiendo_el_estado_correcto_en_un_solo_paso(): void
    {
        $this->entregar(['garantia' => ['tipo_documento' => 'carnet_factura_luz', 'monto_efectivo' => 100]])->assertOk();
        $this->actingAs($this->admin, 'sanctum')->patchJson("/api/admin/pedidos/{$this->pedido->id}/estado", ['estado' => 'devuelto'])->assertOk();

        // El desplegable ofrece «Entregado» y «Reservado»; un estado que no corresponde se rechaza
        $this->actingAs($this->admin, 'sanctum')->getJson("/api/admin/pedidos/{$this->pedido->id}")->assertOk()->assertJsonPath('correcciones', ['entregado', 'reservado']);
        $this->actingAs($this->admin, 'sanctum')->patchJson("/api/admin/pedidos/{$this->pedido->id}/corregir", ['motivo' => 'Nunca recogieron', 'estado' => 'cancelado'])->assertUnprocessable();

        // Devuelto → Reservado de una vez: queda como si nunca se hubiera entregado
        $this->actingAs($this->admin, 'sanctum')->patchJson("/api/admin/pedidos/{$this->pedido->id}/corregir", ['motivo' => 'Nunca recogieron', 'estado' => 'reservado'])->assertOk();
        $p = $this->pedido->fresh();
        $this->assertSame('reservado', $p->estado);
        $this->assertNull($p->entregado_en);
        $this->assertNull($p->devuelto_en);
        $this->assertSame(0, Garantia::count());
        $this->assertTrue($p->prendas()->get()->every(fn ($x) => $x->estado === 'reservada'));
        $this->assertSame(2, $p->historial()->where('comentario', 'like', 'Corrección:%')->count());
    }

    public function test_no_se_corrige_una_devolucion_con_recargo_ya_cobrado(): void
    {
        $this->entregar(['garantia' => ['tipo_documento' => 'carnet_factura_luz', 'monto_efectivo' => 0]])->assertOk();
        $this->actingAs($this->admin, 'sanctum')->patchJson("/api/admin/pedidos/{$this->pedido->id}/estado", ['estado' => 'devuelto'])->assertOk();
        // Simula una devolución atrasada con recargo de Bs 19, y su cobro
        $this->pedido->refresh()->update(['recargo_atraso' => 19]);
        $pago = $this->actingAs($this->admin, 'sanctum')->postJson("/api/admin/pedidos/{$this->pedido->id}/pagos", ['monto' => 19, 'metodo' => 'efectivo', 'fecha_pago' => \App\Support\Hoy::fecha()])->assertCreated();
        $pago = \App\Models\Pago::where('pedido_id', $this->pedido->id)->orderByDesc('id')->first();
        $this->assertSame('recargo', $pago->tipo);   // el cobro después de la devolución es el recargo
        $pago = $pago->id;

        $this->actingAs($this->admin, 'sanctum')->patchJson("/api/admin/pedidos/{$this->pedido->id}/corregir", ['motivo' => 'Error al registrar', 'estado' => 'entregado'])
            ->assertUnprocessable()->assertJsonValidationErrors('estado');
        $this->assertSame('devuelto', $this->pedido->fresh()->estado);

        // Anulado el cobro del recargo, ya se puede corregir y el saldo no queda negativo
        $this->actingAs($this->admin, 'sanctum')->deleteJson("/api/admin/pedidos/{$this->pedido->id}/pagos/{$pago}", ['motivo' => 'Se corrige la devolución'])->assertOk();
        $this->actingAs($this->admin, 'sanctum')->patchJson("/api/admin/pedidos/{$this->pedido->id}/corregir", ['motivo' => 'Error al registrar', 'estado' => 'entregado'])->assertOk();
        $p = $this->pedido->fresh();
        $this->assertSame('entregado', $p->estado);
        $this->assertGreaterThanOrEqual(0, $p->saldo);
    }

    public function test_la_base_rechaza_garantias_invalidas(): void
    {
        if (\DB::connection()->getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Las restricciones CHECK se prueban en PostgreSQL.');
        }
        $this->expectException(QueryException::class);
        Garantia::create(['pedido_id' => $this->pedido->id, 'tipo_documento' => 'ninguno', 'monto_efectivo' => 0, 'registrada_en' => now()]);
    }

    public function test_grupo_grande_exige_carnet_del_encargado_y_efectivo_por_prenda(): void
    {
        $grande = new Pedido(['tipo' => 'alquiler', 'cantidad' => 30]);
        $r = \App\Support\ReglasGarantia::de($grande);
        $this->assertSame('grande', $r['grupo']);
        $this->assertSame(300, $r['efectivo_minimo']);   // Bs 10 por prenda (por defecto)
        $this->assertStringContainsString('Bs 300', end($r['requisitos']));
        $this->assertNotNull(\App\Support\ReglasGarantia::error($grande, ['tipo_documento' => 'factura_luz', 'monto_efectivo' => 300]));
        $this->assertNotNull(\App\Support\ReglasGarantia::error($grande, ['tipo_documento' => 'carnet_factura_luz', 'monto_efectivo' => 299]));
        $this->assertNull(\App\Support\ReglasGarantia::error($grande, ['tipo_documento' => 'carnet_factura_luz', 'monto_efectivo' => 300]));

        // Grupo pequeño: basta el documento, sin efectivo
        $pequeno = new Pedido(['tipo' => 'alquiler', 'cantidad' => 5]);
        $this->assertSame(0, \App\Support\ReglasGarantia::de($pequeno)['efectivo_minimo']);
        $this->assertNull(\App\Support\ReglasGarantia::error($pequeno, ['tipo_documento' => 'factura_luz']));

        // El negocio cambia el monto en Configuración
        \App\Models\Configuracion::guardar(['garantia_efectivo_prenda' => 15]);
        \App\Models\Configuracion::aplicar();
        $this->assertSame(450, \App\Support\ReglasGarantia::efectivoMinimo(30));
    }

    public function test_el_panel_muestra_las_garantias_en_custodia(): void
    {
        $this->entregar(['garantia' => ['tipo_documento' => 'carnet_factura_luz', 'monto_efectivo' => 80]])->assertOk();
        $this->actingAs($this->admin, 'sanctum')->getJson('/api/admin/pedidos/'.$this->pedido->id)
            ->assertJsonPath('reglas_garantia.grupo', 'pequeno');
        $g = $this->actingAs($this->admin, 'sanctum')->getJson('/api/admin/reportes/resumen')->assertOk()->json('garantias');
        $this->assertSame(1, $g['en_tienda']);
        $this->assertEquals(80, $g['efectivo']);
        $this->assertSame($this->pedido->codigo, $g['lista'][0]['codigo']);
    }

    public function test_se_registra_la_garantia_de_un_alquiler_entregado_sin_ella(): void
    {
        $url = "/api/admin/pedidos/{$this->pedido->id}/garantia";
        // Antes de entregar no se puede: va con el recojo
        $this->actingAs($this->admin, 'sanctum')->patchJson($url, ['garantia' => ['tipo_documento' => 'carnet']])->assertUnprocessable();

        // Un alquiler entregado antes de existir el módulo: sin garantía
        $this->entregar(['garantia' => ['tipo_documento' => 'carnet']])->assertOk();
        $this->pedido->garantia()->delete();

        $this->actingAs($this->admin, 'sanctum')->patchJson($url, ['garantia' => ['tipo_documento' => 'carnet_factura_gas', 'objetos_dejados' => 'Reloj']])->assertOk()
            ->assertJsonPath('message', 'Garantía registrada. Se avisó al cliente por correo.');
        $g = $this->pedido->garantia()->first();
        $this->assertSame('carnet_factura_gas', $g->tipo_documento);
        $this->assertSame($this->admin->id, $g->registrada_por);
        Notification::assertSentTo($this->cliente, \App\Notifications\PedidoModificado::class, fn ($n) => $n->titulo === 'Registro de tu garantía' && $n->cambios[0][1] === 'Sin registrar');
    }
}
