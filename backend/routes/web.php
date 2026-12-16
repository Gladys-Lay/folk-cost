<?php

use App\Http\Controllers\ImagenController;
use App\Http\Controllers\PagoQrController;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => response()->json([
    'sistema' => config('app.name'),
    'mensaje' => 'Backend funcionando. La API está en /api (ej.: /api/catalogo/vestimentas).',
]));

Route::get('/imagenes/{ruta}', ImagenController::class)->where('ruta', '(vestimentas|eventos|carrusel|qr)/[A-Za-z0-9._-]+');

// Página que se abre al escanear el QR de pago (solo un token aleatorio: sin código de pedido ni datos del cliente)
Route::get('/pago/{token}', PagoQrController::class)->where('token', '[A-Za-z0-9-]+')->middleware('throttle:60,1');
Route::post('/pago/{token}/pagar', [PagoQrController::class, 'pagar'])->where('token', '[A-Za-z0-9-]+')->middleware('throttle:10,1');
