<?php

namespace Tests\Feature;

use App\Models\Acceso;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class AccesosTest extends TestCase
{
    use RefreshDatabase;

    private function entrar(string $email, string $clave): string
    {
        $r = $this->withHeader('User-Agent', 'Mozilla/5.0 (Windows NT 10.0) Chrome/131.0 Safari/537.36')
            ->postJson('/api/auth/login', ['acepta_terminos' => true, 'email' => $email, 'password' => $clave]);
        if ($r->json('requiere_otp')) {
            // El administrador confirma con el código OTP que llegó a su correo
            $codigo = null;
            Notification::assertSentTo(User::where('email', $email)->first(), \App\Notifications\CodigoOtp::class, function ($n) use (&$codigo) {
                $codigo = $n->codigo;

                return true;
            });
            $r = $this->postJson('/api/auth/login/verificar', ['desafio' => $r->json('desafio'), 'codigo' => $codigo]);
        }

        return $r->json('token') ?? '';
    }

    public function test_registra_ingreso_actividad_y_salida(): void
    {
        $u = User::factory()->create(['email' => 'ana@gmail.com', 'password' => 'Clave2026x']);

        $this->postJson('/api/auth/login', ['acepta_terminos' => true, 'email' => 'ana@gmail.com', 'password' => 'mala']);
        $this->assertDatabaseHas('accesos', ['user_id' => $u->id, 'resultado' => 'fallido']);

        $token = $this->entrar('ana@gmail.com', 'Clave2026x');
        $acceso = Acceso::where('resultado', 'exitoso')->first();
        $this->assertSame('Chrome · Windows', $acceso->navegador);
        $this->assertNull($acceso->salida_en);

        // Cierra la página: queda la hora de salida
        $this->postJson('/api/auth/salida', ['token' => $token])->assertNoContent();
        $this->assertSame('cierre_pagina', $acceso->fresh()->tipo_salida);

        // Si vuelve enseguida (recargó), es la misma visita
        $this->app['auth']->forgetGuards();
        $this->withToken($token)->postJson('/api/auth/actividad')->assertNoContent();
        $this->assertNull($acceso->fresh()->salida_en);
        $this->assertSame(1, Acceso::where('resultado', 'exitoso')->count());

        // Cierra sesión
        $this->app['auth']->forgetGuards();
        $this->withToken($token)->postJson('/api/auth/logout')->assertOk();
        $this->assertSame('cerrar_sesion', $acceso->fresh()->tipo_salida);
    }

    public function test_inactividad_abre_una_visita_nueva(): void
    {
        User::factory()->create(['email' => 'luis@gmail.com', 'password' => 'Clave2026x']);
        $token = $this->entrar('luis@gmail.com', 'Clave2026x');
        Acceso::query()->update(['ingreso_en' => now()->subHours(2), 'ultima_actividad_en' => now()->subHour()]);

        $this->app['auth']->forgetGuards();
        $this->withToken($token)->postJson('/api/auth/actividad')->assertNoContent();

        $this->assertSame('inactividad', Acceso::orderBy('id')->first()->tipo_salida);
        $this->assertSame('sesion_recordada', Acceso::orderByDesc('id')->first()->metodo);
    }

    public function test_reporte_de_accesos(): void
    {
        Notification::fake();
        $admin = User::factory()->create(['rol' => 'admin', 'email' => 'jefe@gmail.com', 'password' => 'Clave2026x']);
        $this->entrar('jefe@gmail.com', 'Clave2026x');
        $this->postJson('/api/auth/login', ['acepta_terminos' => true, 'email' => 'nadie@gmail.com', 'password' => 'x']);

        $this->actingAs($admin, 'sanctum');
        $lista = $this->getJson('/api/admin/accesos')->assertOk();
        $this->assertSame(2, $lista->json('total'));
        $this->getJson('/api/admin/accesos?resultado=no_exitoso')->assertOk()->assertJsonPath('total', 1);

        $resumen = $this->getJson('/api/admin/accesos/resumen')->assertOk();
        $this->assertSame(1, $resumen->json('ingresos'));
        $this->assertSame(1, $resumen->json('fallidos'));
        $this->assertCount(24, $resumen->json('por_hora'));

        $csv = $this->get('/api/admin/accesos/exportar')->assertOk()->streamedContent();
        $this->assertStringContainsString('jefe@gmail.com', $csv);

        $cliente = User::factory()->create();
        $this->actingAs($cliente, 'sanctum')->getJson('/api/admin/accesos')->assertForbidden();
    }
}
