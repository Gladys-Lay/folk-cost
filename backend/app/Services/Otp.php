<?php

namespace App\Services;

use App\Models\CodigoVerificacion;
use App\Models\User;
use App\Notifications\CodigoOtp;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/**
 * Códigos OTP (de un solo uso) de 6 dígitos que llegan por correo con un mensaje de alerta.
 * Se piden para: confirmar una reserva, cambiar la contraseña, cambiar el correo y el ingreso del
 * administrador desde un equipo nuevo. El código se guarda cifrado, vence en 10 minutos y admite 5 intentos.
 */
class Otp
{
    public const PROPOSITOS = [
        'confirmar_reserva' => 'confirmar la reserva',
        'cambiar_contrasena' => 'cambiar tu contraseña',
        'cambiar_correo' => 'cambiar tu correo',
        'ingreso_admin' => 'ingresar al panel administrativo desde un equipo nuevo',
    ];

    /** Envía un código nuevo (anula los anteriores del mismo propósito). Devuelve los minutos de vigencia. */
    public function enviar(User $usuario, string $proposito, string $detalle = ''): int
    {
        $minutos = (int) config('folkcost.seguridad.codigo_otp_minutos', 10);
        $usuario->codigosVerificacion()->where('proposito', $proposito)->whereNull('usado_en')->update(['usado_en' => now()]);

        $codigo = (string) random_int(100000, 999999);
        $usuario->codigosVerificacion()->create([
            'proposito' => $proposito,
            'codigo' => Hash::make($codigo),
            'expira_en' => now()->addMinutes($minutos),
        ]);
        Notificador::enviar($usuario, new CodigoOtp($codigo, self::PROPOSITOS[$proposito] ?? $proposito, $detalle, $minutos));

        return $minutos;
    }

    /** Comprueba el código; si es correcto lo marca como usado. Si no, lanza un error con los intentos que quedan. */
    public function verificar(User $usuario, string $proposito, ?string $codigo): void
    {
        if (! preg_match('/^\d{6}$/', (string) $codigo)) {
            throw ValidationException::withMessages(['codigo' => 'Escribe el código de 6 dígitos que te enviamos por correo.']);
        }
        $registro = $usuario->codigosVerificacion()->where('proposito', $proposito)->whereNull('usado_en')->latest('id')->first();
        if (! $registro || ! $registro->vigente()) {
            throw ValidationException::withMessages(['codigo' => 'El código venció o ya no es válido. Pide uno nuevo.']);
        }
        if (! Hash::check($codigo, $registro->codigo)) {
            $registro->increment('intentos');
            $quedan = CodigoVerificacion::MAX_INTENTOS - $registro->intentos;
            throw ValidationException::withMessages(['codigo' => $quedan > 0
                ? "El código no es correcto. Te quedan {$quedan} intento(s)."
                : 'Agotaste los intentos. Pide un código nuevo.']);
        }
        $registro->update(['verificado_en' => now(), 'usado_en' => now()]);
    }
}
