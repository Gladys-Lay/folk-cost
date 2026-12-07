<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\CambioContrasena;
use App\Models\CodigoVerificacion;
use App\Models\User;
use App\Notifications\BienvenidaUsuario;
use App\Notifications\CodigoRecuperacion;
use App\Notifications\ContrasenaCambiada;
use App\Models\DispositivoConfianza;
use App\Services\Notificador;
use App\Services\Otp;
use Illuminate\Support\Facades\Crypt;
use App\Services\RegistroAccesos;
use Laravel\Sanctum\PersonalAccessToken;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as ReglaPassword;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function __construct(private RegistroAccesos $accesos, private Otp $otp) {}

    private function reglaPassword(): ReglaPassword
    {
        // Mínimo 8 caracteres, con mayúscula, minúscula y número.
        return ReglaPassword::min(8)->mixedCase()->numbers();
    }

    /** POST /api/auth/registro — crea una cuenta de cliente y envía la bienvenida. */
    public function registro(Request $request): JsonResponse
    {
        $datos = $request->validate([
            'name' => ['required', 'string', 'min:3', 'max:120', 'regex:/^[\pL\s\.\'-]+$/u'],
            'email' => ['required', 'email:rfc', 'max:150', 'unique:users,email'],
            'telefono' => ['required', 'regex:/^[67]\d{7}$/'],
            'password' => ['required', 'confirmed', $this->reglaPassword()],
            'acepta_terminos' => ['accepted'],
        ], [
            'acepta_terminos.accepted' => 'Debes aceptar los términos y condiciones.',
            'name.regex' => 'El nombre solo puede tener letras y espacios.',
            'telefono.regex' => 'El celular debe tener 8 dígitos y empezar con 6 o 7.',
        ]);

        $datos['email'] = Str::lower($datos['email']);
        unset($datos['acepta_terminos']);
        $usuario = User::create($datos + ['rol' => User::ROL_CLIENTE, 'terminos_aceptados_en' => now()]);
        Notificador::enviar($usuario, new BienvenidaUsuario);

        $nuevo = $usuario->createToken('web');
        $this->accesos->ingreso($usuario, $request, $nuevo->accessToken);

        return response()->json([
            'message' => 'Cuenta creada. Te enviamos un correo de bienvenida.',
            'token' => $nuevo->plainTextToken,
            'usuario' => $usuario,
        ], 201);
    }

    /** POST /api/auth/login */
    public function login(Request $request): JsonResponse
    {
        $datos = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
            'dispositivo' => ['nullable', 'string', 'max:64'],
            'acepta_terminos' => ['accepted'],
        ], ['acepta_terminos.accepted' => 'Para ingresar debes aceptar los términos y condiciones.']);

        $usuario = User::where('email', Str::lower($datos['email']))->first();

        if (! $usuario || ! Hash::check($datos['password'], $usuario->password)) {
            $this->accesos->intentoFallido($datos['email'], $usuario, $request);
            throw ValidationException::withMessages(['email' => 'El correo o la contraseña son incorrectos.']);
        }
        if (! $usuario->activo) {
            $this->accesos->intentoFallido($datos['email'], $usuario, $request, 'bloqueado');
            throw ValidationException::withMessages(['email' => 'Tu cuenta está desactivada. Comunícate con el taller.']);
        }

        $usuario->forceFill(['terminos_aceptados_en' => now()])->save();

        // El administrador, desde un equipo que no es de confianza, confirma con un código OTP enviado a su correo
        if ($usuario->rol === 'admin' && ! $this->equipoDeConfianza($usuario, $datos['dispositivo'] ?? null)) {
            $minutos = $this->otp->enviar($usuario, 'ingreso_admin', 'Si fuiste tú, escribe el código en la pantalla de ingreso.');

            return response()->json([
                'requiere_otp' => true,
                'desafio' => Crypt::encryptString(json_encode(['u' => $usuario->id, 'exp' => now()->addMinutes($minutos)->timestamp])),
                'correo' => Str::mask($usuario->email, '*', 2, max(1, strpos($usuario->email, '@') - 3)),
                'minutos' => $minutos,
            ]);
        }

        return $this->emitirToken($usuario, $request);
    }

    /** POST /api/auth/login/verificar — segundo paso del ingreso del administrador. */
    public function verificarIngreso(Request $request): JsonResponse
    {
        $datos = $request->validate([
            'desafio' => ['required', 'string'],
            'codigo' => ['required', 'string'],
            'dispositivo' => ['nullable', 'string', 'max:64'],
            'recordar_equipo' => ['boolean'],
        ]);
        $usuario = $this->usuarioDelDesafio($datos['desafio']);
        $this->otp->verificar($usuario, 'ingreso_admin', $datos['codigo']);

        if (($datos['recordar_equipo'] ?? false) && ! empty($datos['dispositivo'])) {
            DispositivoConfianza::updateOrCreate(
                ['user_id' => $usuario->id, 'huella' => DispositivoConfianza::huella($datos['dispositivo'])],
                ['navegador' => \App\Models\Acceso::describirNavegador((string) $request->userAgent()), 'ultimo_uso' => now()],
            );
        }

        return $this->emitirToken($usuario, $request);
    }

    /** POST /api/auth/login/reenviar — vuelve a enviar el código del ingreso. */
    public function reenviarIngreso(Request $request): JsonResponse
    {
        $usuario = $this->usuarioDelDesafio((string) $request->input('desafio'));
        $minutos = $this->otp->enviar($usuario, 'ingreso_admin', 'Si fuiste tú, escribe el código en la pantalla de ingreso.');

        return response()->json(['message' => "Te enviamos un código nuevo. Vence en {$minutos} minutos."]);
    }

    private function usuarioDelDesafio(string $desafio): User
    {
        try {
            $d = json_decode(Crypt::decryptString($desafio), true);
        } catch (\Throwable) {
            $d = null;
        }
        $usuario = is_array($d) && ($d['exp'] ?? 0) >= now()->timestamp ? User::find($d['u'] ?? 0) : null;
        if (! $usuario || ! $usuario->activo) {
            throw ValidationException::withMessages(['codigo' => 'El ingreso venció. Vuelve a escribir tu correo y contraseña.']);
        }

        return $usuario;
    }

    private function equipoDeConfianza(User $usuario, ?string $dispositivo): bool
    {
        if (! $dispositivo) {
            return false;
        }
        $equipo = DispositivoConfianza::where('user_id', $usuario->id)->where('huella', DispositivoConfianza::huella($dispositivo))->first();
        $equipo?->update(['ultimo_uso' => now()]);

        return (bool) $equipo;
    }

    private function emitirToken(User $usuario, Request $request): JsonResponse
    {
        $nuevo = $usuario->createToken('web');
        $this->accesos->ingreso($usuario, $request, $nuevo->accessToken);

        return response()->json([
            'token' => $nuevo->plainTextToken,
            'usuario' => $usuario,
        ]);
    }

    /** POST /api/auth/otp — envía un código para cambiar la contraseña o el correo. */
    public function pedirCodigo(Request $request): JsonResponse
    {
        $datos = $request->validate(['proposito' => ['required', 'in:cambiar_contrasena,cambiar_correo']]);
        $minutos = $this->otp->enviar($request->user(), $datos['proposito']);

        return response()->json(['message' => "Te enviamos un código a tu correo. Vence en {$minutos} minutos.", 'minutos' => $minutos]);
    }

    public function logout(Request $request): JsonResponse
    {
        $token = $request->user()->currentAccessToken();
        if ($token instanceof PersonalAccessToken) {
            $this->accesos->salida($token->id, 'cerrar_sesion');
        }
        $token->delete();

        return response()->json(['message' => 'Sesión cerrada.']);
    }

    /** El navegador avisa que se cerró la página. No cierra la sesión: solo anota la hora de salida. */
    public function salida(Request $request): JsonResponse
    {
        $token = PersonalAccessToken::findToken((string) $request->input('token'));
        if ($token) {
            $this->accesos->salida($token->id, 'cierre_pagina');
        }

        return response()->json(null, 204);
    }

    public function yo(Request $request): JsonResponse
    {
        return response()->json($request->user());
    }

    /*
     | RECUPERAR CONTRASEÑA EN 3 PASOS
     | 1) olvideContrasena:      el usuario escribe su correo y recibe un código de 6 dígitos.
     | 2) verificarCodigo:       escribe el código; si es correcto recibe un permiso temporal (token_cambio).
     | 3) restablecerContrasena: con ese permiso guarda su nueva contraseña.
     | Siempre se responde igual exista o no el correo, para no revelar qué correos están registrados.
     */

    public function olvideContrasena(Request $request): JsonResponse
    {
        $request->validate(['email' => ['required', 'email']]);

        $usuario = User::where('email', Str::lower($request->input('email')))->where('activo', true)->first();

        if ($usuario) {
            // Los códigos anteriores dejan de servir
            $usuario->codigosVerificacion()->where('proposito', 'recuperar_contrasena')->whereNull('usado_en')->update(['usado_en' => now()]);

            $codigo = (string) random_int(100000, 999999);
            $usuario->codigosVerificacion()->create([
                'proposito' => 'recuperar_contrasena',
                'codigo' => Hash::make($codigo),
                'expira_en' => now()->addMinutes(CodigoVerificacion::MINUTOS_VIGENCIA),
            ]);

            Notificador::enviar($usuario, new CodigoRecuperacion($codigo));
        }

        return response()->json([
            'message' => 'Si el correo está registrado, te enviamos un código de verificación. Revisa tu bandeja de entrada.',
            'minutos' => CodigoVerificacion::MINUTOS_VIGENCIA,
        ]);
    }

    public function verificarCodigo(Request $request): JsonResponse
    {
        $request->validate([
            'email' => ['required', 'email'],
            'codigo' => ['required', 'digits:6'],
        ], ['codigo.digits' => 'El código tiene 6 dígitos.']);

        $registro = $this->codigoActual($request->input('email'));

        if (! $registro || ! $registro->vigente()) {
            throw ValidationException::withMessages(['codigo' => 'El código venció o ya no es válido. Pide uno nuevo.']);
        }

        if (! Hash::check($request->input('codigo'), $registro->codigo)) {
            $registro->increment('intentos');
            $quedan = CodigoVerificacion::MAX_INTENTOS - $registro->intentos;
            throw ValidationException::withMessages(['codigo' => $quedan > 0
                ? "El código es incorrecto. Te quedan {$quedan} intento(s)."
                : 'Hiciste demasiados intentos. Pide un código nuevo.']);
        }

        $permiso = Str::random(64);
        $registro->update(['verificado_en' => now(), 'token_cambio' => Hash::make($permiso), 'expira_en' => now()->addMinutes(CodigoVerificacion::MINUTOS_VIGENCIA)]);

        return response()->json(['message' => 'Código verificado. Ahora crea tu nueva contraseña.', 'token_cambio' => $permiso]);
    }

    public function restablecerContrasena(Request $request): JsonResponse
    {
        $request->validate([
            'email' => ['required', 'email'],
            'token_cambio' => ['required', 'string'],
            'password' => ['required', 'confirmed', $this->reglaPassword()],
        ]);

        $registro = $this->codigoActual($request->input('email'));

        if (! $registro || ! $registro->vigente() || ! $registro->verificado_en || ! $registro->token_cambio
            || ! Hash::check($request->input('token_cambio'), $registro->token_cambio)) {
            throw ValidationException::withMessages(['email' => 'La verificación venció. Vuelve a pedir un código.']);
        }

        $usuario = $registro->usuario;
        if (Hash::check($request->input('password'), $usuario->password)) {
            throw ValidationException::withMessages(['password' => 'La nueva contraseña debe ser distinta de la anterior.']);
        }

        $usuario->forceFill(['password' => $request->input('password'), 'remember_token' => Str::random(60)])->save();
        $registro->update(['usado_en' => now()]);
        CambioContrasena::registrar($usuario, 'recuperacion', $request);
        $this->accesos->cerrarTodas($usuario, 'contrasena_cambiada');
        $usuario->tokens()->delete(); // cierra las sesiones abiertas en otros equipos
        Notificador::enviar($usuario, new ContrasenaCambiada);

        return response()->json(['message' => 'Tu contraseña fue cambiada. Ya puedes iniciar sesión.']);
    }

    private function codigoActual(string $email): ?CodigoVerificacion
    {
        $usuario = User::where('email', Str::lower($email))->first();

        return $usuario?->codigosVerificacion()->where('proposito', 'recuperar_contrasena')->latest('id')->first();
    }

    public function actualizarPerfil(Request $request): JsonResponse
    {
        $usuario = $request->user();
        $datos = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'min:3', 'max:120', 'regex:/^[\pL\s\.\'-]+$/u'],
            'email' => ['sometimes', 'required', 'email:rfc', 'max:150', 'unique:users,email,'.$usuario->id],
            'telefono' => ['sometimes', 'required', 'regex:/^[67]\d{7}$/'],
            'codigo' => ['nullable', 'string'],
        ], [
            'name.regex' => 'El nombre solo puede tener letras y espacios.',
            'telefono.regex' => 'El celular debe tener 8 dígitos y empezar con 6 o 7.',
        ]);

        // Cambiar el correo es una acción sensible: se confirma con el código enviado al correo actual
        if (isset($datos['email']) && Str::lower($datos['email']) !== $usuario->email) {
            $this->otp->verificar($usuario, 'cambiar_correo', $datos['codigo'] ?? null);
            $datos['email'] = Str::lower($datos['email']);
        }
        unset($datos['codigo']);
        $usuario->update($datos);

        return response()->json(['message' => 'Datos actualizados.', 'usuario' => $usuario->fresh()]);
    }

    public function cambiarContrasena(Request $request): JsonResponse
    {
        $request->validate([
            'password_actual' => ['required', 'current_password:sanctum'],
            'password' => ['required', 'confirmed', 'different:password_actual', $this->reglaPassword()],
            'codigo' => ['required', 'string'],
        ], ['codigo.required' => 'Pide el código de verificación y escríbelo.']);

        $usuario = $request->user();
        $this->otp->verificar($usuario, 'cambiar_contrasena', $request->input('codigo'));
        $usuario->update(['password' => $request->input('password')]);
        CambioContrasena::registrar($usuario, 'perfil', $request);
        $actual = $usuario->currentAccessToken();
        $this->accesos->cerrarTodas($usuario, 'contrasena_cambiada', $actual instanceof PersonalAccessToken ? $actual->id : null);
        $usuario->tokens()->when($actual instanceof PersonalAccessToken, fn ($q) => $q->where('id', '!=', $actual->id))->delete();
        Notificador::enviar($usuario, new ContrasenaCambiada);

        return response()->json(['message' => 'Contraseña actualizada.']);
    }
}
