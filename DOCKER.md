# Folk Cost con Docker

## ¿Qué es Docker, en palabras simples?

Docker arma **cajitas** (contenedores). Cada una trae adentro todo lo que su programa necesita: la versión correcta de PHP, Node, PostgreSQL y sus extensiones. Así no dependes de lo que tengas instalado en Windows, y se acaba el error "could not find driver".

Folk Cost usa **5 contenedores**:

| Contenedor | Qué hace | Dirección en tu PC |
|---|---|---|
| `db` | PostgreSQL 18 (la base de datos) | `localhost:5433` (para pgAdmin) |
| `backend` | Laravel 12 / PHP 8.3 (la API) | http://localhost:8000 |
| `programador` | Tareas automáticas de Laravel (respaldo diario 02:00, vencimientos) | — |
| `frontend` | React + Vite (la web) | http://localhost:5173 |
| `tunel` | Túnel de Cloudflare: publica **solo** la página del QR de pago para abrirla desde el celular | https://….trycloudflare.com (cambia en cada arranque) |

Los contenedores se hablan entre ellos por una red interna. Por eso, dentro de Docker, el backend se conecta a la base usando el nombre `db`, no `127.0.0.1`.

**Tu código sigue en `C:\folkcost`.** Los contenedores lo leen directamente desde ahí. Si cambias un archivo `.php` o `.tsx` y guardas, el cambio se ve al instante, sin reconstruir nada.

**Los datos no se pierden.** La base se guarda en un *volumen* de Docker (`datos_postgres`). Apagar los contenedores o reiniciar la laptop no la borra.

## Archivos que se añadieron

```
C:\folkcost
├─ docker-compose.yml        ← describe los 4 contenedores (el "plano")
├─ iniciar-docker.bat        ← enciende todo y abre la web
├─ detener-docker.bat        ← apaga todo (los datos quedan)
├─ ver-logs-docker.bat       ← muestra lo que pasa adentro (para errores)
├─ reiniciar-datos-docker.bat ← borra los datos y carga 5 de ejemplo de cada cosa
├─ backend\Dockerfile        ← receta de la cajita de PHP
├─ backend\docker\entrypoint.sh ← lo que hace el backend al arrancar
└─ frontend\Dockerfile       ← receta de la cajita de Node
```

Al arrancar, el backend hace esto él solo: instala librerías, prepara las carpetas, espera a la base, ejecuta las migraciones y, **solo la primera vez**, carga los datos de ejemplo.

## 1. Instalar Docker Desktop (una sola vez)

1. Descarga **Docker Desktop para Windows**: https://www.docker.com/products/docker-desktop/
2. Instálalo y deja marcada la opción **"Use WSL 2 instead of Hyper-V"**.
3. Reinicia la laptop si te lo pide.
4. Abre Docker Desktop y acepta los términos. Puedes saltarte el inicio de sesión.
5. Espera a que abajo a la izquierda diga **"Engine running"** (ícono verde).

## 2. Encender Folk Cost

Doble clic en **`C:\folkcost\iniciar-docker.bat`**.

- **La primera vez** tarda entre 5 y 10 minutos: descarga las imágenes, instala las librerías y crea la base con los datos de ejemplo.
- **Las siguientes veces** tarda unos segundos.
- Cuando termina, se abre sola la web: http://localhost:5173

También puedes hacerlo a mano desde una terminal en `C:\folkcost`:

```bat
docker compose up -d --build
```

## 3. Apagar

Doble clic en **`detener-docker.bat`** (o `docker compose down`).

## Cuentas para entrar (datos de ejemplo)

| Rol | Correo | Contraseña |
|---|---|---|
| Administrador | delaymet17@gmail.com | FolkCost2026 |
| Administrador | admin@folkcost.test | Admin12345 |
| Cliente | cliente@folkcost.test | Cliente12345 |

## Ver la base de Docker en pgAdmin

En pgAdmin: clic derecho en *Servers* → *Register* → *Server*. Llena:

- Name: `Folk Cost Docker`
- Host: `localhost`
- Port: **`5433`** (el 5432 es el PostgreSQL de Windows)
- Username: `folkcost`
- Password: `folkcost_docker`
- Database: `folkcost`

## Comandos útiles (terminal en `C:\folkcost`)

| Para… | Comando |
|---|---|
| Ver si están encendidos | `docker compose ps` |
| Ver errores / registros | `docker compose logs -f backend` |
| Ejecutar artisan | `docker compose exec backend php artisan <comando>` |
| Correr las pruebas | `docker compose exec backend php artisan test` |
| Limpiar caché de Laravel | `docker compose exec backend php artisan optimize:clear` |
| Hacer un respaldo | `docker compose exec backend php artisan folkcost:respaldo` |
| Entrar a la base por consola | `docker compose exec db psql -U folkcost -d folkcost` |
| Reiniciar un contenedor | `docker compose restart backend` |
| **Borrar los datos y empezar de cero** | doble clic en `reiniciar-datos-docker.bat` |

Si añades una librería con `composer require` o `npm install`, hazlo dentro del contenedor:

```bat
docker compose exec backend composer require <paquete>
docker compose exec frontend npm install <paquete>
```

## Importante

- **No uses a la vez el modo antiguo** (`iniciar-folkcost.bat`, `php artisan serve`, `npm run dev`): ocupan los mismos puertos 8000 y 5173. `iniciar-docker.bat` te avisa si están abiertos.
- El modo antiguo sigue funcionando si algún día lo necesitas: apaga Docker con `detener-docker.bat` y usa `iniciar-folkcost.bat`.
- La base de Docker es **nueva**: empieza con los datos de ejemplo. Tu base de Windows (puerto 5432) queda intacta.
- Los correos (Brevo) funcionan igual: el backend usa tu mismo `backend\.env`.

## (Opcional) Pasar tus datos de la base de Windows a Docker

Con Docker encendido, abre una terminal en `C:\folkcost`:

```bat
"C:\Program Files\PostgreSQL\18\bin\pg_dump.exe" -U postgres -h localhost -p 5432 -d folkcost -Fc --no-owner -f datos-windows.dump
docker compose cp datos-windows.dump db:/tmp/datos.dump
docker compose exec db pg_restore -U folkcost -d folkcost --clean --if-exists --no-owner /tmp/datos.dump
docker compose exec backend php artisan optimize:clear
```

El primer comando te pedirá la contraseña de tu PostgreSQL de Windows. Esto reemplaza los datos de ejemplo de Docker por los tuyos.

## QR de pago desde el celular

El contenedor `tunel` arranca solo. El backend toma su dirección y la pone dentro del QR, así que el QR abre la página de pago en cualquier celular con internet. **Ya no hace falta abrir `tunel-qr.bat`.**

- Ver la dirección actual: `docker compose logs tunel` (busca la línea con `trycloudflare.com`).
- Si un QR viejo no abre, recarga la página para generar uno nuevo: la dirección cambia cada vez que se enciende Docker.
- Desde esa dirección solo se abre `/pago/...`; el panel y la API siguen solo en tu PC.

## Problemas comunes

| Mensaje | Solución |
|---|---|
| `docker: command not found` / "no se reconoce" | Docker Desktop no está instalado o no está abierto. |
| `port is already allocated` | Cierra las ventanas de `php artisan serve` / `npm run dev`. |
| La web carga, pero "No se pudo conectar" | El backend aún está arrancando. Espera o mira `ver-logs-docker.bat`. |
| El QR no abre en el celular | Recarga la página (QR nuevo). Revisa `docker compose logs tunel` y que la laptop tenga internet. |
| Quiero empezar de cero | `docker compose down -v` y luego `iniciar-docker.bat`. |
