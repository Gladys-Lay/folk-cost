# Folk Cost — Guía para ponerlo en marcha

Sistema web de gestión de **alquiler y confección de vestimentas folklóricas bolivianas**. Los clientes alquilan trajes o piden la confección para su fraternidad; el taller administra catálogo, cotizaciones, pedidos, pagos, inventario y reportes.

```
C:\folkcost
├── backend    ← Laravel (API) + base de datos PostgreSQL
└── frontend   ← React (las pantallas)
```

---

## 1. Antes de empezar (una sola vez)

Necesitas tener instalados:
- **PostgreSQL 18**, con pgAdmin 4. Su contraseña es la que pusiste con `ALTER USER postgres PASSWORD ...`.
- **Laragon**: se usa solo por su **Terminal**, porque su PHP trae el módulo de PostgreSQL. No hace falta encender su PostgreSQL.
- **Node.js** 20 o más nuevo. Para revisarlo, escribe `node -v` en una terminal.

### Crear la base de datos
1. Abre **pgAdmin 4** → **Servers → PostgreSQL 18**.
2. Clic derecho en **Databases → Create → Database…**
3. En el nombre escribe `folkcost` y haz clic en **Save**.

---

## 2. Backend (terminal de Laragon)

Abre Laragon → botón **Terminal**, y escribe:

```
cd C:\folkcost\backend
composer install
copy .env.example .env
```

Abre `C:\folkcost\backend\.env` con VS Code y cambia esta línea por tu contraseña de PostgreSQL. Guarda con **Ctrl + S**:

```
DB_PASSWORD=tu_contraseña
```

Después, en la misma terminal:

```
php artisan key:generate
php artisan migrate --seed
php artisan serve
```

Deja esa ventana abierta. El backend queda en **http://localhost:8000**.

> **Ojo:** los comandos `php` y `composer` van en la terminal de **Laragon**. El PHP que instalaste aparte no puede conectarse a PostgreSQL.

---

## 3. Frontend (terminal de VS Code)

1. En VS Code: **Archivo → Abrir carpeta…** → elige `C:\folkcost`.
2. Abre una terminal: **Terminal → Nueva terminal**.
3. Escribe:

```
cd frontend
npm install
npm run dev
```

`npm install` solo hace falta la primera vez.

4. Abre en el navegador **http://localhost:5173**

---

## 4. Usuarios de prueba

| Rol | Correo | Contraseña |
|---|---|---|
| Administrador (tu cuenta) | `delaymet17@gmail.com` | `FolkCost2026` |
| Administrador de prueba | `admin@folkcost.test` | `Admin12345` |
| Cliente de prueba | `cliente@folkcost.test` | `Cliente12345` |

Las contraseñas deben tener **mínimo 8 caracteres, una mayúscula, una minúscula y un número**. Te recomiendo cambiar `FolkCost2026` desde **Mi cuenta** después de entrar.

También puedes crear clientes nuevos con **Crear cuenta**.

Los datos de ejemplo son 70 pedidos de los últimos 4 meses, con pagos, estados e inventario coherentes. Sirven para que el dashboard y los reportes tengan información. Para borrar todo y cargarlos de nuevo:
`php artisan migrate:fresh --seed`

---

## 5. Cada vez que quieras trabajar

1. **Laragon → Terminal**:
   ```
   cd C:\folkcost\backend
   php artisan serve
   ```
2. **VS Code → Terminal**:
   ```
   cd frontend
   npm run dev
   ```
3. Abre http://localhost:5173

PostgreSQL se enciende solo con Windows.

---

## 5.1 QR de pago en línea (escanearlo con el celular)

El QR de pago lleva un enlace a la página `/pago/{código}` del backend. Al escanearlo con cualquier lector de QR se abre esa página con el mismo QR, el monto vigente, el estado del pago y el detalle del pedido. La página se recarga sola cada 20 segundos.

**Una sola vez:** instala cloudflared (no pide cuenta):
```
winget install --id Cloudflare.cloudflared
```

**Cada vez que quieras probarlo:**
1. Deja corriendo `php artisan serve` (paso 5).
2. Haz doble clic en `C:\folkcost\tunel-qr.bat`. Aparece una dirección `https://….trycloudflare.com`.
3. Genera o recarga el QR en el sistema y escanéalo con el celular, que puede estar con datos móviles.
4. Para terminar, presiona **Ctrl + C** en esa ventana.

- La dirección cambia cada vez que abres el túnel, pero no hay que configurar nada: el script la guarda en `backend\storage\app\url-publica.txt` y la borra al cerrarlo.
- Desde la dirección del túnel **solo** se abre `/pago/...`; la API y el panel siguen solo en tu PC.
- Sin el túnel, el enlace usa `URL_PUBLICA` del `.env` (o `APP_URL`), que solo funciona en tu PC.

**Pago simulado (botón "Cancelar" en el celular):** en la página del QR aparece **Cancelar BOB …**. Primero pide confirmar, como lo haría la app del banco, y después:
1. El "banco" (`app/Services/BancoDemo.php`) arma un aviso `pago.completado` con un número de transacción y lo firma con HMAC-SHA256.
2. El **webhook** del sistema revisa la firma y el monto, y no registra dos veces la misma transacción. Luego registra el pago: el pedido queda reservado; la cotización queda aceptada y con adelanto, y se crea su pedido de confección.
3. La pantalla del cliente en la PC revisa cada 4 segundos y muestra "¡Pago recibido!" sin recargar.

Cada aviso queda anotado en `backend/storage/logs/webhooks-banco.log`. El webhook también se puede llamar desde Postman en `POST http://localhost:8000/api/webhooks/banco`, con la cabecera `X-Banco-Firma`.

**Caso de prueba rápido:** `php artisan folkcost:caso-qr` crea una cotización enviada al cliente de prueba y muestra el enlace de su QR.

---

## 6. Correos

El sistema envía correos de:
- bienvenida al crear una cuenta;
- recuperación de contraseña: un saludo de bienvenida con un **código de 6 dígitos** (vence en 15 minutos, 5 intentos), y aviso cuando la contraseña cambia;
- solicitud recibida, con aviso al taller;
- cada cambio de estado del pedido;
- cada pago registrado.

**Mientras pruebas** (`MAIL_MAILER=log` en `.env`), los correos no se envían. Se guardan al final de `C:\folkcost\backend\storage\logs\laravel.log`. Ahí puedes ver el código de verificación (busca la línea `# 1 2 3 4 5 6`).

**Para que lleguen de verdad a Gmail** se usa **Brevo** (gratis, 300 correos al día):
1. Cuenta en https://www.brevo.com con `delaymet17@gmail.com` y ese correo verificado en **Remitentes**.
2. En Brevo → **SMTP y API** → **Claves API** → crea una clave (empieza con `xkeysib-`).
3. En `C:\folkcost\backend\.env`:
   ```
   MAIL_MAILER=brevo
   BREVO_API_KEY=xkeysib-tu_clave
   MAIL_FROM_ADDRESS="delaymet17@gmail.com"
   ```
4. En la terminal de Laragon: `php artisan config:clear` y `php artisan correo:probar delaymet17@gmail.com`.

Los primeros correos pueden llegar a **Spam** o **Promociones**: márcalos como "No es spam".

(Si más adelante logras activar la verificación en dos pasos de Google, también puedes usar Gmail: `MAIL_HOST=smtp.gmail.com`, `MAIL_USERNAME=delaymet17@gmail.com` y como `MAIL_PASSWORD` la contraseña de aplicación de 16 letras.)

---

## 7. Qué hace el sistema

Dos servicios:
- **Alquiler:** el cliente pide uno o varios trajes para un periodo y luego los devuelve.
- **Confección:** fabricación de trajes nuevos y personalizados por cantidad (fraternidades, bloques y grupos). El cliente envía una solicitud, el taller la **cotiza** y el cliente la acepta o rechaza.

**Reglas** (se cambian desde **Configuración** en el panel; los valores iniciales están en `backend/config/folkcost.php`):
- **Reserva:** un pedido queda reservado cuando el taller registra un **adelanto de al menos Bs 5**. En alquileres se apartan las prendas y dejan de verse en el catálogo.
- **Salidas (alquiler):** cada prenda tiene sus salidas; el precio baja: 1ra (estreno), 2da y 3ra o más (sugeridos 100/80/60 %; el admin escribe los precios de cada traje). Devolución hasta 7 días después del recojo.
- **Grupo grande:** desde 24 prendas. A los grupos pequeños se les suma un **30 %**.
- **Precio de confección por prenda** = materiales + mano de obra × (1 + complejidad) + **utilidad 20 %** (+ 30 % si es grupo pequeño) ± ajuste del taller. La cotización vale 7 días.
- Categorías: **Mujer, Hombre, Niño y Ambos**. Tallas de adulto S–XL; de niño 4, 6, 8, 10, 12 y 14.

**Página pública:** encabezado (Inicio, Catálogo, Confección por cantidad, Niños, Nosotros, Contacto, Iniciar sesión, Registrarse), banner, categorías, novedades, servicios, confección grupal, trajes para niños, beneficios, contacto (WhatsApp, redes, ubicación, formulario de consultas) y pie de página con políticas. Botón flotante de WhatsApp y modo claro/oscuro.

**Panel del cliente** (al iniciar sesión): consultar precios y disponibilidad, solicitar alquiler (directo desde cada traje, sin carrito), solicitar confección, **Mis pedidos** (alquileres, confecciones y cotizaciones con su seguimiento) y Mi cuenta.

**Panel administrativo:**
- **Dashboard:** pedidos en curso, atrasados, cobros, cotizaciones por revisar, consultas nuevas, pedidos por día/semana/mes.
- **Usuarios:** registrar, editar, activar/desactivar clientes y ver su historial.
- **Catálogo:** trajes con foto principal, **galería (hasta 6 fotos)**, descripción, categoría, precio por salida, materiales y "Destacar en inicio".
- **Categorías** (danzas y tipos), **Alquileres**, **Confección grupal**, **Trajes infantiles**, **Pedidos** (todos, con sus estados).
- **Cotizaciones:** revisar el cálculo, aplicar ajuste o descuento, cambiar la fecha y **enviar el precio al cliente por correo**.
- **Reportes** (pantalla, Excel/CSV e impresión): alquileres grandes/pequeños, confecciones, cotizaciones, prendas por confeccionar y alquiladas, reservas, cobros, clientes, consultas, cambios de contraseña, materiales y stock bajo.
- **Taller:** prendas para alquiler, materiales e inventario, consultas de la web. **Sistema:** Configuración (datos del negocio, WhatsApp, redes, moneda y parámetros).

### Últimos cambios

- **QR de pago real** (Banco BISA, a nombre de Layme Mamani Gladys Patricia) y **WhatsApp 64194195**.
- **Finalizar reserva → cita**: después de subir el comprobante, el cliente pulsa "Finalizar y recibir mi cita", elige la hora y le llega un correo con la cita (fecha, hora, lugar, saldo) y un archivo .ics para su calendario. El taller también recibe el aviso.
- **Términos y condiciones** obligatorios para ingresar y para registrarse (página /terminos).
- **Inicio más simple**: banner, las 7 danzas, 4 trajes destacados y un bloque de confección y contacto. Los dibujos ya no tienen animación.
- **7 danzas** para adultos y niños: Diablada, Morenada, Caporales, Saya, Tinku, Llamerada y Kullawada.
- **Devolución atrasada: recargo del 15 %** del total (configurable).
- Panel: Alquileres = solo grupos pequeños (incluye trajes infantiles); Confección = solo en proceso; botón **Editar** en cada traje; Catálogo y Categorías en una sola pantalla; nuevo apartado **Adelantos por QR** (solo lectura); se quitaron del menú Trajes infantiles, Tiendas afiliadas, Fotos y carrusel y Respaldos; en Accesos se quitó el navegador y el filtro de rol.

### Novedades: tiendas, reservas con QR y seguridad

- **Tiendas afiliadas** (las registra el admin): giro, dirección, celular, danzas, foto, **QR de pago** y **comisión**. Los trajes de una tienda cobran esa comisión en cada pedido. Página pública **/tiendas**.
- **Ofertas**: % de descuento por traje con fecha límite (pestaña "% Ofertas" del catálogo y sección en la portada).
- **Precio por talla**: recargo en Bs por talla (ej. L +5, XL +10).
- **Todo en bolivianos enteros**: precios, adelantos y cobros sin centavos (solo los materiales pueden llevar centavos).
- **Reserva con el 30 %** (configurable): el cliente confirma con un **código OTP** que llega a su correo, ve el **QR del banco** (de la tienda o del negocio) con el monto y sube la **foto del comprobante**; el taller verifica y registra el pago.
- **Recibo imprimible** (o PDF) con **QR de verificación**: quien lo escanea abre /verificar y ve si es auténtico.
- **Códigos OTP de 6 dígitos** por correo, con mensaje de alerta, para: confirmar una reserva, cambiar la contraseña, cambiar el correo y el **ingreso del administrador desde un equipo nuevo** (puede marcar "confiar en este equipo").
- **Cambiar o corregir el estado**: al entregar se anota **quién recibe**; el registro de entrega se puede **editar**, y "Entregado"/"Devuelto" marcado por error se **corrige** con motivo (queda en el historial).
- **Eventos** (Gran Poder, Carnaval de Oruro...) y **carrusel de imágenes** en la portada (Admin → Fotos y carrusel).
- **Reportes nuevos**: tiendas afiliadas (monto, comisión, lo que le toca a cada tienda) y **trajes más alquilados**.
- **Respaldos (backup)**: copia de seguridad de toda la base de datos y las fotos en un .zip. Admin → Respaldos, o `php artisan folkcost:respaldo`. Se hace sola cada día a las 02:00 si está corriendo `php artisan schedule:work`. Para restaurar: `php artisan folkcost:restaurar nombre.zip`.
- **Seguridad**: los parámetros de seguridad no se editan desde el panel; encabezados de seguridad en el backend; al compilar el frontend (`npm run build`) se agrega una política CSP, sin source maps ni console.log. Los precios y permisos siempre se recalculan en el servidor. **Ya no se guarda la IP** de los usuarios.

**Validaciones:** se revisan en el navegador y otra vez en el servidor, con mensajes en español. Las reglas del negocio están en `backend/README.md`.

**Pruebas automáticas:** en la terminal de Laragon, dentro de `C:\folkcost\backend`, ejecuta `php artisan test` (son 34 pruebas).

**Recordarme:** si al ingresar se deja marcada la casilla, la sesión sigue abierta aunque cierres el navegador; si no, se cierra al cerrarlo.

**Si actualizas desde una versión anterior** borra y vuelve a crear las tablas con `php artisan migrate:fresh --seed` (se pierden los datos de prueba y se vuelven a cargar).

Por ahora no hay logo: el nombre del negocio se muestra como texto y se cambia en Configuración.
