# Folk Cost — Backend (API)

Laravel 12 + PostgreSQL + Laravel Sanctum. Lo consume el frontend React de `C:\folkcost\frontend`.
La guía de instalación paso a paso está en `C:\folkcost\README.md`.

## Comandos útiles (en la terminal de Laragon, dentro de `C:\folkcost\backend`)

| Comando | Para qué |
|---|---|
| `php artisan serve` | Encender la API en http://localhost:8000 |
| `php artisan migrate:fresh --seed` | Borrar todo y cargar de nuevo los datos de ejemplo |
| `php artisan test` | Ejecutar las 34 pruebas automáticas |
| `php artisan route:list --path=api` | Ver todas las direcciones de la API |
| `php artisan config:clear` | Aplicar cambios hechos en `.env` |

## Estructura

```
app/
├── Models/                  una clase por tabla
├── Http/Controllers/Api/    reciben las peticiones y responden JSON
│   └── Admin/               solo para el administrador
├── Http/Requests/           VALIDACIONES de formularios (reglas + mensajes)
├── Http/Middleware/VerificarRol.php   permisos por rol
├── Services/
│   ├── Cotizador.php        fórmula del precio y personalización
│   ├── PedidoService.php    pedidos, estados, pagos e inventario
│   ├── ReporteService.php   consultas SQL de reportes
│   └── Notificador.php      envío de correos sin romper la operación
└── Notifications/           los correos (bienvenida, recuperación, pedido, pago...)
database/migrations/         definición de las tablas
database/seeders/            datos de ejemplo
routes/api.php               todas las rutas de la API
lang/es/                     mensajes en español
tests/Feature/               pruebas automáticas
```

## Tablas

| Tabla | Qué guarda |
|---|---|
| `users` | Usuarios con rol `admin` o `cliente`, celular y si están activos |
| `personal_access_tokens` | Sesiones iniciadas (tokens de Sanctum) → `users` |
| `codigos_verificacion` | Códigos de 6 dígitos para recuperar la contraseña (cifrados, vencen en 15 min) → `users` |
| `migrations` | Interna de Laravel: anota qué tablas ya se crearon. Es la única sin relaciones |
| `danzas` | Morenada, Caporales, Diablada, Tinku, Saya… |
| `materiales` | Telas, decoración, pedrería, bordado y accesorios con precio y stock |
| `vestimentas` | Trajes: danza, tipo, complejidad, mano de obra, días, foto |
| `vestimenta_material` | Receta: qué material, para qué componente, cuánto, y si el cliente puede cambiarlo |
| `pedidos` | **Fletes**: grupo (grande/pequeño), personalizado o salida, evento, prendas por talla (JSON), precios congelados, recojo, devolución, estado y fechas de reserva/entrega/devolución |
| `prendas` | Trajes físicos para flete: código, talla, número de salidas y estado (disponible, reservada, fletada, mantenimiento, baja) → `vestimentas` |
| `pedido_prendas` | Prendas apartadas o entregadas en cada flete, con su número de salida → `pedidos`, `prendas` |
| `cambios_contrasena` | Quién cambió su contraseña, cómo (Mi cuenta o recuperación), IP, navegador y hora → `users` |
| `pedido_detalles` | Materiales que eligió el cliente para ese pedido |
| `pedido_estados` | Historial de cambios de estado |
| `pagos` | Adelantos y pagos: monto, método, comprobante, fecha |
| `movimientos_inventario` | Kardex: entradas, salidas y ajustes de stock |
| `accesos` | Bitácora: quién ingresó (o intentó), cuándo, desde qué navegador/IP, última actividad, cuándo y cómo salió → `users`, `personal_access_tokens` |

La base tiene además **28 reglas CHECK** (precios y montos positivos, estados válidos, salida posterior al ingreso, etc.) y un **comentario en cada tabla**. En pgAdmin se ven en *Tabla → Constraints → Check* y en *Properties → Comment*.

## Reglas del negocio (validadas en el servidor)

- **Precio por prenda** = materiales + mano de obra + recargo por complejidad (baja 0 %, media 10 %, alta 25 %).
- En los componentes **personalizables** el cliente solo puede elegir materiales **activos** de la **misma categoría**.
- La **fecha de entrega** no puede ser antes de los días de confección de la vestimenta.
- Talla "Medida" exige escribir las medidas.
- Flujo de estados: pendiente → en confección → terminado → entregado (o cancelado desde pendiente / en confección).
- Al pasar a **en confección** se descuenta el stock; si falta material, no deja avanzar. Si se cancela, el material vuelve.
- **No se entrega** un pedido con saldo pendiente. Un pago no puede superar el saldo. Transferencia/QR exigen comprobante.
- Cancelar exige un motivo. El cliente solo puede cancelar mientras está pendiente.
- El stock no se edita a mano: se mueve con entradas, salidas o ajustes (queda en el kardex).
- No se borran materiales, danzas o vestimentas que ya se usan: se desactivan.
- **Flete sin personalizar:** solo prendas disponibles de la salida elegida; precio = precio de esa salida × prendas.
- **Flete personalizado:** precio por prenda = flete de 1ra salida + max(0, materiales elegidos − materiales del modelo) + mano de obra × (1 + complejidad); si son menos de 24 prendas se suma 30 % sobre (cambios + mano de obra). El recojo debe respetar los días de confección.
- **Reserva:** el primer cobro debe ser de al menos Bs 5 (`ADELANTO_MINIMO`); al registrarlo el flete pasa a *reservado* y se apartan las prendas. Los personalizados pasan por *en confección* (descuenta materiales) y *listo* (crea las prendas nuevas).
- **Entrega:** solo con saldo 0. **Devolución:** las prendas vuelven a *disponible* con `salidas + 1`. **Cancelación:** se liberan las prendas (y los materiales si estaba en confección).
- Código de flete `FLE-AAAA-0001`; código de prenda por danza (`CAP-0001`).
- Nombre de usuario: solo letras, espacios, punto, apóstrofo o guion.
- Contraseñas: mínimo 8 caracteres, con mayúscula, minúscula y número.
- Recuperación en 3 pasos: correo → código de 6 dígitos (15 min, máximo 5 intentos) → nueva contraseña (distinta de la anterior). Al cambiarla se cierran las demás sesiones.
- **Accesos:** se anota cada ingreso (o intento fallido). El navegador avisa cada minuto que sigue activo y, al cerrar la pestaña, envía la salida. Si vuelve a abrir en menos de 2 min (recargar) es la misma visita. Sin actividad por 30 min la visita se cierra como *inactividad*. Horas mostradas en hora de Bolivia (`ZONA_HORARIA`).
- Login: 6 intentos por minuto; correos: 5 por minuto. La recuperación no revela si un correo existe.

## API (prefijo `/api`)

**Acceso:** `POST auth/registro`, `POST auth/login`, `POST auth/olvide-contrasena` (envía el código), `POST auth/verificar-codigo`,
`POST auth/restablecer-contrasena`,
`POST auth/salida` (al cerrar la página), `POST auth/actividad`🔒, `POST auth/logout`🔒, `GET auth/yo`🔒, `PUT auth/perfil`🔒, `PUT auth/contrasena`🔒

**Catálogo (público):** `GET catalogo/danzas`, `GET catalogo/vestimentas?danza_id&tipo&q&orden&flete`,
`GET catalogo/vestimentas/{id}`, `POST catalogo/cotizar`

**Cliente 🔒:** `GET/POST mis-pedidos`, `GET mis-pedidos/{id}`, `POST mis-pedidos/{id}/cancelar`

**Administrador 🔒 (prefijo `admin/`):** `danzas`, `materiales` (+ `materiales/{id}/movimientos`), `vestimentas` (CRUD; la foto va
como multipart), `pedidos` (+ `PATCH pedidos/{id}/estado`, `PATCH pedidos/{id}/notas`, `POST/DELETE pedidos/{id}/pagos`),
`clientes`, `accesos?desde&hasta&resultado&rol&q&user_id`, `accesos/resumen`, `accesos/exportar`, `reportes/resumen`, `reportes/{tipo}` y `reportes/{tipo}/exportar`
con tipo = `ventas | ingresos | vestimentas | estados | materiales | clientes | stock-bajo`
y filtros `desde, hasta, agrupar (dia|semana|mes), danza_id, estado, metodo`.

Las fotos se sirven en `http://localhost:8000/imagenes/vestimentas/...` (no hace falta `storage:link`).
