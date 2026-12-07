<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
 | Reglas de integridad dentro de PostgreSQL (CHECK) y descripción de cada tabla (COMMENT).
 | Aunque alguien modifique datos directamente en pgAdmin, la base de datos no acepta valores
 | imposibles: precios negativos, estados inventados, pagos de 0 Bs, etc.
 | (En SQLite, que solo se usa en las pruebas automáticas, se omite.)
 */
return new class extends Migration
{
    private array $reglas = [
        'users' => [
            'chk_users_rol' => "rol IN ('admin', 'cliente')",
        ],
        'materiales' => [
            'chk_materiales_categoria' => "categoria IN ('Tela', 'Decoración', 'Pedrería', 'Bordado', 'Accesorio')",
            'chk_materiales_precio' => 'precio_unitario > 0',
            'chk_materiales_stock' => 'stock >= 0 AND stock_minimo >= 0',
        ],
        'vestimentas' => [
            'chk_vestimentas_tipo' => "tipo IN ('Mujer', 'Hombre', 'Niño', 'Unisex')",
            'chk_vestimentas_complejidad' => "complejidad IN ('baja', 'media', 'alta')",
            'chk_vestimentas_mano_obra' => 'costo_mano_obra >= 0',
            'chk_vestimentas_dias' => 'dias_confeccion BETWEEN 1 AND 365',
            'chk_vestimentas_salidas' => 'precio_salida_1 > 0 AND precio_salida_2 > 0 AND precio_salida_3 > 0',
            'chk_vestimentas_oferta' => 'oferta BETWEEN 0 AND 90',
        ],
        'prendas' => [
            'chk_prendas_talla' => "talla IN ('S', 'M', 'L', 'XL', '4', '6', '8', '10', '12', '14')",
            'chk_prendas_estado' => "estado IN ('disponible', 'reservada', 'alquilada', 'mantenimiento', 'baja')",
        ],
        'vestimenta_material' => [
            'chk_receta_cantidad' => 'cantidad > 0',
        ],
        'pedidos' => [
            'chk_pedidos_estado' => "estado IN ('pendiente', 'reservado', 'en_confeccion', 'listo', 'entregado', 'devuelto', 'cancelado')",
            'chk_pedidos_tipo' => "tipo IN ('alquiler', 'confeccion')",
            'chk_pedidos_alquiler' => "tipo <> 'alquiler' OR (salida IS NOT NULL AND fecha_devolucion IS NOT NULL)",
            'chk_pedidos_grupo' => "grupo IN ('grande', 'pequeno')",
            'chk_pedidos_salida' => 'salida IS NULL OR salida BETWEEN 1 AND 3',
            'chk_pedidos_devolucion' => 'fecha_devolucion IS NULL OR fecha_devolucion >= fecha_entrega',
            'chk_pedidos_cantidad' => 'cantidad > 0',
            'chk_pedidos_comision' => 'descuento >= 0 AND comision >= 0 AND recargo_atraso >= 0 AND comision_porcentaje BETWEEN 0 AND 0.5',
            'chk_pedidos_montos' => 'precio_flete >= 0 AND precio_unitario > 0 AND monto_total > 0 AND costo_materiales >= 0 AND costo_mano_obra >= 0 AND recargo_grupo >= 0',
        ],
        'cotizaciones' => [
            'chk_cotizaciones_estado' => "estado IN ('solicitada', 'enviada', 'aceptada', 'rechazada', 'vencida')",
            'chk_cotizaciones_grupo' => "grupo IN ('grande', 'pequeno')",
            'chk_cotizaciones_cita' => "cita_estado IS NULL OR cita_estado IN ('pendiente', 'atendida', 'no_asistio')",
            'chk_cotizaciones_adelanto' => 'adelanto_monto IS NULL OR adelanto_monto > 0',
            'chk_cotizaciones_montos' => 'cantidad > 0 AND precio_calculado >= 0 AND precio_unitario > 0 AND monto_total > 0',
        ],
        'tiendas' => [
            'chk_tiendas_telefono' => "telefono ~ '^[67][0-9]{7}$'",
            'chk_tiendas_comision' => 'comision >= 0 AND comision <= 0.5',
        ],
        'eventos' => [
            'chk_eventos_fechas' => 'fecha_fin IS NULL OR fecha_fin >= fecha_inicio',
        ],
        'consultas' => [
            'chk_consultas_estado' => "estado IN ('nueva', 'atendida')",
            'chk_consultas_asunto' => "asunto IN ('alquiler', 'confeccion', 'ninos', 'otro')",
        ],
        'pedido_detalles' => [
            'chk_detalles_cantidad' => 'cantidad > 0 AND precio_unitario >= 0',
        ],
        'pedido_estados' => [
            'chk_historial_estado' => "estado IN ('pendiente', 'reservado', 'en_confeccion', 'listo', 'entregado', 'devuelto', 'cancelado')",
        ],
        'pagos' => [
            'chk_pagos_monto' => 'monto > 0',
            'chk_pagos_metodo' => "metodo IN ('efectivo', 'transferencia', 'qr')",
            'chk_pagos_tipo' => "tipo IN ('adelanto', 'saldo', 'otro')",
        ],
        'movimientos_inventario' => [
            'chk_movimientos_tipo' => "tipo IN ('entrada', 'salida', 'ajuste')",
            'chk_movimientos_cantidad' => 'cantidad >= 0 AND stock_resultante >= 0',
        ],
        'accesos' => [
            'chk_accesos_resultado' => "resultado IN ('exitoso', 'fallido', 'bloqueado')",
            'chk_accesos_horas' => 'salida_en IS NULL OR salida_en >= ingreso_en',
        ],
        'cambios_contrasena' => [
            'chk_cambios_metodo' => "metodo IN ('perfil', 'recuperacion')",
        ],
    ];

    private array $comentarios = [
        'users' => 'Usuarios del sistema: clientes y administradores del taller',
        'personal_access_tokens' => 'Sesiones iniciadas (tokens de Laravel Sanctum) de cada usuario',
        'codigos_verificacion' => 'Códigos de 6 dígitos enviados por correo para recuperar la contraseña',
        'accesos' => 'Bitácora de accesos: quién ingresó, a qué hora salió y los intentos fallidos',
        'cambios_contrasena' => 'Registro de cambios de contraseña: quién, cómo y a qué hora',
        'prendas' => 'Trajes físicos para alquilar, con su talla, número de salidas y estado',
        'vestimenta_fotos' => 'Fotos adicionales (galería) de cada traje',
        'cotizaciones' => 'Cotizaciones de confección: solicitud del cliente, cálculo, ajuste del taller y respuesta',
        'configuraciones' => 'Datos del negocio y parámetros (WhatsApp, redes, moneda, adelanto mínimo...)',
        'consultas' => 'Consultas enviadas desde el formulario de contacto',
        'tiendas' => 'Tiendas afiliadas que alquilan sus trajes por Folk Cost (dirección, teléfono, QR de pago y comisión)',
        'danza_tienda' => 'Danzas en las que se especializa cada tienda afiliada',
        'eventos' => 'Entradas y fiestas folklóricas para las que se alquilan o confeccionan trajes',
        'carrusel' => 'Imágenes del carrusel de la página principal',
        'dispositivos_confianza' => 'Equipos en los que el administrador ya verificó su código OTP',
        'pedido_prendas' => 'Prendas apartadas o entregadas en cada alquiler',
        'danzas' => 'Danzas folclóricas que agrupan las vestimentas',
        'materiales' => 'Materiales del taller con su precio y stock (inventario)',
        'vestimentas' => 'Trajes del catálogo: categoría, danza, precio de alquiler por salida y datos de confección',
        'vestimenta_material' => 'Receta: materiales y cantidades que lleva cada vestimenta por prenda',
        'pedidos' => 'Pedidos de alquiler o de confección: grupo, prendas, evento, fechas y montos',
        'pedido_detalles' => 'Materiales de cada pedido de confección',
        'pedido_estados' => 'Historial de cambios de estado de cada pedido',
        'pagos' => 'Cobros de cada pedido: adelanto de reserva y saldo',
        'movimientos_inventario' => 'Kardex: entradas, salidas y ajustes de stock',
        'migrations' => 'Tabla interna de Laravel: registro de migraciones ejecutadas',
    ];

    public function up(): void
    {
        if (DB::connection()->getDriverName() !== 'pgsql') {
            return;
        }

        foreach ($this->reglas as $tabla => $checks) {
            foreach ($checks as $nombre => $condicion) {
                DB::statement("ALTER TABLE {$tabla} ADD CONSTRAINT {$nombre} CHECK ({$condicion})");
            }
        }

        foreach ($this->comentarios as $tabla => $texto) {
            DB::statement("COMMENT ON TABLE {$tabla} IS ".DB::getPdo()->quote($texto));
        }
    }

    public function down(): void
    {
        if (DB::connection()->getDriverName() !== 'pgsql') {
            return;
        }

        foreach ($this->reglas as $tabla => $checks) {
            foreach (array_keys($checks) as $nombre) {
                DB::statement("ALTER TABLE {$tabla} DROP CONSTRAINT IF EXISTS {$nombre}");
            }
        }
    }
};
