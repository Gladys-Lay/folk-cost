<?php

use App\Http\Controllers\Api\Admin\AccesoController;
use App\Http\Controllers\Api\Admin\ClienteController;
use App\Http\Controllers\Api\Admin\DanzaController;
use App\Http\Controllers\Api\Admin\MaterialController;
use App\Http\Controllers\Api\Admin\ConfiguracionController;
use App\Http\Controllers\Api\Admin\CotizacionController;
use App\Http\Controllers\Api\Admin\PedidoController;
use App\Http\Controllers\Api\ConsultaController;
use App\Http\Controllers\Api\MisCotizacionesController;
use App\Http\Controllers\Api\Admin\PrendaController;
use App\Http\Controllers\Api\Admin\ReporteController;
use App\Http\Controllers\Api\Admin\VestimentaController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CatalogoController;
use App\Http\Controllers\Api\MisPedidosController;
use App\Http\Controllers\Api\ReciboController;
use App\Http\Controllers\Api\TiendaPublicaController;
use App\Http\Controllers\Api\Admin\TiendaController;
use App\Http\Controllers\Api\Admin\EventoController;
use App\Http\Controllers\Api\Admin\CarruselController;
use App\Http\Controllers\Api\Admin\RespaldoController;
use Illuminate\Support\Facades\Route;

/* Todas estas rutas empiezan con /api  (ej.: http://localhost:8000/api/auth/login) */

// ---------- Acceso ----------
Route::prefix('auth')->group(function () {
    Route::post('registro', [AuthController::class, 'registro'])->middleware('throttle:correos');
    Route::post('login', [AuthController::class, 'login'])->middleware('throttle:login');
    Route::post('login/verificar', [AuthController::class, 'verificarIngreso'])->middleware('throttle:codigos');
    Route::post('login/reenviar', [AuthController::class, 'reenviarIngreso'])->middleware('throttle:otp');
    Route::post('olvide-contrasena', [AuthController::class, 'olvideContrasena'])->middleware('throttle:correos');
    Route::post('verificar-codigo', [AuthController::class, 'verificarCodigo'])->middleware('throttle:codigos');
    Route::post('restablecer-contrasena', [AuthController::class, 'restablecerContrasena'])->middleware('throttle:codigos');

    // El navegador avisa que cerró la página (navigator.sendBeacon, sin encabezados: el token va en el cuerpo)
    Route::post('salida', [AuthController::class, 'salida'])->middleware('throttle:cotizar');

    Route::middleware(['auth:sanctum', 'actividad'])->group(function () {
        Route::post('actividad', fn () => response()->noContent());   // "latido" cada minuto
        Route::post('logout', [AuthController::class, 'logout']);
        Route::get('yo', [AuthController::class, 'yo']);
        Route::put('perfil', [AuthController::class, 'actualizarPerfil']);
        Route::put('contrasena', [AuthController::class, 'cambiarContrasena']);
        Route::post('otp', [AuthController::class, 'pedirCodigo'])->middleware('throttle:otp');
    });
});

// ---------- Catálogo público ----------
Route::prefix('catalogo')->group(function () {
    Route::get('danzas', [CatalogoController::class, 'danzas']);
    Route::get('vestimentas', [CatalogoController::class, 'vestimentas']);
    Route::get('vestimentas/{vestimenta}', [CatalogoController::class, 'vestimenta']);
    Route::get('categorias', [CatalogoController::class, 'categorias']);
    Route::post('cotizar', [CatalogoController::class, 'cotizar'])->middleware('throttle:cotizar');
    Route::post('cotizar-confeccion', [CatalogoController::class, 'cotizarConfeccion'])->middleware('throttle:cotizar');
});

// ---------- Webhook del banco (simulado): aviso de pago firmado con HMAC ----------
Route::post('webhooks/banco', \App\Http\Controllers\Api\WebhookBancoController::class)->middleware('throttle:30,1');

// ---------- Datos del negocio y formulario de contacto (públicos) ----------
Route::get('configuracion', [CatalogoController::class, 'configuracion']);
Route::post('consultas', [ConsultaController::class, 'store'])->middleware('throttle:correos');
Route::get('recibos/verificar/{codigo}', [ReciboController::class, 'verificar'])->middleware('throttle:cotizar');
Route::get('tiendas', [TiendaPublicaController::class, 'index']);
Route::get('tiendas/{tienda}', [TiendaPublicaController::class, 'show']);
Route::get('eventos', [TiendaPublicaController::class, 'eventos']);
Route::get('carrusel', [TiendaPublicaController::class, 'carrusel']);
Route::get('comprobantes/cotizacion/{cotizacion}', [MisCotizacionesController::class, 'comprobante'])->middleware(['auth:sanctum']);
Route::get('comprobantes/{pedido}', [ReciboController::class, 'comprobante'])->middleware(['auth:sanctum']);

// ---------- Cliente con sesión ----------
Route::middleware(['auth:sanctum', 'actividad', 'rol:cliente'])->prefix('mis-pedidos')->group(function () {
    Route::get('/', [MisPedidosController::class, 'index']);
    Route::post('/', [MisPedidosController::class, 'store']);
    Route::get('horas-cita', [MisPedidosController::class, 'horasCita']);
    // Confección: solicitudes de cotización
    Route::get('cotizaciones', [MisCotizacionesController::class, 'index']);
    Route::post('cotizaciones', [MisCotizacionesController::class, 'store']);
    Route::get('cotizaciones/horas-cita', [MisCotizacionesController::class, 'horasCita']);
    Route::get('cotizaciones/{cotizacion}', [MisCotizacionesController::class, 'show']);
    Route::post('cotizaciones/{cotizacion}/cita', [MisCotizacionesController::class, 'cita']);
    Route::post('cotizaciones/{cotizacion}/adelanto', [MisCotizacionesController::class, 'adelanto'])->middleware('throttle:10,1');
    Route::get('cotizaciones/{cotizacion}/recibo-adelanto', [MisCotizacionesController::class, 'reciboAdelanto']);
    Route::get('cotizaciones/{cotizacion}/qr-pago', [MisCotizacionesController::class, 'qrPago']);
    Route::post('cotizaciones/{cotizacion}/responder', [MisCotizacionesController::class, 'responder']);
    Route::get('{pedido}', [MisPedidosController::class, 'show']);
    Route::post('{pedido}/cancelar', [MisPedidosController::class, 'cancelar']);
    Route::post('{pedido}/reserva/codigo', [MisPedidosController::class, 'codigoReserva'])->middleware('throttle:otp');
    Route::post('{pedido}/reserva', [MisPedidosController::class, 'confirmarReserva'])->middleware('throttle:codigos');
    Route::post('{pedido}/comprobante', [MisPedidosController::class, 'comprobante']);
    Route::post('{pedido}/finalizar', [MisPedidosController::class, 'finalizar']);
    Route::get('{pedido}/recibo', [ReciboController::class, 'cliente']);
});

// ---------- Administrador ----------
Route::middleware(['auth:sanctum', 'actividad', 'rol:admin'])->prefix('admin')->group(function () {
    Route::apiResource('danzas', DanzaController::class)->except('show');
    Route::apiResource('materiales', MaterialController::class)->parameters(['materiales' => 'material']);
    Route::post('materiales/{material}/movimientos', [MaterialController::class, 'movimiento']);
    Route::apiResource('vestimentas', VestimentaController::class);
    Route::post('vestimentas/{vestimenta}/fotos', [VestimentaController::class, 'subirFotos']);
    Route::delete('vestimentas/{vestimenta}/fotos/{foto}', [VestimentaController::class, 'borrarFoto']);
    Route::get('cotizaciones', [CotizacionController::class, 'index']);
    Route::get('cotizaciones/{cotizacion}', [CotizacionController::class, 'show']);
    Route::post('cotizaciones/{cotizacion}/calcular', [CotizacionController::class, 'calcular']);
    Route::post('cotizaciones/{cotizacion}/enviar', [CotizacionController::class, 'enviar']);
    Route::post('cotizaciones/{cotizacion}/cita', [CotizacionController::class, 'estadoCita']);
    Route::get('consultas', [ConsultaController::class, 'index']);
    Route::patch('consultas/{consulta}', [ConsultaController::class, 'atender']);
    Route::get('configuracion', [ConfiguracionController::class, 'show']);
    Route::put('configuracion', [ConfiguracionController::class, 'update']);
    Route::post('configuracion/qr', [ConfiguracionController::class, 'subirQr']);
    Route::delete('configuracion/qr', [ConfiguracionController::class, 'quitarQr']);
    // Tiendas afiliadas, eventos, carrusel (fotos) y respaldos
    Route::get('tiendas', [TiendaController::class, 'index']);
    Route::post('tiendas', [TiendaController::class, 'store']);
    Route::get('tiendas/{tienda}', [TiendaController::class, 'show']);
    Route::post('tiendas/{tienda}', [TiendaController::class, 'update']);   // POST porque lleva fotos (multipart)
    Route::delete('tiendas/{tienda}', [TiendaController::class, 'destroy']);
    Route::get('eventos', [EventoController::class, 'index']);
    Route::post('eventos', [EventoController::class, 'store']);
    Route::post('eventos/{evento}', [EventoController::class, 'update']);
    Route::delete('eventos/{evento}', [EventoController::class, 'destroy']);
    Route::get('carrusel', [CarruselController::class, 'index']);
    Route::post('carrusel', [CarruselController::class, 'store']);
    Route::post('carrusel/{diapositiva}', [CarruselController::class, 'update']);
    Route::delete('carrusel/{diapositiva}', [CarruselController::class, 'destroy']);
    Route::get('adelantos-qr', \App\Http\Controllers\Api\Admin\AdelantoQrController::class);   // solo lectura
    Route::get('respaldos', [RespaldoController::class, 'index']);
    Route::post('respaldos', [RespaldoController::class, 'store']);
    Route::get('respaldos/{archivo}', [RespaldoController::class, 'descargar'])->where('archivo', 'folkcost-[0-9-]+\.zip');
    Route::get('prendas', [PrendaController::class, 'index']);
    Route::post('prendas', [PrendaController::class, 'store']);
    Route::patch('prendas/{prenda}', [PrendaController::class, 'update']);

    Route::get('pedidos', [PedidoController::class, 'index']);
    Route::get('pedidos/{pedido}', [PedidoController::class, 'show']);
    Route::patch('pedidos/{pedido}/estado', [PedidoController::class, 'cambiarEstado']);
    Route::patch('pedidos/{pedido}/notas', [PedidoController::class, 'notas']);
    Route::patch('pedidos/{pedido}/corregir', [PedidoController::class, 'corregir']);
    Route::patch('pedidos/{pedido}/entrega', [PedidoController::class, 'entrega']);
    Route::get('pedidos/{pedido}/recibo', [ReciboController::class, 'admin']);
    Route::post('pedidos/{pedido}/pagos', [PedidoController::class, 'registrarPago']);
    Route::delete('pedidos/{pedido}/pagos/{pago}', [PedidoController::class, 'anularPago']);
    Route::post('pedidos/{pedido}/comprobante/aprobar', [PedidoController::class, 'aprobarComprobante']);
    Route::post('pedidos/{pedido}/comprobante/rechazar', [PedidoController::class, 'rechazarComprobante']);
    Route::get('comprobantes-por-verificar', [PedidoController::class, 'porVerificar']);

    Route::get('clientes', [ClienteController::class, 'index']);
    Route::post('clientes', [ClienteController::class, 'store']);
    Route::get('clientes/{cliente}', [ClienteController::class, 'show']);
    Route::patch('clientes/{cliente}', [ClienteController::class, 'update']);

    Route::get('accesos', [AccesoController::class, 'index']);
    Route::get('accesos/resumen', [AccesoController::class, 'resumen']);
    Route::get('accesos/exportar', [AccesoController::class, 'exportar']);

    Route::get('reportes/resumen', [ReporteController::class, 'resumen']);
    Route::get('reportes', [ReporteController::class, 'tipos']);
    Route::get('reportes/{tipo}/exportar', [ReporteController::class, 'exportar']);
    Route::get('reportes/{tipo}', [ReporteController::class, 'ver']);
});
