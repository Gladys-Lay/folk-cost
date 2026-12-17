# Folk Cost — Guía para ponerlo en marcha

Sistema web de gestión de **alquiler y confección de vestimentas folklóricas bolivianas**. Los clientes alquilan trajes o piden la confección para su fraternidad; el taller administra catálogo, cotizaciones, pedidos, pagos, inventario y reportes.

```
C:\folkcost
├── backend    ← Laravel (API) + base de datos PostgreSQL
└── frontend   ← React (las pantallas)
```

**Dos formas de ponerlo en marcha** (usa siempre la misma, sobre todo el día de la presentación):
- **Con Docker:** doble clic en `iniciar-docker.bat` (detalles en `DOCKER.md`). No necesita Laragon ni PostgreSQL instalados.
- **Manual con Laragon y PostgreSQL 18:** es la que explica esta guía; el atajo es `iniciar-folkcost.bat`.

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

Folk Cost es la web de **un solo negocio** (un taller de la zona Los Andes, La Paz). El cliente no elige tiendas: todo lo que ve es de ese taller. Hay dos servicios:
- **Alquiler:** el cliente reserva trajes por talla para un evento, los recoge dejando una garantía y los devuelve.
- **Confección:** trajes nuevos por cantidad (fraternidades, bloques y colegios). El cliente elige telas y colores, el taller **cotiza** y el cliente acepta y paga el adelanto.

**Reglas** (los valores iniciales están en `backend/config/folkcost.php`; algunos se cambian desde **Configuración**):
- **Reserva de alquiler:** el **30 %** del total, pagado por QR y confirmado con un código OTP que llega al correo. El saldo se paga al recoger.
- **Garantía al recoger:** carnet de identidad físico y una factura de agua, luz o gas. En grupos de 24 o más prendas la deja el encargado del grupo, más **Bs 10 por prenda** en efectivo. Se devuelve al devolver los trajes.
- **Salidas (alquiler):** cada prenda tiene sus salidas y el precio baja: 1ra (estreno), 2da y 3ra o más (sugeridos 100/80/60 %; el admin escribe los precios). Devolución hasta **3 días** después del recojo; si se atrasa, **+10 %** del total.
- **Grupo grande:** desde **24 prendas**. A los grupos pequeños se les suma un **30 %**.
- **Confección por prenda** = materiales + mano de obra × (1 + complejidad) + **utilidad 20 %** (+ 30 % si es grupo pequeño) ± ajuste del taller. La cotización vale 7 días. Para empezar se paga un **adelanto del 10 %**, que el taller acepta al revisar el comprobante.
- **Evento:** el cliente lo elige de la lista de eventos del calendario (Gran Poder, entradas universitarias…) o escribe otro.
- **Pago por QR:** el cliente paga desde la app de su banco y **sube la foto del comprobante**; el administrador lo verifica. Para la presentación existe un **banco simulado** (`BANCO_DEMO=true` en `backend/.env`): al escanear el QR, el botón «Cancelar» registra el pago **sin mover dinero real**. En un uso real se pone `BANCO_DEMO=false`.
- Categorías: **Mujer, Hombre, Niño y Unisex**. Tallas de adulto S–XL; de niño 4, 6, 8, 10, 12 y 14.

**Página pública:** Inicio (carrusel, eventos y trajes destacados), **Catálogo** con buscador, pestañas Mujer/Hombre/Niños/Ofertas y etiqueta «Novedad» para los trajes de los últimos 30 días, **Confección por cantidad** (se ven precios sin cuenta; para enviar la solicitud se ingresa), Nosotros, Contacto, términos y condiciones, botón de WhatsApp abajo a la derecha y modo claro/oscuro.

**Panel del cliente:** «Mi panel» con 3 accesos (Alquilar un traje, Pedir confección, Mis pedidos) y un aviso de **cosas pendientes** (pagar, subir otro comprobante, recoger, devolver). En **Mis pedidos**: alquileres, confecciones y cotizaciones con su seguimiento, QR de pago, cita de recojo y recibos.

**Panel administrativo** (menú por secciones):
- **Principal:** Dashboard.
- **Atención al cliente:** Pedidos (pestañas Alquiler / Confección, filtro por grupo y estado), Cotizaciones, **Pagos** (todos los cobros, comprobantes por revisar y totales por método), Clientes y Consultas.
- **Catálogo y taller:** Catálogo de trajes, Prendas para alquiler, Materiales e inventario.
- **Análisis:** Reportes (pantalla, Excel/CSV e impresión) y Accesos al sistema.
- **Sistema:** Configuración (datos del negocio, QR de pago, WhatsApp, redes y parámetros).

**Módulos para el próximo semestre** (no están en esta versión): personalización 2D del traje y sistema experto.

### Cambios del 16/12/2026

- **Un solo negocio:** se quitaron las tiendas afiliadas y la comisión (tablas `tiendas` y `danza_tienda`). La base de datos queda con **25 tablas**.
- **Evento sin duplicados:** pedidos y cotizaciones guardan `evento_id` (evento del calendario) **o** `otro_evento` (texto), nunca los dos.
- **Menú del administrador** reorganizado por secciones; «Adelantos por QR» pasó a **Pagos**.
- **Parte del cliente:** Mi panel con pendientes, evento en lista desplegable, confección visible sin cuenta, buscador del catálogo, «Novedad» solo para trajes nuevos y WhatsApp abajo a la derecha.
- **Confección sin dibujo 2D:** el paso se llama «2. Elige telas y colores» y muestra la **foto del traje** (girar, acercar, centrar). Mi cotización y el panel del taller muestran las telas con un círculo del color elegido.
- **Banco simulado con interruptor** (`BANCO_DEMO`) y `APP_DEBUG=false` por defecto.
- Los alquileres de ejemplo con garantías ya no se cargan desde una migración: están en `GarantiasDemoSeeder` (se cargan con `php artisan db:seed`).
- **Corregir estado** con desplegable (Entregado, Reservado…) que regresa uno o dos pasos; **recibos con botón «Volver»**.
- **Receta del traje** en una tabla ordenada: componente, tipo, material, **precio editable** (cambia el precio del material), cantidad y subtotal; los accesorios (Botas) solo muestran sus materiales.
- **Materiales:** estado Habilitado/Deshabilitado y «¿Cuánto queda?» (se registra como ajuste en el kardex).
- **Recargo por atraso:** después de registrar la devolución se puede cobrar (tipo de cobro «Recargo por atraso») y anular si fue un error. No se puede corregir una devolución con el recargo ya cobrado sin anularlo antes (el saldo nunca queda negativo).
- **Guardar todo o nada:** el precio corregido en la receta se guarda junto con el traje, y «¿Cuánto queda?» junto con el material; si algo falla, no cambia nada.
- **Deshabilitar un material** avisa qué trajes del catálogo lo usan (no se podrán cotizar).
- `iniciar-folkcost.bat` aplica solo los cambios pendientes de la base de datos (`php artisan migrate`) cada vez que arranca.
- **Catálogo con filtro por talla** (solo trajes con prendas disponibles de esa talla) y **enlace de pago inexistente responde 404**.
- **Fechas con la hora de Bolivia:** «hoy» se calcula con la zona America/La_Paz (clase `App\Support\Hoy`), no con la del servidor (UTC); antes, entre las 20:00 y las 24:00, los pagos y pedidos quedaban con la fecha del día siguiente.
- **Diseño adaptable (responsive):** en el celular las tablas se ven como tarjetas; formularios y columnas sin espacios vacíos; carrusel de inicio más grande.

### Otras funciones

- **Ofertas** por traje con fecha límite y **precio por talla** (ej. L +5, XL +10). Todo en bolivianos enteros (solo los materiales llevan centavos).
- **Recibo imprimible** (o PDF) con **QR de verificación** (/verificar).
- **Códigos OTP de 6 dígitos** por correo para confirmar una reserva, cambiar la contraseña o el correo, y para el ingreso del administrador desde un equipo nuevo.
- **Cita de recojo** con archivo .ics para el calendario; el taller recibe el aviso.
- **Correo al cliente** cada vez que el administrador modifica su pedido.
- **Corregir estados** con motivo (queda en el historial) y registro de quién recibe.
- **Respaldos (backup)** de la base de datos y las fotos: `php artisan folkcost:respaldo` (cada día a las 02:00 si corre `php artisan schedule:work`). Restaurar: `php artisan folkcost:restaurar nombre.zip`.
- **Seguridad:** comprobantes y documentos fuera de la carpeta pública, límite de intentos en el ingreso, enlace del QR con un código aleatorio (sin datos del cliente), reglas CHECK en la base de datos, precios y permisos recalculados en el servidor, sin guardar la IP de los usuarios.

**Validaciones:** se revisan en el navegador y otra vez en el servidor, con mensajes en español.

**Pruebas automáticas:** dentro de `C:\folkcost\backend`, ejecuta `php artisan test` (son **57 pruebas**).

**Recordarme:** si al ingresar se deja marcada la casilla, la sesión sigue abierta aunque cierres el navegador.
