<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use ZipArchive;

/**
 * BACKUP (copia de seguridad): guarda TODA la información del sistema en un archivo .zip
 * (cada tabla en JSON + las fotos subidas) dentro de storage/app/respaldos.
 * Sirve para recuperar los datos si se daña la computadora, se borra algo por error o se cambia de equipo.
 *
 *  php artisan folkcost:respaldo                      → crea un respaldo (también se hace solo cada día a las 02:00)
 *  php artisan folkcost:restaurar folkcost-....zip   → vuelve los datos a como estaban en ese respaldo
 */
class Respaldo
{
    /** Tablas en orden de dependencia (primero las que no dependen de otras). */
    public const TABLAS = [
        'users', 'codigos_verificacion', 'danzas', 'materiales', 'vestimentas', 'vestimenta_material',
        'vestimenta_fotos', 'prendas', 'eventos', 'cotizaciones', 'pedidos', 'enlaces_pago', 'pedido_detalles', 'pedido_prendas', 'pedido_estados',
        'garantias', 'pagos', 'movimientos_inventario', 'accesos', 'cambios_contrasena', 'configuraciones', 'consultas', 'carrusel', 'dispositivos_confianza',
    ];

    private const CARPETA = 'respaldos';

    public function crear(): array
    {
        if (! class_exists(ZipArchive::class)) {
            throw new RuntimeException('PHP no tiene la extensión zip activada (en Laragon: Menú → PHP → Extensions → zip).');
        }
        Storage::disk('local')->makeDirectory(self::CARPETA);
        $nombre = 'folkcost-'.now()->format('Y-m-d-His').'.zip';
        $ruta = Storage::disk('local')->path(self::CARPETA.'/'.$nombre);

        $zip = new ZipArchive;
        if ($zip->open($ruta, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('No se pudo crear el archivo de respaldo.');
        }
        $conteo = [];
        foreach (self::TABLAS as $tabla) {
            $filas = DB::table($tabla)->get()->map(fn ($f) => (array) $f)->all();
            if ($tabla === 'accesos') {
                $filas = array_map(fn ($f) => array_merge($f, ['token_id' => null]), $filas); // las sesiones no se respaldan
            }
            $zip->addFromString("datos/{$tabla}.json", json_encode($filas, JSON_UNESCAPED_UNICODE));
            $conteo[$tabla] = count($filas);
        }
        // Fotos (públicas) y comprobantes de pago (privados)
        foreach (Storage::disk('public')->allFiles() as $f) {
            if (! str_starts_with(basename($f), '.')) {
                $zip->addFile(Storage::disk('public')->path($f), 'archivos/publico/'.$f);
            }
        }
        foreach (Storage::disk('local')->allFiles('comprobantes') as $f) {
            $zip->addFile(Storage::disk('local')->path($f), 'archivos/privado/'.$f);
        }
        $zip->addFromString('respaldo.json', json_encode([
            'sistema' => config('app.name'), 'creado_en' => now()->toIso8601String(), 'base_de_datos' => DB::getDriverName(), 'tablas' => $conteo,
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        $zip->close();

        $this->limpiarAntiguos();

        return ['archivo' => $nombre, 'bytes' => filesize($ruta), 'tablas' => $conteo];
    }

    /** @return array<int, array{archivo: string, bytes: int, creado_en: string}> */
    public function lista(): array
    {
        return collect(Storage::disk('local')->files(self::CARPETA))
            ->filter(fn ($f) => preg_match('/folkcost-[0-9-]+\.zip$/', $f))
            ->map(fn ($f) => ['archivo' => basename($f), 'bytes' => Storage::disk('local')->size($f),
                'creado_en' => date('c', Storage::disk('local')->lastModified($f))])
            ->sortByDesc('archivo')->values()->all();
    }

    public function ruta(string $archivo): string
    {
        if (! preg_match('/^folkcost-[0-9-]+\.zip$/', $archivo) || ! Storage::disk('local')->exists(self::CARPETA.'/'.$archivo)) {
            throw new RuntimeException("No existe el respaldo {$archivo}.");
        }

        return Storage::disk('local')->path(self::CARPETA.'/'.$archivo);
    }

    /** Borra los datos actuales y carga los del respaldo (todo dentro de una transacción). */
    public function restaurar(string $archivo): array
    {
        $zip = new ZipArchive;
        if ($zip->open($this->ruta($archivo)) !== true || $zip->locateName('respaldo.json') === false) {
            throw new RuntimeException('El archivo no es un respaldo válido de Folk Cost.');
        }
        $datos = [];
        foreach (self::TABLAS as $tabla) {
            $json = $zip->getFromName("datos/{$tabla}.json");
            $datos[$tabla] = $json === false ? [] : json_decode($json, true);
        }

        $pg = DB::getDriverName() === 'pgsql';
        DB::transaction(function () use ($datos, $pg) {
            DB::table('personal_access_tokens')->delete();
            if ($pg) {
                DB::statement('TRUNCATE '.implode(', ', self::TABLAS).' RESTART IDENTITY CASCADE');
            } else {
                foreach (array_reverse(self::TABLAS) as $tabla) {
                    DB::table($tabla)->delete();
                }
            }
            foreach (self::TABLAS as $tabla) {
                foreach (array_chunk($datos[$tabla], 300) as $lote) {
                    DB::table($tabla)->insert($lote);
                }
                // PostgreSQL: el contador de id sigue desde el último registro restaurado
                if ($pg && $datos[$tabla] && array_key_exists('id', $datos[$tabla][0])) {
                    DB::statement("SELECT setval(pg_get_serial_sequence('{$tabla}', 'id'), (SELECT MAX(id) FROM {$tabla}))");
                }
            }
        });

        for ($i = 0; $i < $zip->numFiles; $i++) {
            $nombre = $zip->getNameIndex($i);
            if (str_contains($nombre, '..')) {
                continue;
            }
            if (str_starts_with($nombre, 'archivos/publico/')) {
                Storage::disk('public')->put(substr($nombre, 17), $zip->getFromIndex($i));
            } elseif (str_starts_with($nombre, 'archivos/privado/comprobantes/')) {
                Storage::disk('local')->put(substr($nombre, 17), $zip->getFromIndex($i));
            }
        }
        $zip->close();
        \Illuminate\Support\Facades\Cache::forget('configuracion');

        return array_map('count', $datos);
    }

    private function limpiarAntiguos(): void
    {
        foreach (array_slice($this->lista(), (int) config('folkcost.respaldos_guardar', 10)) as $viejo) {
            Storage::disk('local')->delete(self::CARPETA.'/'.$viejo['archivo']);
        }
    }
}
