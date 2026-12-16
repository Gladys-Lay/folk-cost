<?php

namespace Database\Seeders;

use App\Models\Danza;
use App\Models\Material;
use App\Models\MovimientoInventario;
use App\Models\Prenda;
use App\Models\Vestimenta;
use App\Services\PedidoService;
use Illuminate\Database\Seeder;

class CatalogoSeeder extends Seeder
{
    public function run(): void
    {
        $danzas = collect([
            ['Morenada', 'Oruro y La Paz', 'Danza de pasos lentos y trajes pesados con bordados, pedrería y matraca.'],
            ['Caporales', 'La Paz (Yungas)', 'Danza de origen afroboliviano; trajes con hombreras, cascabeles y botas.'],
            ['Diablada', 'Oruro', 'Danza emblemática del Carnaval de Oruro; máscara, pechera y capa bordadas.'],
            ['Tinku', 'Norte de Potosí', 'Danza de encuentro; tejidos andinos, montera y abarcas.'],
            ['Saya', 'Yungas', 'Danza afroboliviana con polleras amplias y blusas de colores vivos.'],
            ['Llamerada', 'Altiplano (La Paz y Oruro)', 'Danza de los pastores de llamas; poncho a rayas, sombrero con cintas y honda.'],
            ['Kullawada', 'La Paz', 'Danza de los hilanderos; sombrero alto con plumas, chaqueta con brillos y rueca.'],
        ])->mapWithKeys(fn ($d) => [$d[0] => Danza::updateOrCreate(['nombre' => $d[0]], ['region' => $d[1], 'descripcion' => $d[2]])]);

        // [nombre, categoría, unidad, precio, stock, stock mínimo]
        $materiales = collect([
            ['Brocado importado', 'Tela', 'metro', 38, 120, 20],
            ['Terciopelo alemán', 'Tela', 'metro', 32, 150, 25],
            ['Terciopelo nacional', 'Tela', 'metro', 26, 180, 25],
            ['Pana', 'Tela', 'metro', 18, 120, 20],
            ['Tela satinada', 'Tela', 'metro', 18, 200, 30],
            ['Raso', 'Tela', 'metro', 13, 160, 30],
            ['Encaje francés', 'Tela', 'metro', 22, 80, 15],
            ['Encaje sintético', 'Tela', 'metro', 10, 90, 15],
            ['Forro', 'Tela', 'metro', 9, 260, 40],
            ['Tejido de aguayo', 'Tela', 'metro', 30, 60, 10],
            ['Lentejuela checa', 'Decoración', 'metro', 18, 120, 20],
            ['Lentejuela plástica', 'Decoración', 'metro', 8, 150, 20],
            ['Galón dorado fino', 'Decoración', 'metro', 12, 160, 30],
            ['Galón dorado', 'Decoración', 'metro', 6, 200, 30],
            ['Cinta decorativa', 'Decoración', 'metro', 4, 300, 50],
            ['Piedras de cristal', 'Pedrería', 'docena', 9, 260, 40],
            ['Piedras acrílicas', 'Pedrería', 'docena', 3.5, 300, 40],
            ['Mostacilla', 'Pedrería', 'bolsa', 7, 90, 15],
            ['Hilo metálico dorado', 'Bordado', 'carrete', 14, 140, 20],
            ['Hilo metálico plateado', 'Bordado', 'carrete', 12, 100, 20],
            ['Hilo de bordar', 'Bordado', 'carrete', 3.5, 200, 30],
            ['Máscara de diablada (latón)', 'Accesorio', 'unidad', 380, 12, 3],
            ['Máscara de diablada (yeso)', 'Accesorio', 'unidad', 220, 14, 3],
            ['Botas de caporal de cuero', 'Accesorio', 'par', 200, 30, 6],
            ['Botas de caporal sintéticas', 'Accesorio', 'par', 140, 25, 6],
            ['Cascabeles', 'Accesorio', 'unidad', 2, 1500, 200],
            ['Matraca de morenada', 'Accesorio', 'unidad', 150, 16, 4],
            ['Montera de tinku', 'Accesorio', 'unidad', 70, 4, 5],
            ['Abarcas', 'Accesorio', 'par', 50, 25, 5],
            ['Honda de lana', 'Accesorio', 'unidad', 25, 40, 8],
            ['Sombrero con cintas', 'Accesorio', 'unidad', 60, 30, 6],
            ['Sombrero con plumas', 'Accesorio', 'unidad', 120, 20, 5],
            ['Rueca decorada', 'Accesorio', 'unidad', 45, 25, 5],
        ])->mapWithKeys(function ($m) {
            $material = Material::updateOrCreate(['nombre' => $m[0], 'categoria' => $m[1]], [
                'unidad' => $m[2], 'precio_unitario' => $m[3], 'stock' => $m[4], 'stock_minimo' => $m[5],
            ]);
            if ($material->wasRecentlyCreated) {
                MovimientoInventario::create([
                    'material_id' => $material->id, 'tipo' => 'entrada', 'cantidad' => $m[4],
                    'stock_resultante' => $m[4], 'motivo' => 'Stock inicial',
                ]);
            }

            return [$m[0] => $material];
        });

        // [material, componente, cantidad por prenda, ¿el cliente puede cambiarlo?]
        $vestimentas = [
            ['Morenada', 'Traje femenino de Morenada', 'Mujer', 'alta', 250, 20,
                'Pollera de brocado con bordados, blusa de terciopelo y adornos de pedrería.', [
                    ['Brocado importado', 'Pollera', 5, true], ['Terciopelo alemán', 'Blusa', 2, true], ['Forro', 'Pollera', 4, false],
                    ['Lentejuela checa', 'Pollera', 6, true], ['Piedras de cristal', 'Blusa', 8, true],
                    ['Hilo metálico dorado', 'Bordado', 6, true], ['Galón dorado fino', 'Pollera', 5, true],
                ]],
            ['Morenada', 'Traje de Moreno', 'Hombre', 'alta', 300, 25,
                'Traje de moreno con pechera bordada, pantalón y matraca.', [
                    ['Terciopelo alemán', 'Chaqueta', 4, true], ['Tela satinada', 'Pantalón', 2, true], ['Forro', 'Chaqueta', 3, false], ['Piedras de cristal', 'Pechera', 12, true],
                    ['Hilo metálico dorado', 'Bordado', 8, true], ['Matraca de morenada', 'Matraca', 1, false],
                ]],
            ['Caporales', 'Traje de Caporal', 'Hombre', 'alta', 220, 15,
                'Chaqueta con hombreras, pantalón satinado, botas y cascabeles.', [
                    ['Terciopelo alemán', 'Chaqueta', 3, true], ['Tela satinada', 'Pantalón', 2, true], ['Forro', 'Chaqueta', 3, false],
                    ['Galón dorado fino', 'Hombreras', 4, true], ['Piedras de cristal', 'Chaqueta', 6, true],
                    ['Botas de caporal de cuero', 'Botas', 1, true], ['Cascabeles', 'Botas', 24, false],
                ]],
            ['Caporales', 'Traje de Cholita Caporal', 'Mujer', 'media', 180, 12,
                'Vestido corto con blusa de encaje y bordados.', [
                    ['Tela satinada', 'Falda', 3, true], ['Encaje francés', 'Blusa', 2, true], ['Forro', 'Falda', 2, false],
                    ['Lentejuela checa', 'Falda', 3, true], ['Botas de caporal de cuero', 'Botas', 1, true],
                ]],
            ['Diablada', 'Traje de Diablada', 'Hombre', 'alta', 320, 30,
                'Máscara, capa, pechera y pantalón con bordado en hilo metálico.', [
                    ['Máscara de diablada (latón)', 'Máscara', 1, true], ['Tela satinada', 'Pantalón', 2, true], ['Terciopelo alemán', 'Capa', 3, true], ['Tela satinada', 'Pechera', 2, true],
                    ['Lentejuela checa', 'Capa', 5, true], ['Piedras de cristal', 'Pechera', 10, true],
                    ['Hilo metálico dorado', 'Bordado', 8, true], ['Forro', 'Capa', 3, false],
                ]],
            ['Tinku', 'Traje tradicional de Tinku', 'Hombre', 'media', 120, 8,
                'Chaleco de aguayo, camisa, pantalón, montera y abarcas.', [
                    ['Tejido de aguayo', 'Chaleco', 2, false], ['Tela satinada', 'Camisa', 2, true], ['Pana', 'Pantalón', 2, true], ['Cinta decorativa', 'Chaleco', 4, false],
                    ['Montera de tinku', 'Montera', 1, false], ['Abarcas', 'Abarcas', 1, false], ['Hilo de bordar', 'Bordado', 3, false],
                ]],
            ['Saya', 'Traje femenino de Saya', 'Mujer', 'media', 130, 10,
                'Pollera amplia y blusa con encajes de colores vivos.', [
                    ['Tela satinada', 'Pollera', 5, true], ['Encaje francés', 'Blusa', 3, true], ['Forro', 'Pollera', 3, false],
                    ['Cinta decorativa', 'Pollera', 8, false], ['Lentejuela plástica', 'Blusa', 2, true],
                ]],
            // Trajes infantiles (tallas 4 a 14)
            ['Llamerada', 'Traje de Llamerada', 'Hombre', 'media', 140, 10,
                'Poncho a rayas, pantalón blanco, sombrero con cintas de colores y honda de lana.', [
                    ['Tejido de aguayo', 'Poncho', 2, true], ['Tela satinada', 'Pantalón', 2, true], ['Cinta decorativa', 'Sombrero', 6, false],
                    ['Sombrero con cintas', 'Sombrero', 1, false], ['Honda de lana', 'Honda', 1, false],
                ]],
            ['Kullawada', 'Traje de Kullawada', 'Hombre', 'alta', 230, 18,
                'Chaqueta con brillos, pantalón, faldón bordado, sombrero alto con plumas y rueca de hilar.', [
                    ['Terciopelo alemán', 'Chaqueta', 3, true], ['Tela satinada', 'Pantalón', 2, true], ['Lentejuela checa', 'Chaqueta', 4, true], ['Tela satinada', 'Faldón', 2, true],
                    ['Hilo metálico dorado', 'Bordado', 5, true], ['Sombrero con plumas', 'Sombrero', 1, false], ['Rueca decorada', 'Rueca', 1, false],
                ]],
            // Las 7 danzas tienen traje de mujer y de varón (cada uno con su foto)
            ['Diablada', 'Traje de China Supay', 'Mujer', 'alta', 280, 25,
                'Pollera corta bordada, blusa con capa, máscara de China Supay y botas.', [
                    ['Máscara de diablada (latón)', 'Máscara', 1, true], ['Tela satinada', 'Pollera', 3, true], ['Terciopelo alemán', 'Capa', 2, true],
                    ['Lentejuela checa', 'Pollera', 4, true], ['Tela satinada', 'Blusa', 2, true], ['Piedras de cristal', 'Blusa', 8, true], ['Hilo metálico dorado', 'Bordado', 6, true],
                    ['Forro', 'Pollera', 2, false], ['Botas de caporal de cuero', 'Botas', 1, false],
                ]],
            ['Tinku', 'Traje de Tinku (mujer)', 'Mujer', 'media', 120, 8,
                'Pollera y manta de aguayo, blusa bordada, montera y abarcas.', [
                    ['Tejido de aguayo', 'Pollera', 2, false], ['Tela satinada', 'Blusa', 2, true], ['Cinta decorativa', 'Pollera', 4, false],
                    ['Montera de tinku', 'Montera', 1, false], ['Abarcas', 'Abarcas', 1, false], ['Hilo de bordar', 'Bordado', 3, false],
                ]],
            ['Saya', 'Traje de Saya (varón)', 'Hombre', 'media', 110, 8,
                'Camisa y pantalón blancos bordados, faja tejida, sombrero con cintas y tambor.', [
                    ['Tela satinada', 'Camisa', 2, true], ['Tela satinada', 'Pantalón', 2, true], ['Cinta decorativa', 'Faja', 4, false],
                    ['Hilo de bordar', 'Bordado', 3, false], ['Sombrero con cintas', 'Sombrero', 1, false],
                ]],
            ['Llamerada', 'Traje de Llamerada (mujer)', 'Mujer', 'media', 140, 10,
                'Pollera de colores, blusa, manta, sombrero con cintas y honda de lana.', [
                    ['Tela satinada', 'Pollera', 4, true], ['Tela satinada', 'Blusa', 2, true], ['Tejido de aguayo', 'Manta', 2, true], ['Cinta decorativa', 'Pollera', 6, false],
                    ['Sombrero con cintas', 'Sombrero', 1, false], ['Honda de lana', 'Honda', 1, false],
                ]],
            ['Kullawada', 'Traje de Kullawada (mujer)', 'Mujer', 'alta', 230, 18,
                'Pollera, blusa y manta bordadas con brillos, sombrero alto con plumas y rueca de hilar.', [
                    ['Tela satinada', 'Pollera', 4, true], ['Encaje sintético', 'Blusa', 2, true], ['Terciopelo alemán', 'Manta', 2, true], ['Lentejuela checa', 'Pollera', 4, true],
                    ['Hilo metálico dorado', 'Bordado', 5, true], ['Sombrero con plumas', 'Sombrero', 1, false], ['Rueca decorada', 'Rueca', 1, false],
                ]],
            ['Caporales', 'Caporal infantil', 'Niño', 'media', 110, 10,
                'Chaqueta con hombreras y pantalón satinado para niño, con botas y cascabeles.', [
                    ['Tela satinada', 'Chaqueta', 2, true], ['Tela satinada', 'Pantalón', 1, true], ['Galón dorado', 'Hombreras', 2, true],
                    ['Lentejuela plástica', 'Chaqueta', 2, true], ['Botas de caporal sintéticas', 'Botas', 1, false], ['Cascabeles', 'Botas', 12, false],
                ]],
            ['Morenada', 'Morenada infantil (niña)', 'Niño', 'media', 120, 12,
                'Pollera y blusa con pedrería liviana para niñas.', [
                    ['Tela satinada', 'Pollera', 3, true], ['Encaje sintético', 'Blusa', 1, true], ['Forro', 'Pollera', 2, false],
                    ['Lentejuela plástica', 'Pollera', 3, true], ['Piedras acrílicas', 'Blusa', 6, true],
                ]],
            ['Tinku', 'Tinku infantil', 'Niño', 'baja', 70, 6,
                'Chaleco de aguayo, camisa, pantalón y montera pequeña.', [
                    ['Tejido de aguayo', 'Chaleco', 1, false], ['Tela satinada', 'Camisa', 1, true], ['Pana', 'Pantalón', 1, true], ['Montera de tinku', 'Montera', 1, false],
                ]],
            ['Saya', 'Saya infantil (niña)', 'Niño', 'baja', 70, 6,
                'Pollera y blusa de colores vivos para niñas.', [
                    ['Tela satinada', 'Pollera', 3, true], ['Encaje sintético', 'Blusa', 2, true], ['Cinta decorativa', 'Pollera', 4, false],
                ]],
            ['Diablada', 'Diablada infantil', 'Niño', 'media', 140, 12,
                'Capa, pechera y pantalón, con máscara liviana para niños.', [
                    ['Máscara de diablada (yeso)', 'Máscara', 1, false], ['Tela satinada', 'Pantalón', 1, true], ['Tela satinada', 'Capa', 2, true], ['Lentejuela plástica', 'Capa', 2, true],
                    ['Piedras acrílicas', 'Pechera', 6, true], ['Forro', 'Capa', 2, false],
                ]],
            ['Llamerada', 'Llamerada infantil', 'Niño', 'baja', 60, 6,
                'Ponchito a rayas, sombrero con cintas y honda pequeña.', [
                    ['Tejido de aguayo', 'Poncho', 1, false], ['Tela satinada', 'Pantalón', 1, true], ['Sombrero con cintas', 'Sombrero', 1, false],
                    ['Honda de lana', 'Honda', 1, false],
                ]],
            ['Kullawada', 'Kullawada infantil', 'Niño', 'media', 110, 10,
                'Chaqueta con brillos, pantalón, faldón y sombrero con plumas en tamaño niño.', [
                    ['Tela satinada', 'Chaqueta', 2, true], ['Tela satinada', 'Pantalón', 1, true], ['Lentejuela plástica', 'Chaqueta', 2, true], ['Galón dorado', 'Faldón', 2, true],
                    ['Sombrero con plumas', 'Sombrero', 1, false], ['Rueca decorada', 'Rueca', 1, false],
                ]],
        ];

        // Alquiler por prenda y por evento: [precio de 1ra salida (estreno), prendas que tiene el taller, ¿destacado?]
        // La 2da salida cuesta 80 % y la 3ra o más 60 % (el admin puede cambiarlos).
        $flete = ['Traje femenino de Morenada' => [120, 48, true], 'Traje de Moreno' => [150, 40, false], 'Traje de Caporal' => [100, 70, true],
            'Traje de Cholita Caporal' => [80, 50, true], 'Traje de Diablada' => [180, 6, false], 'Traje tradicional de Tinku' => [50, 16, false],
            'Traje femenino de Saya' => [60, 16, false], 'Caporal infantil' => [50, 14, true], 'Morenada infantil (niña)' => [55, 12, false],
            'Tinku infantil' => [30, 10, false], 'Saya infantil (niña)' => [30, 10, false],
            'Traje de Llamerada' => [55, 20, true], 'Traje de Kullawada' => [110, 24, true],
            'Traje de China Supay' => [160, 12, true], 'Traje de Tinku (mujer)' => [50, 16, false], 'Traje de Saya (varón)' => [55, 16, false],
            'Traje de Llamerada (mujer)' => [55, 20, false], 'Traje de Kullawada (mujer)' => [100, 20, true],
            'Diablada infantil' => [60, 10, false], 'Llamerada infantil' => [30, 10, false], 'Kullawada infantil' => [45, 10, false]];
        $factor = config('folkcost.factor_salida');
        mt_srand(2026);

        foreach ($vestimentas as [$danza, $nombre, $tipo, $complejidad, $manoObra, $dias, $descripcion, $receta]) {
            $vestimenta = Vestimenta::updateOrCreate(['nombre' => $nombre], [
                'danza_id' => $danzas[$danza]->id, 'tipo' => $tipo, 'complejidad' => $complejidad,
                'costo_mano_obra' => $manoObra, 'dias_confeccion' => $dias, 'descripcion' => $descripcion,
                'precio_salida_1' => $flete[$nombre][0],
                'precio_salida_2' => round($flete[$nombre][0] * $factor[2]),
                'precio_salida_3' => round($flete[$nombre][0] * $factor[3]),
                'destacado' => $flete[$nombre][2],
                // Las tallas grandes llevan más tela: cuestan un poco más (Bs enteros por prenda)
                'recargo_tallas' => $tipo === 'Niño' ? ['12' => 5, '14' => 5] : ['L' => 5, 'XL' => 10],
                // Ofertas de ejemplo
                'oferta' => ['Traje de Caporal' => 15, 'Traje femenino de Saya' => 10, 'Caporal infantil' => 20][$nombre] ?? 0,
                'oferta_hasta' => $nombre === 'Traje de Caporal' ? now()->addDays(20)->toDateString() : null,
            ]);

            // Datos de ejemplo: casi todo el catálogo es antiguo; solo dos trajes llegaron hace poco («Novedad»)
            if ($vestimenta->wasRecentlyCreated) {
                $llegada = in_array($nombre, ['Traje de China Supay', 'Traje de Kullawada (mujer)'], true) ? now()->subDays(5) : now()->subMonths(4);
                $vestimenta->forceFill(['created_at' => $llegada])->saveQuietly();
            }

            $vestimenta->materiales()->detach();
            foreach ($receta as [$material, $componente, $cantidad, $personalizable]) {
                $vestimenta->materiales()->attach($materiales[$material]->id, [
                    'componente' => $componente, 'cantidad' => $cantidad, 'personalizable' => $personalizable,
                ]);
            }

            // Prendas físicas para alquilar, con distintas tallas y salidas
            if ($vestimenta->prendas()->doesntExist()) {
                $vestimenta->load('danza');
                $tallas = $tipo === 'Niño' ? ['4', '6', '6', '8', '8', '10', '12', '14'] : ['S', 'M', 'M', 'L', 'L', 'XL'];
                for ($i = 0; $i < $flete[$nombre][1]; $i++) {
                    Prenda::create([
                        'vestimenta_id' => $vestimenta->id, 'codigo' => PedidoService::siguienteCodigo($vestimenta),
                        'talla' => $tallas[$i % count($tallas)], 'salidas' => [0, 1, 1, 2, 3][mt_rand(0, 4)], 'estado' => 'disponible',
                    ]);
                }
            }
        }

        // Tonos en que el taller consigue cada tela (diseño 2D de la confección); las demás telas: todos
        foreach (Material::COLORES_INICIALES as $nombre => $colores) {
            Material::where('nombre', $nombre)->where('categoria', 'Tela')->whereNull('colores')->update(['colores' => json_encode($colores)]);
        }
    }
}
