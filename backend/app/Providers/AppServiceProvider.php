<?php

namespace App\Providers;

use App\Models\Configuracion;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use App\Mail\BrevoTransport;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        // Parámetros del negocio guardados en el panel (Configuración). Si la base aún no existe, se usan los de config/folkcost.php.
        try {
            Configuracion::aplicar();
        } catch (\Throwable) {
        }

        // Permite MAIL_MAILER=brevo (envío de correos con la clave API de Brevo)
        Mail::extend('brevo', fn (array $config) => new BrevoTransport((string) ($config['key'] ?? '')));

        // Límites de intentos para evitar ataques de fuerza bruta y abuso del envío de correos.
        $demasiados = fn (string $texto) => fn (Request $request, array $headers) => response()->json(['message' => $texto], 429, $headers);

        RateLimiter::for('login', fn (Request $request) => Limit::perMinute(6)
            ->by(mb_strtolower((string) $request->input('email')).'|'.$request->ip())
            ->response($demasiados('Demasiados intentos de inicio de sesión. Espera un minuto e inténtalo de nuevo.')));

        RateLimiter::for('correos', fn (Request $request) => Limit::perMinute(5)
            ->by($request->path().'|'.$request->ip())
            ->response($demasiados('Demasiadas solicitudes. Espera un minuto e inténtalo de nuevo.')));

        RateLimiter::for('codigos', fn (Request $request) => Limit::perMinute(10)
            ->by(mb_strtolower((string) $request->input('email')).'|'.$request->ip())
            ->response($demasiados('Demasiados intentos. Espera un minuto e inténtalo de nuevo.')));

        // Envío de códigos OTP: 3 por minuto por usuario (o por desafío de ingreso)
        RateLimiter::for('otp', fn (Request $request) => Limit::perMinute(3)
            ->by(($request->user()?->id ?? (string) $request->input('desafio')).'|'.$request->ip())
            ->response($demasiados('Ya te enviamos un código hace poco. Espera un minuto antes de pedir otro.')));

        RateLimiter::for('cotizar', fn (Request $request) => Limit::perMinute(120)->by($request->ip()));
    }
}
