<?php

use App\Http\Controllers\ImagenController;
use App\Http\Controllers\PagoQrController;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => response()->json([
    'sistema' => config('app.name'),
    'mensaje' => 'Backend funcionando. La API está en /api (ej.: /api/catalogo/vestimentas).',
]));

Route::get('/imagenes/{ruta}', ImagenController::class)->where('ruta', '(vestimentas|tiendas|eventos|carrusel|qr)/[A-Za-z0-9._-]+');

// Página que se abre al escanear el QR de pago con cualquier lector (enlace firmado: ?v=vigencia&f=firma)
Route::get('/pago/{codigo}', PagoQrController::class)->where('codigo', '[A-Za-z0-9-]+')->middleware('throttle:60,1');
Route::post('/pago/{codigo}/pagar', [PagoQrController::class, 'pagar'])->where('codigo', '[A-Za-z0-9-]+')->middleware('throttle:10,1');
