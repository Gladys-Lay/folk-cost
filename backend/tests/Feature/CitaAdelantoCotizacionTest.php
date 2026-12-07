<?php

namespace Tests\Feature;

use App\Models\Cotizacion;
use App\Models\Material;
use App\Models\User;
use App\Models\Vestimenta;
use App\Notifications\CitaCotizacion;
use Database\Seeders\CatalogoSeeder;
use Database\Seeders\UsuarioSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CitaAdelantoCotizacionTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $cliente;
    private Cotizacion $cot;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        Storage::fake('local');
        $this->seed([UsuarioSeeder::class, CatalogoSeeder::class]);
        Material::query()->update(['stock' => 5000]);
        $this->admin = User::where('rol', 'admin')->first();
        $this->cliente = User::where('email', 'cliente@folkcost.test')->first();
        $caporal = Vestimenta::where('nombre', 'Traje de Caporal')->first();
        $id = $this->actingAs($this->cliente, 'sanctum')->postJson('/api/mis-pedidos/cotizaciones', [
            'vestimenta_id' => $caporal->id, 'tallas' => ['M' => 24], 'nombre_grupo' => 'Fraternidad', 'evento' => 'Gran Poder',
            'fecha_requerida' => now()->addDays($caporal->dias_confeccion + 10)->toDateString(),
        ])->assertCreated()->json('cotizacion.id');
        $this->cot = Cotizacion::find($id);
    }

    private function proximoDiaHabil(): string
    {
        $d = now(config('folkcost.zona_horaria'))->addDays(2);
        while ($d->isSunday()) {
            $d->addDay();
        }

        return $d->toDateString();
    }

    public function test_cliente_agenda_cita_y_le_llega_el_correo(): void
    {
        $url = "/api/mis-pedidos/cotizaciones/{$this->cot->id}/cita";
        $this->actingAs($this->cliente, 'sanctum')->postJson($url, ['fecha' => $this->proximoDiaHabil(), 'hora' => '07:00'])
            ->assertUnprocessable()->assertJsonValidationErrors('hora');
        $domingo = Carbon::now(config('folkcost.zona_horaria'))->next(Carbon::SUNDAY)->toDateString();
        $this->actingAs($this->cliente, 'sanctum')->postJson($url, ['fecha' => $domingo, 'hora' => '10:00'])->assertUnprocessable();

        $r = $this->actingAs($this->cliente, 'sanctum')->postJson($url, ['fecha' => $this->proximoDiaHabil(), 'hora' => '10:30'])->assertOk();
        $this->assertSame('pendiente', $r->json('cotizacion.cita_estado'));
        $this->assertSame('10:30', $this->cot->refresh()->cita_en->timezone(config('folkcost.zona_horaria'))->format('H:i'));
        Notification::assertSentTo($this->cliente, CitaCotizacion::class);
        Notification::assertSentTo($this->admin, CitaCotizacion::class);

        // Otro cliente no la ve; el taller marca la asistencia
        $otro = User::factory()->create(['rol' => 'cliente']);
        $this->actingAs($otro, 'sanctum')->postJson($url, ['fecha' => $this->proximoDiaHabil(), 'hora' => '10:30'])->assertNotFound();
        $this->actingAs($this->admin, 'sanctum')->postJson("/api/admin/cotizaciones/{$this->cot->id}/cita", ['estado' => 'atendida'])->assertOk();
        $this->actingAs($this->cliente, 'sanctum')->postJson($url, ['fecha' => $this->proximoDiaHabil(), 'hora' => '11:00'])->assertUnprocessable();
    }

    public function test_adelanto_solo_con_precio_final_y_recibo_despues_del_pago(): void
    {
        $base = "/api/mis-pedidos/cotizaciones/{$this->cot->id}";
        $foto = fn () => UploadedFile::fake()->image('pago.jpg');

        // Sin precio final no hay adelanto ni recibo
        $this->actingAs($this->cliente, 'sanctum')->post("$base/adelanto", ['comprobante' => $foto(), 'confirmo' => '1'], ['Accept' => 'application/json'])->assertUnprocessable();
        $this->actingAs($this->cliente, 'sanctum')->getJson("$base/recibo-adelanto")->assertNotFound();

        $this->actingAs($this->admin, 'sanctum')->postJson("/api/admin/cotizaciones/{$this->cot->id}/enviar", [])->assertOk();

        // Debe confirmar que está seguro
        $this->actingAs($this->cliente, 'sanctum')->post("$base/adelanto", ['comprobante' => $foto()], ['Accept' => 'application/json'])
            ->assertUnprocessable()->assertJsonValidationErrors('confirmo');

        $this->actingAs($this->cliente, 'sanctum')->post("$base/adelanto", ['comprobante' => $foto(), 'confirmo' => '1'], ['Accept' => 'application/json'])->assertOk();
        $cot = $this->cot->refresh();
        $esperado = (int) ceil(round($cot->monto_total * 0.30, 2));
        $this->assertSame('aceptada', $cot->estado);
        $this->assertEquals($esperado, $cot->adelanto_monto);
        $pedido = $cot->pedido;
        $this->assertSame('reservado', $pedido->estado);
        $this->assertEquals($esperado, $pedido->total_pagado);
        $this->assertSame('qr', $pedido->pagos->first()->metodo);

        // No se paga dos veces
        $this->actingAs($this->cliente, 'sanctum')->post("$base/adelanto", ['comprobante' => $foto(), 'confirmo' => '1'], ['Accept' => 'application/json'])->assertUnprocessable();

        // Recibo con QR verificable
        $recibo = $this->actingAs($this->cliente, 'sanctum')->getJson("$base/recibo-adelanto")->assertOk()
            ->assertJsonPath('adelanto', $esperado)->assertJsonPath('numero', $cot->codigo.'-A')->json();
        $this->assertStringStartsWith('data:image/svg+xml', $recibo['qr']);
        parse_str(parse_url($recibo['verificacion'], PHP_URL_QUERY), $q);
        $this->getJson("/api/recibos/verificar/{$cot->codigo}?f={$q['f']}")->assertOk()->assertJsonPath('valido', true);
        $this->getJson("/api/recibos/verificar/{$cot->codigo}?f=falsa")->assertNotFound();

        // La foto del pago: el dueño y el taller sí, otro no
        $this->actingAs($this->cliente, 'sanctum')->get("/api/comprobantes/cotizacion/{$cot->id}")->assertOk();
        $this->actingAs($this->admin, 'sanctum')->get("/api/comprobantes/cotizacion/{$cot->id}")->assertOk();
        $this->actingAs(User::factory()->create(['rol' => 'cliente']), 'sanctum')->get("/api/comprobantes/cotizacion/{$cot->id}")->assertNotFound();
        $this->assertArrayNotHasKey('adelanto_comprobante', $cot->toArray());
    }
}
