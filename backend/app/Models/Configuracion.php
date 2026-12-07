<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

/**
 * Datos del negocio y parámetros editables desde el panel (Configuración).
 * Los parámetros de reglas (adelanto mínimo, grupo grande...) reemplazan a los de config/folkcost.php al arrancar.
 */
class Configuracion extends Model
{
    protected $table = 'configuraciones';

    protected $fillable = ['clave', 'valor'];

    /** clave => [tipo, valor por defecto, ¿es público?] */
    public const CAMPOS = [
        // Negocio (se muestran en la web)
        'nombre_negocio' => ['texto', 'Folk Cost', true],
        'giro' => ['texto', 'Alquiler y confección de vestimentas folklóricas', true],
        'eslogan' => ['texto', 'Alquiler y confección de vestimentas folklóricas bolivianas', true],
        'descripcion' => ['texto', 'Taller paceño dedicado al alquiler y la confección de trajes de morenada, caporales, diablada, tinku, saya y más, para personas, fraternidades y bloques.', true],
        'whatsapp' => ['texto', '59164194195', true],
        'telefono' => ['texto', '2 2456789', true],
        'correo' => ['texto', 'contacto@folkcost.bo', true],
        'direccion' => ['texto', 'Calle Los Andes 1234, zona Gran Poder', true],
        'ciudad' => ['texto', 'La Paz, Bolivia', true],
        'horario' => ['texto', 'Lunes a sábado, 9:00 a 19:00', true],
        'mapa_url' => ['texto', 'https://maps.google.com/?q=Gran+Poder+La+Paz', true],
        'facebook' => ['texto', 'https://facebook.com/', true],
        'instagram' => ['texto', 'https://instagram.com/', true],
        'tiktok' => ['texto', 'https://tiktok.com/', true],
        'moneda' => ['texto', 'Bs', true],
        'politicas' => ['texto', "Los trajes alquilados se devuelven limpios y completos en la fecha acordada.\nLa reserva se confirma con el 30 % de adelanto por QR.\nLa devolución atrasada tiene un recargo del 10 %.\nLos daños o faltantes se cobran según su costo de reparación.", true],
        // Reglas del sistema
        // Cuenta bancaria con la que el sistema GENERA el QR de pago (datos de demostración, ficticios)
        'banco_nombre' => ['texto', 'Banco Andino (demo)', true],
        'cuenta_numero' => ['texto', '1000456789', true],
        'titular_qr' => ['texto', 'FOLK COST TRAJES FOLKLORICOS', true],
        'qr_pago' => ['archivo', null, false],          // imagen del QR bancario (se sube aparte)
        'porcentaje_reserva' => ['porcentaje', 0.30, true],
        'porcentaje_atraso' => ['porcentaje', 0.10, true],
        'grupo_grande_desde' => ['entero', 24, true],
        'recargo_grupo_pequeno' => ['porcentaje', 0.30, true],
        'margen_confeccion' => ['porcentaje', 0.20, false],
        'dias_max_flete' => ['entero', 3, true],
        'dias_validez_cotizacion' => ['entero', 7, false],
        // Alquiler: lo que el cliente deja como garantía al recoger (una por línea) y horario de citas
        'garantia_alquiler' => ['texto', "Carnet de identidad físico (original)\nUna factura de agua, luz o gas de su domicilio", true],
        'citas_desde' => ['texto', '09:00', true],
        'citas_hasta' => ['texto', '18:30', true],
    ];

    /** Todos los valores (con los de por defecto donde no hay nada guardado). */
    public static function todos(): array
    {
        return Cache::rememberForever('configuracion', function () {
            $guardados = Schema::hasTable('configuraciones') ? self::pluck('valor', 'clave')->all() : [];
            $r = [];
            foreach (self::CAMPOS as $clave => [$tipo, $defecto]) {
                $v = $guardados[$clave] ?? null;
                $r[$clave] = $v === null || $v === '' ? $defecto : match ($tipo) {
                    'numero', 'porcentaje' => (float) $v,
                    'entero' => (int) $v,
                    default => $v,
                };
            }

            return $r;
        });
    }

    public static function publicos(): array
    {
        $t = self::todos();

        return array_intersect_key($t, array_filter(self::CAMPOS, fn ($c) => $c[2])) + ['qr_url' => self::qrUrl()];
    }

    public static function qrUrl(): ?string
    {
        $qr = self::todos()['qr_pago'] ?? null;

        return $qr ? url('imagenes/'.$qr) : null;
    }

    public static function guardar(array $valores): void
    {
        foreach ($valores as $clave => $valor) {
            if (array_key_exists($clave, self::CAMPOS)) {
                self::updateOrCreate(['clave' => $clave], ['valor' => is_null($valor) ? null : (string) $valor]);
            }
        }
        Cache::forget('configuracion');
        self::aplicar();
    }

    /** Copia las reglas a config('folkcost.*') para que todo el sistema use los valores del panel. */
    public static function aplicar(): void
    {
        $t = self::todos();
        foreach (['porcentaje_reserva', 'porcentaje_atraso', 'grupo_grande_desde', 'recargo_grupo_pequeno', 'margen_confeccion', 'dias_max_flete', 'dias_validez_cotizacion'] as $k) {
            config(["folkcost.$k" => $t[$k]]);
        }
        $garantia = array_values(array_filter(array_map('trim', explode("\n", (string) ($t['garantia_alquiler'] ?? '')))));
        if ($garantia) {
            config(['folkcost.requisitos_alquiler' => $garantia]);
        }
        if (isset($t['citas_desde'], $t['citas_hasta']) && preg_match('/^\d{2}:\d{2}$/', $t['citas_desde']) && preg_match('/^\d{2}:\d{2}$/', $t['citas_hasta']) && $t['citas_desde'] < $t['citas_hasta']) {
            config(['folkcost.citas.desde' => $t['citas_desde'], 'folkcost.citas.hasta' => $t['citas_hasta']]);
        }
    }
}
