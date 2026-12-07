<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\BienvenidaUsuario;
use App\Notifications\ContrasenaCambiada;
use App\Notifications\CodigoRecuperacion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class AccesoTest extends TestCase
{
    use RefreshDatabase;

    public function test_registro_valida_y_envia_bienvenida(): void
    {
        Notification::fake();

        $this->postJson('/api/auth/registro', ['acepta_terminos' => true, 'name' => 'A1', 'email' => 'mal', 'telefono' => '123', 'password' => 'abcdefgh1', 'password_confirmation' => 'abcdefgh1'])
            ->assertUnprocessable()->assertJsonValidationErrors(['name', 'email', 'telefono', 'password']);

        $this->postJson('/api/auth/registro', ['acepta_terminos' => true, 
            'name' => 'Ana Pérez', 'email' => 'Ana@Correo.com', 'telefono' => '71234567',
            'password' => 'Secreta123', 'password_confirmation' => 'Secreta123',
        ])->assertCreated()->assertJsonPath('usuario.rol', 'cliente')->assertJsonStructure(['token']);

        Notification::assertSentTo(User::where('email', 'ana@correo.com')->first(), BienvenidaUsuario::class);
    }

    public function test_login_y_cuenta_desactivada(): void
    {
        User::factory()->create(['email' => 'luis@correo.com', 'password' => 'Clave12345']);
        User::factory()->create(['email' => 'off@correo.com', 'password' => 'Clave12345', 'activo' => false]);

        $this->postJson('/api/auth/login', ['acepta_terminos' => true, 'email' => 'luis@correo.com', 'password' => 'mala'])->assertUnprocessable();
        $this->postJson('/api/auth/login', ['acepta_terminos' => true, 'email' => 'off@correo.com', 'password' => 'Clave12345'])->assertUnprocessable();

        $token = $this->postJson('/api/auth/login', ['acepta_terminos' => true, 'email' => 'LUIS@correo.com', 'password' => 'Clave12345'])->assertOk()->json('token');
        $this->withToken($token)->getJson('/api/auth/yo')->assertOk()->assertJsonPath('email', 'luis@correo.com');
    }

    public function test_recuperar_contrasena_con_codigo(): void
    {
        Notification::fake();
        $usuario = User::factory()->create(['email' => 'rosa@correo.com', 'password' => 'Vieja12345']);

        $this->postJson('/api/auth/olvide-contrasena', ['email' => 'noexiste@correo.com'])->assertOk();
        $this->postJson('/api/auth/olvide-contrasena', ['email' => 'rosa@correo.com'])->assertOk();

        $codigo = null;
        Notification::assertSentTo($usuario, CodigoRecuperacion::class, function ($n) use (&$codigo) {
            $codigo = $n->codigo;

            return strlen($n->codigo) === 6;
        });

        // Código incorrecto: cuenta los intentos
        $malo = $codigo === '111111' ? '222222' : '111111';
        $this->postJson('/api/auth/verificar-codigo', ['email' => 'rosa@correo.com', 'codigo' => $malo])
            ->assertUnprocessable()->assertJsonValidationErrors('codigo');

        // Sin verificar no se puede cambiar
        $this->postJson('/api/auth/restablecer-contrasena', ['email' => 'rosa@correo.com', 'token_cambio' => 'x', 'password' => 'Nueva12345', 'password_confirmation' => 'Nueva12345'])
            ->assertUnprocessable();

        $permiso = $this->postJson('/api/auth/verificar-codigo', ['email' => 'rosa@correo.com', 'codigo' => $codigo])->assertOk()->json('token_cambio');

        // La contraseña debe tener mayúscula, minúscula, número y 8 caracteres
        $this->postJson('/api/auth/restablecer-contrasena', ['email' => 'rosa@correo.com', 'token_cambio' => $permiso, 'password' => 'nueva12345', 'password_confirmation' => 'nueva12345'])
            ->assertUnprocessable()->assertJsonValidationErrors('password');

        $this->postJson('/api/auth/restablecer-contrasena', ['email' => 'rosa@correo.com', 'token_cambio' => $permiso, 'password' => 'Nueva12345', 'password_confirmation' => 'Nueva12345'])
            ->assertOk();
        Notification::assertSentTo($usuario, ContrasenaCambiada::class);
        $this->assertDatabaseHas('cambios_contrasena', ['user_id' => $usuario->id, 'metodo' => 'recuperacion']);

        // El permiso no se puede volver a usar y la nueva contraseña funciona
        $this->postJson('/api/auth/restablecer-contrasena', ['email' => 'rosa@correo.com', 'token_cambio' => $permiso, 'password' => 'Otra12345A', 'password_confirmation' => 'Otra12345A'])
            ->assertUnprocessable();
        $this->postJson('/api/auth/login', ['acepta_terminos' => true, 'email' => 'rosa@correo.com', 'password' => 'Nueva12345'])->assertOk();
    }

    public function test_codigo_se_bloquea_tras_cinco_intentos(): void
    {
        Notification::fake();
        $usuario = User::factory()->create(['email' => 'eva@correo.com']);
        $this->postJson('/api/auth/olvide-contrasena', ['email' => 'eva@correo.com']);
        $codigo = null;
        Notification::assertSentTo($usuario, CodigoRecuperacion::class, function ($n) use (&$codigo) { $codigo = $n->codigo; return true; });

        $malo = $codigo === '111111' ? '222222' : '111111';
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/auth/verificar-codigo', ['email' => 'eva@correo.com', 'codigo' => $malo]);
        }
        $this->postJson('/api/auth/verificar-codigo', ['email' => 'eva@correo.com', 'codigo' => $codigo])->assertUnprocessable();
    }

    public function test_permisos_por_rol(): void
    {
        $cliente = User::factory()->create(['rol' => 'cliente']);
        $admin = User::factory()->create(['rol' => 'admin']);

        $this->getJson('/api/admin/materiales')->assertUnauthorized();
        $this->actingAs($cliente, 'sanctum')->getJson('/api/admin/materiales')->assertForbidden();
        $this->actingAs($admin, 'sanctum')->getJson('/api/admin/materiales')->assertOk();
        $this->actingAs($admin, 'sanctum')->getJson('/api/mis-pedidos')->assertForbidden();
    }
}
