<?php

namespace Tests\Feature;

use App\Models\Pedido;
use App\Models\Prenda;
use App\Models\User;
use App\Models\Vestimenta;
use App\Notifications\CodigoOtp;
use App\Services\Respaldo;
use App\Support\CodigoQr;
use Database\Seeders\CatalogoSeeder;
use Database\Seeders\NegocioSeeder;
use Database\Seeders\UsuarioSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Un solo negocio (sin comisión), ofertas, precio por talla, reserva del 30 % con OTP y QR, recibo, correcciones, respaldos y seguridad. */
class ReservasSeguridadTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $cliente;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        Storage::fake('public');
        Storage::fake('local');
        $this->seed([UsuarioSeeder::class, CatalogoSeeder::class, NegocioSeeder::class]);
        $this->admin = User::where('email', 'admin@folkcost.test')->first();
        $this->cliente = User::where('email', 'cliente@folkcost.test')->first();
    }

    /** Último código OTP enviado a un usuario. */
    private function codigo(User $u): string
    {
        $codigo = null;
        Notification::assertSentTo($u, CodigoOtp::class, function (CodigoOtp $n) use (&$codigo) {
            $codigo = $n->codigo;

            return true;
        });

        return (string) $codigo;
    }

    /** Una salida (1, 2 o 3) con al menos $n prendas disponibles de la talla. */
    private function salidaCon(Vestimenta $v, string $talla, int $n): int
    {
        foreach ([1, 2, 3] as $s) {
            if ((\App\Services\PedidoService::disponiblesPorTalla($v, $s)[$talla] ?? 0) >= $n) {
                return $s;
            }
        }
        $this->fail("No hay {$n} prendas talla {$talla} de {$v->nombre}");
    }

    private function alquiler(Vestimenta $v, array $tallas, int $salida): Pedido
    {
        $id = $this->actingAs($this->cliente, 'sanctum')->postJson('/api/mis-pedidos', [
            'vestimenta_id' => $v->id, 'salida' => $salida, 'tallas' => $tallas,
            'fecha_entrega' => now()->addDays(3)->toDateString(), 'fecha_devolucion' => now()->addDays(4)->toDateString(),
        ])->assertCreated()->json('pedido.id');

        return Pedido::find($id);
    }

    public function test_generador_qr_propio(): void
    {
        $this->assertCount(21, CodigoQr::matriz('A'));                       // versión 1
        $this->assertCount(57, CodigoQr::matriz(str_repeat('x', 210)));       // versión 10
        $m = CodigoQr::matriz('https://folkcost.bo');
        $this->assertTrue($m[0][0] && $m[0][6] && $m[6][0] && ! $m[1][1]);   // patrón buscador
        $this->assertStringStartsWith('data:image/svg+xml;base64,', CodigoQr::dataUri('hola'));
        $this->expectException(\InvalidArgumentException::class);
        CodigoQr::matriz(str_repeat('x', 300));
    }

    public function test_precio_por_talla_oferta_y_enteros(): void
    {
        $v = Vestimenta::where('nombre', 'Traje de Caporal')->first(); // 1ra salida Bs 100, L +5, XL +10, oferta 15 %
        $c = $this->postJson('/api/catalogo/cotizar', ['vestimenta_id' => $v->id, 'salida' => 1, 'tallas' => ['M' => 2, 'XL' => 1]])->assertOk()->json();
        $this->assertSame(15, $c['oferta']);
        $this->assertEquals(85, $c['precios_tallas']['M']);    // 100 − 15 %
        $this->assertEquals(94, $c['precios_tallas']['XL']);   // 110 − 15 % = 93,5 → 94
        $this->assertEquals(2 * 85 + 94, $c['monto_total']);
        $this->assertEquals(310 - 264, $c['descuento']);
        $this->assertEquals(ceil(264 * 0.30), $c['adelanto_minimo']);

        // La oferta vencida ya no se aplica
        $v->update(['oferta_hasta' => \App\Support\Hoy::inicio()->subDay()->toDateString()]);
        $this->assertEquals(100, $this->postJson('/api/catalogo/cotizar', ['vestimenta_id' => $v->id, 'salida' => 1, 'tallas' => ['M' => 1]])->json('monto_total'));

        // Validaciones: recargos de tallas de otra categoría, precios con centavos y oferta mayor al 90 %
        $this->actingAs($this->admin, 'sanctum')->putJson("/api/admin/vestimentas/{$v->id}", [
            'danza_id' => $v->danza_id, 'nombre' => $v->nombre, 'tipo' => 'Hombre', 'complejidad' => 'alta', 'costo_mano_obra' => 200, 'dias_confeccion' => 10,
            'precio_salida_1' => 100.5, 'precio_salida_2' => 80, 'precio_salida_3' => 60, 'oferta' => 95, 'recargo_tallas' => ['8' => 5],
            'receta' => [['material_id' => \App\Models\Material::first()->id, 'componente' => 'X', 'cantidad' => 1]],
        ])->assertUnprocessable()->assertJsonValidationErrors(['precio_salida_1', 'oferta', 'recargo_tallas']);
    }

    public function test_un_solo_negocio_sin_comision_y_evento_sin_duplicar(): void
    {
        // Ya no hay tiendas afiliadas ni comisión: el sistema es de un solo negocio
        $this->getJson('/api/tiendas')->assertNotFound();
        $this->assertFalse(\Illuminate\Support\Facades\Schema::hasTable('tiendas'));
        $this->assertFalse(\Illuminate\Support\Facades\Schema::hasColumn('pedidos', 'comision'));

        $v = Vestimenta::where('nombre', 'Traje de Moreno')->first();
        $v->update(['oferta' => 0]);
        $evento = \App\Models\Evento::where('activo', true)->first();
        $crear = fn (string $nombre) => Pedido::find($this->actingAs($this->cliente, 'sanctum')->postJson('/api/mis-pedidos', [
            'vestimenta_id' => $v->id, 'salida' => $this->salidaCon($v, 'M', 1), 'tallas' => ['M' => 1], 'evento' => $nombre,
            'fecha_entrega' => now()->addDays(3)->toDateString(), 'fecha_devolucion' => now()->addDays(4)->toDateString(),
        ])->assertCreated()->json('pedido.id'));

        // Escrito igual que un evento del calendario (sin importar mayúsculas) → se enlaza al evento, sin copiar el nombre
        $p = $crear(mb_strtoupper($evento->nombre));
        $this->assertSame($evento->id, $p->evento_id);
        $this->assertNull($p->otro_evento);
        $this->assertSame($evento->nombre, $p->evento);
        // Un evento que no está registrado → solo su nombre, sin evento_id
        $q = $crear('Aniversario del colegio Ayacucho');
        $this->assertNull($q->evento_id);
        $this->assertSame('Aniversario del colegio Ayacucho', $q->evento);
        // Buscar en el panel encuentra los dos casos
        $this->actingAs($this->admin, 'sanctum')->getJson('/api/admin/pedidos?q=ayacucho')->assertOk()->assertJsonPath('data.0.id', $q->id);
        $this->assertContains($p->id, array_column($this->actingAs($this->admin, 'sanctum')->getJson('/api/admin/pedidos?q='.urlencode($evento->nombre))->json('data'), 'id'));

        $mas = $this->actingAs($this->admin, 'sanctum')->getJson('/api/admin/reportes/mas-alquilados')->assertOk()->json('filas');
        $this->assertSame('Traje de Moreno', $mas[0]['traje']);
        $this->assertArrayNotHasKey('tienda', $mas[0]);
    }

    public function test_reserva_con_otp_qr_comprobante_y_recibo(): void
    {
        $v = Vestimenta::where('nombre', 'Traje de Diablada')->first(); // traje del propio negocio
        $p = $this->alquiler($v, ['M' => 1], $this->salidaCon($v, 'M', 1));
        // Sin adelanto no hay recibo
        $this->actingAs($this->cliente, 'sanctum')->getJson("/api/mis-pedidos/{$p->id}/recibo")->assertNotFound();
        $this->assertNull($this->actingAs($this->cliente, 'sanctum')->getJson("/api/mis-pedidos/{$p->id}")->json('pago'));

        // Pide el código, se equivoca y luego confirma
        $this->actingAs($this->cliente, 'sanctum')->postJson("/api/mis-pedidos/{$p->id}/reserva/codigo")->assertOk();
        $codigo = $this->codigo($this->cliente);
        $this->actingAs($this->cliente, 'sanctum')->postJson("/api/mis-pedidos/{$p->id}/reserva", ['codigo' => $codigo === '111111' ? '222222' : '111111'])
            ->assertUnprocessable()->assertJsonValidationErrors('codigo');
        $pago = $this->actingAs($this->cliente, 'sanctum')->postJson("/api/mis-pedidos/{$p->id}/reserva", ['codigo' => $codigo])->assertOk()->json('pago');
        $this->assertEquals($p->adelanto_requerido, $pago['monto_a_pagar']);
        // Se paga con el QR del negocio
        $this->assertSame(\App\Models\Configuracion::qrUrl(), $pago['qr_url']);
        // El código no se puede usar dos veces
        $this->actingAs($this->cliente, 'sanctum')->postJson("/api/mis-pedidos/{$p->id}/reserva", ['codigo' => $codigo])->assertUnprocessable();

        // Paga por QR y sube el comprobante con la hora: el adelanto queda registrado y la cita agendada
        $this->actingAs($this->cliente, 'sanctum')->post("/api/mis-pedidos/{$p->id}/comprobante",
            ['comprobante' => UploadedFile::fake()->image('pago.jpg', 400, 800), 'hora' => '23:00'], ['Accept' => 'application/json'])
            ->assertUnprocessable()->assertJsonValidationErrors('hora');
        $this->actingAs($this->cliente, 'sanctum')->post("/api/mis-pedidos/{$p->id}/comprobante",
            ['comprobante' => UploadedFile::fake()->image('pago.jpg', 400, 800), 'hora' => '11:00'], ['Accept' => 'application/json'])->assertOk();
        $p->refresh();
        // Queda por verificar: todavía no hay cobro ni recibo
        $this->assertSame('pendiente', $p->estado);
        $this->assertSame('pendiente', $p->comprobante_estado);
        $this->assertSame('11:00', $p->cita_en->timezone('America/La_Paz')->format('H:i'));
        $this->actingAs($this->cliente, 'sanctum')->getJson("/api/mis-pedidos/{$p->id}/recibo")->assertNotFound();
        $this->assertCount(1, $this->actingAs($this->admin, 'sanctum')->getJson('/api/admin/comprobantes-por-verificar?tipo=alquiler')->json());

        // El taller lo rechaza (falso) → el cliente sube otro → el taller lo aprueba
        $this->actingAs($this->admin, 'sanctum')->postJson("/api/admin/pedidos/{$p->id}/comprobante/rechazar", ['motivo' => 'El monto no coincide'])->assertOk();
        Notification::assertSentTo($this->cliente, \App\Notifications\ComprobanteRechazado::class);
        $this->assertSame('rechazado', $p->fresh()->comprobante_estado);
        $this->actingAs($this->cliente, 'sanctum')->post("/api/mis-pedidos/{$p->id}/comprobante",
            ['comprobante' => UploadedFile::fake()->image('pago2.jpg', 400, 800)], ['Accept' => 'application/json'])->assertOk();
        $this->actingAs($this->admin, 'sanctum')->postJson("/api/admin/pedidos/{$p->id}/comprobante/aprobar", ['referencia' => 'BISA-778899'])->assertOk();
        $p->refresh();
        $this->assertSame('reservado', $p->estado);
        $this->assertSame('aprobado', $p->comprobante_estado);
        $this->assertEquals($p->adelanto_requerido, $p->total_pagado);
        $this->assertSame('qr', $p->pagos->first()->metodo);
        Notification::assertSentTo($this->cliente, \App\Notifications\PagoRegistrado::class);
        // La foto solo la ven el dueño y el taller
        $this->actingAs($this->cliente, 'sanctum')->get("/api/comprobantes/{$p->id}")->assertOk();
        $otro = User::factory()->create();
        $this->actingAs($otro, 'sanctum')->get("/api/comprobantes/{$p->id}")->assertNotFound();
        $this->app['auth']->forgetGuards();
        $this->getJson("/api/comprobantes/{$p->id}")->assertUnauthorized();

        // Recibo con QR de verificación
        $recibo = $this->actingAs($this->cliente, 'sanctum')->getJson("/api/mis-pedidos/{$p->id}/recibo")->assertOk()->json();
        $this->assertStringStartsWith('data:image/svg+xml;base64,', $recibo['qr']);
        $this->assertEquals($p->adelanto_requerido, $recibo['total_pagado']);
        $this->assertContains('Carnet de identidad físico (original)', $recibo['requisitos_recojo']);
        parse_str(parse_url($recibo['verificacion'], PHP_URL_QUERY), $q);
        $this->app['auth']->forgetGuards();
        $this->getJson("/api/recibos/verificar/{$p->codigo}?f={$q['f']}")->assertOk()->assertJsonPath('valido', true)->assertJsonPath('reservado', true);
        $this->getJson("/api/recibos/verificar/{$p->codigo}?f=0000000000000000")->assertNotFound();
        $this->actingAs($otro, 'sanctum')->getJson("/api/mis-pedidos/{$p->id}/recibo")->assertNotFound();
    }

    public function test_corregir_estado_y_editar_entrega(): void
    {
        $v = Vestimenta::where('nombre', 'Traje de Caporal')->first();
        $p = $this->alquiler($v, ['M' => 1], $this->salidaCon($v, 'M', 1));
        $this->actingAs($this->admin, 'sanctum')->postJson("/api/admin/pedidos/{$p->id}/pagos", ['monto' => (int) $p->monto_total, 'metodo' => 'efectivo', 'fecha_pago' => \App\Support\Hoy::fecha()])->assertCreated();
        $this->actingAs($this->admin, 'sanctum')->patchJson("/api/admin/pedidos/{$p->id}/estado", ['estado' => 'entregado', 'recibido_por' => 'Juan 123', 'garantia' => ['tipo_documento' => 'carnet']])
            ->assertUnprocessable()->assertJsonValidationErrors('recibido_por');
        $this->actingAs($this->admin, 'sanctum')->patchJson("/api/admin/pedidos/{$p->id}/estado", ['estado' => 'entregado', 'recibido_por' => 'Juan Pérez', 'garantia' => ['tipo_documento' => 'carnet_factura_luz', 'monto_efectivo' => 50]])->assertOk();
        $this->assertSame('alquilada', $p->prendas()->first()->estado);

        // Editar el registro de la entrega
        $this->actingAs($this->admin, 'sanctum')->patchJson("/api/admin/pedidos/{$p->id}/entrega", ['entregado_en' => now()->addDay()->toIso8601String(), 'recibido_por' => 'Ana'])
            ->assertUnprocessable()->assertJsonValidationErrors('entregado_en');
        $this->actingAs($this->admin, 'sanctum')->patchJson("/api/admin/pedidos/{$p->id}/entrega", ['entregado_en' => now()->subSecond()->toIso8601String(), 'recibido_por' => 'Ana Pérez', 'motivo' => 'Recogió la hermana'])->assertOk();
        $this->assertSame('Ana Pérez', $p->fresh()->recibido_por);

        // Se marcó entregado por error → vuelve a reservado y las prendas a "reservada"
        $this->actingAs($this->admin, 'sanctum')->patchJson("/api/admin/pedidos/{$p->id}/corregir", ['motivo' => ''])->assertUnprocessable();
        $this->actingAs($this->admin, 'sanctum')->patchJson("/api/admin/pedidos/{$p->id}/corregir", ['motivo' => 'Se marcó por error'])->assertOk();
        $p->refresh();
        $this->assertSame('reservado', $p->estado);
        $this->assertNull($p->entregado_en);
        $this->assertSame('reservada', $p->prendas()->first()->estado);
        $this->assertStringContainsString('Corrección', $p->historial()->reorder()->latest('id')->value('comentario'));
        // Un pedido reservado no tiene corrección
        $this->actingAs($this->admin, 'sanctum')->patchJson("/api/admin/pedidos/{$p->id}/corregir", ['motivo' => 'Otra vez'])->assertUnprocessable();
    }

    public function test_otp_del_administrador_y_cambio_de_contrasena(): void
    {
        $r = $this->postJson('/api/auth/login', ['acepta_terminos' => true, 'email' => 'admin@folkcost.test', 'password' => 'Admin12345', 'dispositivo' => 'equipo-1'])->assertOk();
        $this->assertTrue($r->json('requiere_otp'));
        $this->assertNull($r->json('token'));
        $this->postJson('/api/auth/login/verificar', ['desafio' => 'falso', 'codigo' => '123456'])->assertUnprocessable();
        $token = $this->postJson('/api/auth/login/verificar', ['desafio' => $r->json('desafio'), 'codigo' => $this->codigo($this->admin),
            'dispositivo' => 'equipo-1', 'recordar_equipo' => true])->assertOk()->json('token');
        $this->assertNotEmpty($token);

        // En el mismo equipo ya no pide código; en otro sí
        $this->assertNotNull($this->postJson('/api/auth/login', ['acepta_terminos' => true, 'email' => 'admin@folkcost.test', 'password' => 'Admin12345', 'dispositivo' => 'equipo-1'])->json('token'));
        $this->assertTrue($this->postJson('/api/auth/login', ['acepta_terminos' => true, 'email' => 'admin@folkcost.test', 'password' => 'Admin12345', 'dispositivo' => 'equipo-2'])->json('requiere_otp'));

        // Cambiar contraseña y correo piden código
        $this->actingAs($this->cliente, 'sanctum')->putJson('/api/auth/contrasena', ['password_actual' => 'Cliente12345', 'password' => 'Nueva12345', 'password_confirmation' => 'Nueva12345'])
            ->assertUnprocessable()->assertJsonValidationErrors('codigo');
        $this->actingAs($this->cliente, 'sanctum')->postJson('/api/auth/otp', ['proposito' => 'cambiar_contrasena'])->assertOk();
        $this->actingAs($this->cliente, 'sanctum')->putJson('/api/auth/contrasena', ['password_actual' => 'Cliente12345', 'password' => 'Nueva12345',
            'password_confirmation' => 'Nueva12345', 'codigo' => $this->codigo($this->cliente)])->assertOk();
        $this->actingAs($this->cliente, 'sanctum')->putJson('/api/auth/perfil', ['email' => 'nuevo@correo.com', 'codigo' => '000000'])->assertUnprocessable();
        $this->assertSame('cliente@folkcost.test', $this->cliente->fresh()->email);

        // El rol no se puede cambiar desde el perfil
        $this->actingAs($this->cliente, 'sanctum')->putJson('/api/auth/perfil', ['rol' => 'admin', 'name' => 'Cliente de prueba'])->assertOk();
        $this->assertSame('cliente', $this->cliente->fresh()->rol);
    }

    public function test_eventos_carrusel_y_configuracion_qr(): void
    {
        $this->assertNotEmpty($this->getJson('/api/eventos')->json());
        $this->assertCount(3, $this->getJson('/api/carrusel')->json());

        $this->actingAs($this->admin, 'sanctum')->post('/api/admin/eventos', ['nombre' => 'Entrada', 'fecha_inicio' => \App\Support\Hoy::inicio()->subDay()->toDateString(), 'ciudad' => 'La Paz',
            'fecha_fin' => \App\Support\Hoy::inicio()->subDays(3)->toDateString()], ['Accept' => 'application/json'])->assertUnprocessable()->assertJsonValidationErrors(['fecha_inicio', 'fecha_fin']);
        $this->actingAs($this->admin, 'sanctum')->post('/api/admin/eventos', ['nombre' => 'Entrada de El Alto', 'fecha_inicio' => now()->addDays(10)->toDateString(), 'ciudad' => 'El Alto'],
            ['Accept' => 'application/json'])->assertCreated();

        $this->actingAs($this->admin, 'sanctum')->post('/api/admin/carrusel', ['imagen' => UploadedFile::fake()->image('a.jpg', 400, 200), 'titulo' => 'Hola',
            'boton' => 'Ir', 'enlace' => 'https://sitio-malo.com'], ['Accept' => 'application/json'])->assertUnprocessable()->assertJsonValidationErrors(['imagen', 'enlace']);
        $this->actingAs($this->admin, 'sanctum')->post('/api/admin/carrusel', ['imagen' => UploadedFile::fake()->image('a.jpg', 1600, 600), 'titulo' => 'Ofertas de Gran Poder',
            'boton' => 'Ver', 'enlace' => '/catalogo?ofertas=1'], ['Accept' => 'application/json'])->assertCreated();
        $this->assertCount(4, $this->getJson('/api/carrusel')->json());

        $this->actingAs($this->admin, 'sanctum')->post('/api/admin/configuracion/qr', ['qr' => UploadedFile::fake()->image('qr.png', 100, 100)], ['Accept' => 'application/json'])
            ->assertUnprocessable();
        $this->actingAs($this->admin, 'sanctum')->post('/api/admin/configuracion/qr', ['qr' => UploadedFile::fake()->image('qr.png', 400, 400)], ['Accept' => 'application/json'])->assertOk();
        $this->assertNotNull($this->getJson('/api/configuracion')->json('qr_url'));
    }

    public function test_respaldo_y_restauracion(): void
    {
        $this->actingAs($this->admin, 'sanctum')->postJson('/api/admin/respaldos')->assertCreated();
        $lista = $this->actingAs($this->admin, 'sanctum')->getJson('/api/admin/respaldos')->assertOk()->json('respaldos');
        $this->assertCount(1, $lista);
        $archivo = $lista[0]['archivo'];
        $this->actingAs($this->admin, 'sanctum')->get("/api/admin/respaldos/{$archivo}")->assertOk();
        $this->actingAs($this->cliente, 'sanctum')->get("/api/admin/respaldos/{$archivo}")->assertForbidden();

        // Se borran datos por error y se recuperan con el respaldo
        $antes = \App\Models\Evento::count();
        \App\Models\Evento::query()->delete();
        Vestimenta::query()->update(['precio_salida_1' => 1]);
        app(Respaldo::class)->restaurar($archivo);
        $this->assertSame($antes, \App\Models\Evento::count());
        $this->assertEquals(100, Vestimenta::where('nombre', 'Traje de Caporal')->value('precio_salida_1'));
        $this->assertTrue(User::where('email', 'admin@folkcost.test')->exists());
    }

    public function test_seguridad_sin_ip_y_encabezados(): void
    {
        $this->assertFalse(Schema::hasColumn('accesos', 'ip'));
        $this->assertFalse(Schema::hasColumn('consultas', 'ip'));
        $this->assertFalse(Schema::hasColumn('cambios_contrasena', 'ip'));
        $r = $this->getJson('/api/configuracion');
        $r->assertHeader('X-Content-Type-Options', 'nosniff')->assertHeader('X-Frame-Options', 'DENY');
        $this->assertArrayNotHasKey('qr_pago', $r->json());
        // El cliente no puede entrar al panel ni cambiar precios
        $this->actingAs($this->cliente, 'sanctum')->getJson('/api/admin/configuracion')->assertForbidden();
        $this->actingAs($this->cliente, 'sanctum')->postJson('/api/admin/eventos', [])->assertForbidden();
    }

    public function test_finalizar_reserva_envia_cita_y_adelantos_qr_solo_lectura(): void
    {
        $v = Vestimenta::where('nombre', 'Traje de Caporal')->first();
        $p = $this->alquiler($v, ['M' => 1], $this->salidaCon($v, 'M', 1));
        // Sin confirmar ni comprobante no se puede finalizar
        $this->actingAs($this->cliente, 'sanctum')->postJson("/api/mis-pedidos/{$p->id}/finalizar", ['hora' => '10:00'])->assertUnprocessable();

        $this->actingAs($this->cliente, 'sanctum')->postJson("/api/mis-pedidos/{$p->id}/reserva/codigo")->assertOk();
        $this->actingAs($this->cliente, 'sanctum')->postJson("/api/mis-pedidos/{$p->id}/reserva", ['codigo' => $this->codigo($this->cliente)])->assertOk();
        $this->actingAs($this->cliente, 'sanctum')->post("/api/mis-pedidos/{$p->id}/comprobante",
            ['comprobante' => UploadedFile::fake()->image('pago.jpg', 400, 800)], ['Accept' => 'application/json'])->assertOk();

        $this->assertContains('09:00', $this->actingAs($this->cliente, 'sanctum')->getJson('/api/mis-pedidos/horas-cita')->json());
        $this->actingAs($this->cliente, 'sanctum')->postJson("/api/mis-pedidos/{$p->id}/finalizar", ['hora' => '23:00'])->assertUnprocessable()->assertJsonValidationErrors('hora');
        $this->actingAs($this->cliente, 'sanctum')->postJson("/api/mis-pedidos/{$p->id}/finalizar", ['hora' => '10:30'])->assertOk();
        $p->refresh();
        $this->assertSame('10:30', $p->cita_en->timezone('America/La_Paz')->format('H:i'));
        $this->assertSame($p->fecha_entrega->toDateString(), $p->cita_en->timezone('America/La_Paz')->toDateString());
        Notification::assertSentTo($this->cliente, \App\Notifications\CitaRecojo::class, function ($n) {
            $correo = $n->toMail($this->cliente);
            $this->assertNotEmpty($correo->rawAttachments);
            $this->assertStringContainsString('BEGIN:VCALENDAR', $correo->rawAttachments[0]['data']);

            return true;
        });
        Notification::assertSentTo($this->admin, \App\Notifications\CitaRecojo::class);

        // El taller aprueba el comprobante y el adelanto aparece en el registro de solo lectura
        $this->actingAs($this->admin, 'sanctum')->postJson("/api/admin/pedidos/{$p->id}/comprobante/aprobar", [])->assertOk();
        $r = $this->actingAs($this->admin, 'sanctum')->getJson('/api/admin/pagos')->assertOk();
        $this->assertSame('Cliente de prueba', $r->json('pagos.data.0.pedido.cliente.name'));
        $this->assertEquals($p->adelanto_requerido, $r->json('pagos.data.0.monto'));
        $this->actingAs($this->admin, 'sanctum')->putJson('/api/admin/pagos', [])->assertStatus(405);
        $this->actingAs($this->admin, 'sanctum')->deleteJson('/api/admin/pagos')->assertStatus(405);
        $this->actingAs($this->cliente, 'sanctum')->getJson('/api/admin/pagos')->assertForbidden();
    }

    public function test_terminos_obligatorios_y_recargo_por_atraso(): void
    {
        $this->postJson('/api/auth/login', ['email' => 'cliente@folkcost.test', 'password' => 'Cliente12345'])
            ->assertUnprocessable()->assertJsonValidationErrors('acepta_terminos');
        $this->postJson('/api/auth/registro', ['name' => 'Ana Pérez', 'email' => 'ana@correo.com', 'telefono' => '71112233', 'password' => 'Clave12345', 'password_confirmation' => 'Clave12345'])
            ->assertUnprocessable()->assertJsonValidationErrors('acepta_terminos');
        $this->postJson('/api/auth/login', ['acepta_terminos' => true, 'email' => 'cliente@folkcost.test', 'password' => 'Cliente12345'])->assertOk();
        $this->assertNotNull($this->cliente->fresh()->terminos_aceptados_en);

        // Devolución atrasada: recargo del 10 % del total
        $v = Vestimenta::where('nombre', 'Traje de Moreno')->first();
        $v->update(['oferta' => 0]);
        $p = $this->alquiler($v, ['M' => 1], $this->salidaCon($v, 'M', 1));
        $this->actingAs($this->admin, 'sanctum')->postJson("/api/admin/pedidos/{$p->id}/pagos", ['monto' => (int) $p->monto_total, 'metodo' => 'efectivo', 'fecha_pago' => \App\Support\Hoy::fecha()])->assertCreated();
        $this->actingAs($this->admin, 'sanctum')->patchJson("/api/admin/pedidos/{$p->id}/estado", ['estado' => 'entregado', 'recibido_por' => 'Juan Pérez', 'garantia' => ['tipo_documento' => 'carnet_factura_luz', 'monto_efectivo' => 50]])->assertOk();
        \Illuminate\Support\Carbon::setTestNow(now()->addDays(6));
        $this->assertSame('devolucion', $p->fresh()->atraso);
        $this->assertEquals(round($p->monto_total * 0.10), $p->fresh()->recargo_atraso_estimado);
        $this->actingAs($this->admin, 'sanctum')->patchJson("/api/admin/pedidos/{$p->id}/estado", ['estado' => 'devuelto'])->assertOk();
        $p->refresh();
        $this->assertEquals(round($p->monto_total * 0.10), $p->recargo_atraso);
        $this->assertEquals($p->recargo_atraso, $p->saldo);
        // Si se corrige la devolución, el recargo se quita
        $this->actingAs($this->admin, 'sanctum')->patchJson("/api/admin/pedidos/{$p->id}/corregir", ['motivo' => 'Se registró por error'])->assertOk();
        $this->assertEquals(0, $p->fresh()->recargo_atraso);
        \Illuminate\Support\Carbon::setTestNow();
    }
}
