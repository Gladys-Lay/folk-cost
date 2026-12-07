<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\CodigoRecuperacion;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;

class CorreoBrevoTest extends TestCase
{
    use RefreshDatabase;

    public function test_envia_por_la_api_de_brevo(): void
    {
        config(['mail.default' => 'brevo', 'mail.mailers.brevo.key' => 'xkeysib-prueba', 'mail.from.address' => 'delaymet17@gmail.com']);
        Http::fake(['api.brevo.com/*' => Http::response(['messageId' => 'abc'], 201)]);

        $usuario = User::factory()->create(['email' => 'ana@gmail.com', 'name' => 'Ana']);
        $usuario->notify(new CodigoRecuperacion('123456'));

        Http::assertSent(fn ($r) => $r->url() === 'https://api.brevo.com/v3/smtp/email'
            && $r->header('api-key')[0] === 'xkeysib-prueba'
            && $r['to'][0]['email'] === 'ana@gmail.com'
            && $r['sender']['email'] === 'delaymet17@gmail.com'
            && str_contains($r['htmlContent'], '1 2 3 4 5 6'));
    }

    public function test_si_brevo_falla_el_registro_sigue_funcionando(): void
    {
        config(['mail.default' => 'brevo', 'mail.mailers.brevo.key' => 'xkeysib-mala']);
        Http::fake(['api.brevo.com/*' => Http::response(['message' => 'Key not found'], 401)]);

        $this->postJson('/api/auth/registro', ['acepta_terminos' => true, 
            'name' => 'Luis Choque', 'email' => 'luis@gmail.com', 'telefono' => '71234567',
            'password' => 'Clave2026x', 'password_confirmation' => 'Clave2026x',
        ])->assertCreated();
    }
}
