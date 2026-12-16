<?php

return [
    // Dirección del frontend React: los enlaces de los correos (ej. restablecer contraseña) apuntan aquí.
    'frontend_url' => env('FRONTEND_URL', 'http://localhost:5173'),

    // Dirección pública del backend para el enlace del QR de pago (/pago/...). Si corre tunel-qr.ps1, se usa la URL del túnel.
    'url_publica' => env('URL_PUBLICA', env('APP_URL', 'http://localhost:8000')),

    // Tonos para diseñar la confección (el taller marca en cada tela cuáles consigue)
    'tonos' => [
        ['id' => 'verde', 'nombre' => 'Verde esmeralda', 'hex' => '#1f7a4d'],
        ['id' => 'oliva', 'nombre' => 'Verde oliva', 'hex' => '#5f6b24'],
        ['id' => 'guindo', 'nombre' => 'Guindo', 'hex' => '#7a1f2b'],
        ['id' => 'rojo', 'nombre' => 'Rojo carmesí', 'hex' => '#b3202c'],
        ['id' => 'azul', 'nombre' => 'Azul rey', 'hex' => '#1f4fa3'],
        ['id' => 'morado', 'nombre' => 'Morado', 'hex' => '#5b2a86'],
        ['id' => 'negro', 'nombre' => 'Negro', 'hex' => '#1d1a18'],
        ['id' => 'perla', 'nombre' => 'Blanco perla', 'hex' => '#efe8d8'],
    ],

    // En Docker: dirección interna del contenedor del túnel (cloudflared). De ahí se lee la URL pública del QR.
    'tunel_metricas' => env('TUNEL_METRICAS'),

    // Banco simulado (proyecto académico): si está en true, la página del QR tiene el botón «Cancelar» que registra
    // el pago sin mover dinero real. En un uso real se pone BANCO_DEMO=false: el cliente paga desde la app de su banco,
    // sube la foto del comprobante y el administrador lo verifica.
    'banco_demo' => (bool) env('BANCO_DEMO', true),

    // Secreto compartido con el banco (simulado) para firmar los avisos del webhook. Vacío = se deriva de APP_KEY.
    'webhook_secreto' => env('WEBHOOK_BANCO_SECRETO'),

    // Zona horaria para mostrar horas en los reportes (las fechas se guardan en UTC)
    'zona_horaria' => env('ZONA_HORARIA', 'America/La_Paz'),

    // ---------- Reglas del flete ----------

    // Desde cuántas prendas un flete es de "grupo grande" (2 docenas: Gran Poder, entradas universitarias...)
    'grupo_grande_desde' => (int) env('GRUPO_GRANDE_DESDE', 24),

    // Porcentaje del total que se paga para reservar (0.30 = 30 %). Se redondea al boliviano entero.
    'porcentaje_reserva' => (float) env('PORCENTAJE_RESERVA', 0.30),
    // Adelanto para empezar una confección (el taller lo acepta al revisar el comprobante)
    'porcentaje_adelanto_confeccion' => (float) env('PORCENTAJE_ADELANTO_CONFECCION', 0.10),

    // Recargo si el grupo devuelve los trajes después de la fecha acordada (0.10 = 10 % del total)
    'porcentaje_atraso' => (float) env('PORCENTAJE_ATRASO', 0.10),

    // Horario de las citas para recoger (el cliente elige la hora al finalizar su reserva)
    'citas' => ['desde' => '09:00', 'hasta' => '18:30', 'cada_minutos' => 30],

    // Recargo cuando un grupo pequeño personaliza (no es rentable): se aplica sobre el costo de los cambios
    'recargo_grupo_pequeno' => (float) env('RECARGO_GRUPO_PEQUENO', 0.30),

    // Utilidad del taller sobre el costo de confección (materiales + mano de obra)
    'margen_confeccion' => (float) env('MARGEN_CONFECCION', 0.20),

    // Días que vale una cotización enviada
    'dias_validez_cotizacion' => (int) env('DIAS_VALIDEZ_COTIZACION', 7),

    // Precio sugerido de cada salida respecto a la 1ra (el admin puede escribir otro)
    'factor_salida' => [1 => 1.00, 2 => 0.80, 3 => 0.60],

    // Máximo de días entre el recojo y la devolución
    'dias_max_flete' => (int) env('DIAS_MAX_FLETE', 3),

    // Recargo por complejidad de confección, sobre la mano de obra de los trajes personalizados
    'recargo_complejidad' => [
        'baja' => 0.00,
        'media' => 0.10,
        'alta' => 0.25,
    ],

    // Respaldos (copias de seguridad): cuántos se guardan antes de borrar los más antiguos
    // Lo que el cliente deja como garantía al recoger trajes alquilados (se devuelve al devolver los trajes)
    'requisitos_alquiler' => [
        'Carnet de identidad físico (original)',
        'Una factura de agua, luz o gas de su domicilio',
    ],
    // Grupos grandes: lo deja el encargado del grupo, más efectivo por prenda (0 = sin efectivo)
    'requisitos_alquiler_grande' => [
        'Carnet de identidad físico del encargado del grupo',
        'Una factura de agua, luz o gas del encargado',
    ],
    'garantia_efectivo_prenda' => 10,

    'respaldos_guardar' => (int) env('RESPALDOS_GUARDAR', 10),

    /*
     | SEGURIDAD — fija en el código: NO se puede cambiar desde el panel (solo se muestra en Configuración).
     */
    'seguridad' => [
        'contrasena_minimo' => 8,                 // caracteres, con mayúscula, minúscula y número
        'intentos_login_por_minuto' => 6,
        'codigo_otp_digitos' => 6,
        'codigo_otp_minutos' => 10,
        'codigo_otp_intentos' => 5,
        'otp_para' => ['confirmar reserva', 'cambiar contraseña', 'cambiar correo', 'ingreso del administrador desde un equipo nuevo'],
        'sesion_inactiva_minutos' => 30,
    ],

    'tallas' => ['S', 'M', 'L', 'XL'],
    'tallas_ninos' => ['4', '6', '8', '10', '12', '14'],
];
