<?php

use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Mail;

/*
 | php artisan correo:probar tucorreo@gmail.com
 | Envía un correo de prueba con la configuración del .env y explica el error si algo falla.
 */
Artisan::command('correo:probar {email}', function (string $email) {
    $mailer = config('mail.default');
    $this->info("Método de envío: {$mailer}");

    if ($mailer === 'log') {
        $this->warn('MAIL_MAILER=log: el correo NO sale a internet, se guarda en storage/logs/laravel.log.');
        $this->warn('Para enviarlo de verdad pon MAIL_MAILER=smtp en el .env y ejecuta php artisan config:clear.');
    } elseif ($mailer === 'brevo') {
        $clave = (string) config('mail.mailers.brevo.key');
        $this->line('API de Brevo · Clave: '.($clave ? substr($clave, 0, 12).'…' : '(vacía)').' · Remitente: '.config('mail.from.address'));
    } else {
        $smtp = config('mail.mailers.smtp');
        $this->line("Servidor: {$smtp['host']}:{$smtp['port']} · Usuario: {$smtp['username']} · Remitente: ".config('mail.from.address'));
    }

    try {
        $nombre = User::where('email', mb_strtolower($email))->value('name') ?? 'usuario';
    } catch (Throwable) {
        $nombre = 'usuario'; // la base de datos no es necesaria para probar el correo
    }

    try {
        Mail::raw(
            "¡Hola, {$nombre}!\n\nEste es un correo de prueba de ".config('app.name').".\nSi lo recibiste, el envío de códigos de verificación funciona.",
            fn ($m) => $m->to($email)->subject('Prueba de correo de '.config('app.name'))
        );
    } catch (Throwable $e) {
        $error = $e->getMessage();
        $this->error('No se pudo enviar: '.$error);

        $pista = match (true) {
            str_contains($error, 'BREVO_API_KEY') => 'Escribe tu clave API de Brevo (xkeysib-...) en BREVO_API_KEY del .env.',
            str_contains($error, '401') || str_contains($error, 'Key not found') => 'La clave de Brevo no es válida o fue borrada. Genera otra en Brevo → SMTP y API → Claves API.',
            str_contains($error, '403') => 'Brevo rechazó el envío (403). Revisa en Brevo que tu cuenta esté activada (a veces piden completar el perfil o verificar el teléfono) y que en Seguridad → IP autorizadas no esté bloqueada tu IP.',
            str_contains($error, 'unrecognised IP') || str_contains($error, 'IP address') => 'Brevo bloqueó tu IP. En Brevo: Seguridad → IP autorizadas → desactiva el bloqueo o autoriza tu IP, y vuelve a probar.',
            str_contains($error, 'sender') && str_contains($error, 'Brevo') => 'El remitente MAIL_FROM_ADDRESS no está verificado en Brevo (Remitentes).',
            str_contains($error, '535') || str_contains($error, 'Username and Password') || str_contains($error, 'Authentication') => 'El usuario o la contraseña SMTP son incorrectos (en Gmail debe ser la "contraseña de aplicación"; en Brevo, la "clave SMTP", no tu contraseña de acceso).',
            str_contains($error, 'sender') || str_contains($error, 'not verified') || str_contains($error, '550') => 'El remitente (MAIL_FROM_ADDRESS) no está verificado en el servicio de correo.',
            str_contains($error, 'Connection') || str_contains($error, 'timed out') || str_contains($error, 'resolve') => 'No hay conexión con el servidor de correo: revisa MAIL_HOST, MAIL_PORT y tu internet. Prueba MAIL_PORT=2525.',
            default => 'Revisa los datos MAIL_ del .env y vuelve a ejecutar php artisan config:clear.',
        };
        $this->warn('Pista: '.$pista);

        return 1;
    }

    if ($mailer === 'log') {
        $this->info('Listo: el correo de prueba quedó guardado al final de storage/logs/laravel.log.');
    } else {
        $this->info("Listo: correo enviado a {$email}. Revisa la bandeja de entrada y también Spam / Promociones.");
    }

    return 0;
})->purpose('Enviar un correo de prueba para revisar la configuración');

/*
 | RESPALDOS (backup = copia de seguridad de toda la información)
 |  php artisan folkcost:respaldo
 |  php artisan folkcost:restaurar folkcost-2026-11-24-020000.zip
 */
Artisan::command('folkcost:respaldo', function (App\Services\Respaldo $respaldo) {
    $r = $respaldo->crear();
    $this->info("Respaldo creado: storage/app/private/respaldos/{$r['archivo']} (".number_format($r['bytes'] / 1024, 0, ',', '.').' KB)');
    $this->line(array_sum($r['tablas']).' registros en '.count($r['tablas']).' tablas.');
})->purpose('Crear una copia de seguridad de la base de datos y las fotos');

Artisan::command('folkcost:restaurar {archivo} {--force : No pedir confirmación}', function (App\Services\Respaldo $respaldo, string $archivo) {
    if (! $this->option('force') && ! $this->confirm("Se BORRARÁN los datos actuales y se cargarán los de {$archivo}. ¿Continuar?")) {
        return 1;
    }
    $conteo = $respaldo->restaurar($archivo);
    $this->info('Datos restaurados: '.array_sum($conteo).' registros.');

    return 0;
})->purpose('Volver los datos al estado de un respaldo');

// Respaldo automático diario (requiere "php artisan schedule:work" o la tarea programada de Windows)
Illuminate\Support\Facades\Schedule::command('folkcost:respaldo')->dailyAt('02:00');

/*
 | CASO DE PRUEBA PARA EL QR EN LÍNEA
 |  php artisan folkcost:caso-qr
 | Crea una cotización de confección para el cliente de prueba, la envía como lo haría el taller
 | y muestra el enlace público del QR de pago (abre con tunel-qr.ps1 activo).
 */
Artisan::command('folkcost:caso-qr {--correo=cliente@folkcost.test : Cliente al que se le crea el caso}', function (App\Services\CotizacionService $servicio) {
    $cliente = User::where('email', mb_strtolower($this->option('correo')))->first()
        ?? User::where('rol', 'cliente')->orderBy('id')->first();
    if (! $cliente) {
        $this->error('No hay ningún cliente registrado.');

        return 1;
    }

    $cot = null;
    foreach (App\Models\Vestimenta::where('activo', true)->inRandomOrder()->get() as $traje) {
        $tallas = array_slice($traje->tallas ?? [], 0, 2);
        if (! $tallas) {
            continue;
        }
        try {
            $cot = $servicio->solicitar($cliente, $traje, [
                'tallas' => array_fill_keys($tallas, 12),   // 24 prendas: grupo grande
                'nombre_grupo' => 'Fraternidad Demo QR',
                'evento' => 'Entrada universitaria',
                'fecha_requerida' => now()->addDays(max(1, (int) $traje->dias_confeccion) + 14)->toDateString(),
                'notas_cliente' => 'Caso creado para probar el QR de pago en línea.',
            ]);
            break;
        } catch (Throwable $e) {
            continue;   // ese traje no se puede cotizar (sin materiales, tallas...): prueba con otro
        }
    }
    if (! $cot) {
        $this->error('Ningún traje activo se pudo cotizar.');

        return 1;
    }

    $cot = $servicio->enviar($cot, ['mensaje_taller' => 'Cotización de prueba para el QR en línea.']);
    $qr = App\Services\Recibos::qrPago($cot->adelanto_requerido, 'Adelanto '.$cot->codigo, $cot->codigo);

    $this->info("Caso creado: {$cot->codigo} · {$cot->vestimenta->nombre} · {$cot->cantidad} trajes · cliente {$cliente->name}");
    $this->line('Total: Bs '.number_format($cot->monto_total, 2, ',', '.').' · Adelanto por QR: Bs '.number_format($cot->adelanto_requerido, 2, ',', '.'));
    $this->line('');
    $this->line('Enlace del QR (escanéalo o ábrelo en el celular):');
    $this->line($qr['enlace']);
    if (! str_starts_with($qr['enlace'], 'https://')) {
        $this->warn('El túnel no está activo: este enlace solo abre en esta PC. Inicia tunel-qr.ps1 y vuelve a crear el caso.');
    }
    // Para que Claude pueda abrirlo en el navegador
    @file_put_contents(storage_path('app/ultimo-caso-qr.txt'), $qr['enlace']);

    return 0;
})->purpose('Crear una cotización de prueba y mostrar el enlace de su QR de pago');
