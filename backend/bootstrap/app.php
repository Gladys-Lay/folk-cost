<?php

use App\Http\Middleware\RegistrarActividad;
use App\Http\Middleware\VerificarRol;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias(['rol' => VerificarRol::class, 'actividad' => RegistrarActividad::class]);
        // Encabezados de seguridad en todas las respuestas
        $middleware->append(\App\Http\Middleware\EncabezadosSeguridad::class);
        // Desde el túnel público solo se abre la página del QR de pago
        $middleware->prepend(\App\Http\Middleware\SoloPagoEnTunel::class);
        // El botón "Cancelar" de la página del QR no lleva token CSRF: el enlace ya va firmado (código + vigencia)
        $middleware->validateCsrfTokens(except: ['pago/*']);
        // El túnel (Cloudflare) llega por https: así los enlaces y redirecciones de /pago salen con https
        $middleware->trustProxies(at: '*', headers: Request::HEADER_X_FORWARDED_PROTO);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Las rutas /api siempre responden en JSON (nunca con páginas HTML de error).
        $exceptions->shouldRenderJsonWhen(fn (Request $request) => $request->is('api/*') || $request->expectsJson());

        // Mensajes en español para los errores más comunes de la API.
        $exceptions->render(fn (AuthenticationException $e, Request $request) => $request->is('api/*')
            ? response()->json(['message' => 'No has iniciado sesión o tu sesión expiró.'], 401)
            : null);

        $exceptions->render(function (NotFoundHttpException $e, Request $request) {
            if ($request->is('api/*') && ($e->getMessage() === '' || str_starts_with($e->getMessage(), 'No query results') || str_starts_with($e->getMessage(), 'The route'))) {
                return response()->json(['message' => 'El recurso solicitado no existe.'], 404);
            }
        });
    })->create();
