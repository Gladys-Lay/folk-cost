<?php

namespace Database\Seeders;

use App\Models\Configuracion;
use App\Models\Danza;
use App\Models\Diapositiva;
use App\Models\Evento;
use App\Models\Tienda;
use App\Models\Vestimenta;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Storage;

/** Tiendas afiliadas, eventos folklóricos, carrusel de la portada y QR de pago de prueba. */
class NegocioSeeder extends Seeder
{
    public function run(): void
    {
        $imagen = fn (string $archivo, string $carpeta) => Storage::disk('public')->putFileAs($carpeta, new \Illuminate\Http\File(__DIR__."/imagenes/{$archivo}"), $archivo);

        // QR de pago del negocio (Banco BISA). El administrador lo puede cambiar en Configuración.
        // El QR de pago lo genera el sistema con estos datos de cuenta (ficticios, de demostración)
        Configuracion::guardar(['qr_pago' => null, 'banco_nombre' => 'Banco Andino (demo)', 'cuenta_numero' => '1000456789',
            'titular_qr' => 'FOLK COST TRAJES FOLKLORICOS', 'whatsapp' => '59164194195']);

        $d = Danza::pluck('id', 'nombre');
        $tiendas = [
            ['Bordados Illimani', 'Alquiler y confección', 'Taller familiar con 20 años bordando morenadas y caporales para el Gran Poder.',
                'Calle Max Paredes 845, zona Gran Poder', 'La Paz', '71523344', '2 2461122', 0.10, ['Morenada', 'Caporales'], []],
            ['Diablada Oruro Artesanías', 'Alquiler de trajes', 'Máscaras de latón y trajes completos de diablada.',
                'Av. 6 de Agosto 412, frente al Santuario del Socavón', 'Oruro', '72456789', null, 0.12, ['Diablada'], ['Traje de Diablada']],
            ['Tinkus del Norte', 'Alquiler de trajes', 'Trajes de tinku tejidos en aguayo, para jóvenes y niños.',
                'Calle Sagárnaga 230', 'La Paz', '68012345', null, 0.08, ['Tinku'], ['Traje tradicional de Tinku', 'Tinku infantil']],
            ['Saya Afro Coroico', 'Alquiler y confección', 'Polleras y blusas de saya afroboliviana con encajes de colores.',
                'Plaza principal s/n', 'Coroico', '76543210', null, 0.10, ['Saya', 'Caporales'], ['Traje femenino de Saya', 'Saya infantil (niña)']],
        ];
        foreach ($tiendas as [$nombre, $giro, $desc, $dir, $ciudad, $cel, $fijo, $comision, $danzas, $trajes]) {
            $t = Tienda::updateOrCreate(['nombre' => $nombre], [
                'giro' => $giro, 'descripcion' => $desc, 'direccion' => $dir, 'ciudad' => $ciudad, 'telefono' => $cel, 'telefono_fijo' => $fijo,
                'horario' => 'Lunes a sábado, 9:00 a 19:00', 'mapa_url' => 'https://maps.google.com/?q='.urlencode("{$dir}, {$ciudad}"),
                'comision' => $comision, 'titular_qr' => $nombre, 'activo' => true,
            ]);
            $t->danzas()->sync(collect($danzas)->map(fn ($x) => $d[$x])->all());
            // El sistema lo contrata una sola tienda: los trajes son del propio negocio (sin tienda afiliada).
        }

        $eventos = [
            ['Carnaval de Oruro 2027', '2027-02-06', '2027-02-08', 'Oruro', 'Av. Cívica y Santuario del Socavón', 'Obra Maestra del Patrimonio Oral e Intangible de la Humanidad. Diabladas, morenadas, caporales y más de 50 conjuntos.'],
            ['Entrada del Gran Poder 2027', '2027-05-22', null, 'La Paz', 'Zona Gran Poder → Av. Camacho', 'La fiesta mayor de los Andes: más de 70 fraternidades y 40.000 bailarines.'],
            ['Entrada Universitaria UMSA 2027', '2027-07-24', null, 'La Paz', 'Av. Villazón → El Prado', 'Fraternidades de facultades y carreras de la UMSA.'],
            ['Fiesta de la Virgen de Urkupiña 2027', '2027-08-14', '2027-08-15', 'Quillacollo (Cochabamba)', 'Calvario y entrada folklórica', 'Gran entrada con caporales, tinkus, sayas y morenadas.'],
            ['Festival navideño de danzas', now()->addDays(18)->toDateString(), null, 'La Paz', 'Coliseo Cerrado Julio Borelli', 'Presentación de bloques escolares y grupos de niños.'],
        ];
        foreach ($eventos as [$nombre, $ini, $fin, $ciudad, $lugar, $desc]) {
            Evento::updateOrCreate(['nombre' => $nombre], ['fecha_inicio' => $ini, 'fecha_fin' => $fin, 'ciudad' => $ciudad, 'lugar' => $lugar, 'descripcion' => $desc, 'activo' => true]);
        }

        $diapositivas = [
            ['carrusel-1.jpg', 'Brilla en tu entrada folklórica', 'Morenada, caporales, diablada, tinku y saya listos para bailar. Reserva con el 30 %.', 'Ver catálogo', '/catalogo'],
            ['carrusel-2.jpg', 'Ofertas de temporada', 'Trajes de caporal con 15 % de descuento y más ofertas por tiempo limitado.', 'Ver ofertas', '/catalogo?ofertas=1'],
            ['carrusel-3.jpg', 'Confección para tu fraternidad', 'Trajes nuevos y personalizados por cantidad, con cotización del taller.', 'Cotizar', '/confeccion'],
        ];
        Diapositiva::query()->delete();
        foreach ($diapositivas as $i => [$archivo, $titulo, $sub, $boton, $enlace]) {
            Diapositiva::create(['imagen' => $imagen($archivo, 'carrusel'), 'titulo' => $titulo, 'subtitulo' => $sub, 'boton' => $boton, 'enlace' => $enlace, 'orden' => $i, 'activo' => true]);
        }
    }
}
