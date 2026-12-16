<?php

namespace Database\Seeders;

use App\Models\Configuracion;
use App\Models\Diapositiva;
use App\Models\Evento;
use App\Models\Vestimenta;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Storage;

/** Eventos folklóricos, carrusel de la portada y QR de pago de prueba. */
class NegocioSeeder extends Seeder
{
    public function run(): void
    {
        $imagen = fn (string $archivo, string $carpeta) => Storage::disk('public')->putFileAs($carpeta, new \Illuminate\Http\File(__DIR__."/imagenes/{$archivo}"), $archivo);

        // QR de pago del negocio (Banco BISA). El administrador lo puede cambiar en Configuración.
        // El QR de pago lo genera el sistema con estos datos de cuenta (ficticios, de demostración)
        Configuracion::guardar(['qr_pago' => null, 'banco_nombre' => 'Banco Andino', 'cuenta_numero' => '1000456789',
            'titular_qr' => 'FOLK COST TRAJES FOLKLORICOS', 'whatsapp' => '59164194195']);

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
