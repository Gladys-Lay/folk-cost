<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\Configuracion;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/**
 * Datos del negocio, moneda y parámetros de las reglas (reserva del 30 %, grupo grande, recargos...).
 * Los parámetros de SEGURIDAD (contraseñas, intentos, códigos OTP) NO se pueden editar desde el panel:
 * están fijos en config/folkcost.php y aquí solo se muestran.
 */
class ConfiguracionController extends Controller
{
    public function show(): JsonResponse
    {
        return response()->json(Configuracion::todos() + ['qr_url' => Configuracion::qrUrl(), 'qr_ejemplo' => \App\Services\Recibos::qrPago(0, 'Adelanto'), 'seguridad' => config('folkcost.seguridad')]);
    }

    /** Sube el QR bancario del negocio (para cobrar el adelanto de las reservas). */
    public function subirQr(Request $request): JsonResponse
    {
        $request->validate(['qr' => ['required', 'image', 'mimes:jpeg,png,webp', 'max:2048', 'dimensions:min_width=150,min_height=150']],
            ['qr.dimensions' => 'La imagen del QR debe medir al menos 150 × 150 píxeles para que se pueda escanear.'], ['qr' => 'imagen del QR']);
        $anterior = Configuracion::todos()['qr_pago'] ?? null;
        $ruta = $request->file('qr')->store('qr', 'public');
        Configuracion::guardar(['qr_pago' => $ruta]);
        if ($anterior) {
            Storage::disk('public')->delete($anterior);
        }

        return response()->json(['message' => 'QR de pago guardado.', 'qr_url' => Configuracion::qrUrl()]);
    }

    public function quitarQr(): JsonResponse
    {
        if ($anterior = Configuracion::todos()['qr_pago'] ?? null) {
            Storage::disk('public')->delete($anterior);
        }
        Configuracion::guardar(['qr_pago' => null]);

        return response()->json(['message' => 'QR de pago quitado.']);
    }

    public function update(Request $request): JsonResponse
    {
        $datos = $request->validate([
            'nombre_negocio' => ['required', 'string', 'max:80'],
            'giro' => ['required', 'string', 'max:120'],
            'titular_qr' => ['required', 'string', 'max:60'],
            'banco_nombre' => ['required', 'string', 'max:60'],
            'cuenta_numero' => ['required', 'regex:/^\d{6,20}$/'],
            'eslogan' => ['nullable', 'string', 'max:160'],
            'descripcion' => ['nullable', 'string', 'max:1000'],
            'whatsapp' => ['required', 'regex:/^591[67]\d{7}$/'],
            'telefono' => ['nullable', 'string', 'max:30'],
            'correo' => ['required', 'email:rfc', 'max:150'],
            'direccion' => ['nullable', 'string', 'max:200'],
            'ciudad' => ['nullable', 'string', 'max:80'],
            'horario' => ['nullable', 'string', 'max:120'],
            'mapa_url' => ['nullable', 'url', 'max:500'],
            'facebook' => ['nullable', 'url', 'max:300'],
            'instagram' => ['nullable', 'url', 'max:300'],
            'tiktok' => ['nullable', 'url', 'max:300'],
            'moneda' => ['required', 'string', 'max:5'],
            'politicas' => ['nullable', 'string', 'max:3000'],
            'porcentaje_reserva' => ['required', 'numeric', 'min:0.05', 'max:1'],
            'porcentaje_adelanto_confeccion' => ['required', 'numeric', 'min:0.05', 'max:1'],
            'porcentaje_atraso' => ['required', 'numeric', 'min:0', 'max:1'],
            'grupo_grande_desde' => ['required', 'integer', 'min:2', 'max:500'],
            'recargo_grupo_pequeno' => ['required', 'numeric', 'min:0', 'max:2'],
            'margen_confeccion' => ['required', 'numeric', 'min:0', 'max:2'],
            'dias_max_flete' => ['required', 'integer', 'min:1', 'max:60'],
            'dias_validez_cotizacion' => ['required', 'integer', 'min:1', 'max:90'],
            'garantia_alquiler' => ['required', 'string', 'max:500'],
            'garantia_grupo_grande' => ['required', 'string', 'max:500'],
            'garantia_efectivo_prenda' => ['required', 'integer', 'min:0', 'max:1000'],
            'citas_desde' => ['required', 'date_format:H:i'],
            'citas_hasta' => ['required', 'date_format:H:i', 'after:citas_desde'],
        ], [
            'cuenta_numero.regex' => 'El número de cuenta debe tener solo dígitos (6 a 20).',
            'citas_hasta.after' => 'La última hora de citas debe ser después de la primera.',
            'whatsapp.regex' => 'Escribe el WhatsApp con el código de Bolivia, sin espacios ni +: 591 y 8 dígitos (ej. 59171234567).',
        ], [
            'nombre_negocio' => 'nombre del negocio', 'porcentaje_reserva' => 'porcentaje de reserva', 'porcentaje_adelanto_confeccion' => 'adelanto de confección', 'giro' => 'giro del negocio', 'grupo_grande_desde' => 'grupo grande desde',
            'recargo_grupo_pequeno' => 'recargo de grupo pequeño', 'margen_confeccion' => 'utilidad de confección',
            'dias_max_flete' => 'días máximos de alquiler', 'dias_validez_cotizacion' => 'validez de la cotización', 'mapa_url' => 'enlace del mapa',
            'garantia_alquiler' => 'garantía de grupos pequeños', 'garantia_grupo_grande' => 'garantía de grupos grandes', 'garantia_efectivo_prenda' => 'efectivo por prenda', 'banco_nombre' => 'banco', 'cuenta_numero' => 'número de cuenta', 'titular_qr' => 'beneficiario', 'citas_desde' => 'primera hora de citas', 'citas_hasta' => 'última hora de citas',
        ]);

        Configuracion::guardar($datos);

        return response()->json(['message' => 'Configuración guardada.', 'configuracion' => Configuracion::todos()]);
    }
}
