#!/bin/sh
# Arranque del backend en Docker: prepara Laravel, espera a la base, migra y levanta el servidor.
set -e
cd /var/www/html

echo "[folkcost] Preparando Laravel..."
[ -f .env ] || cp .env.example .env
composer install --no-interaction --prefer-dist --no-progress

# Clave de la aplicación (solo si falta)
if ! grep -q '^APP_KEY=base64:' .env; then
  php artisan key:generate --force
fi

# Carpetas que Laravel necesita para escribir
mkdir -p storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs bootstrap/cache storage/app/private storage/app/public
chmod -R ug+rwX storage bootstrap/cache 2>/dev/null || true
php artisan config:clear >/dev/null
php artisan cache:clear >/dev/null || true

# Esperar a PostgreSQL
until php -r 'try { new PDO("pgsql:host=".getenv("DB_HOST").";port=".getenv("DB_PORT").";dbname=".getenv("DB_DATABASE"), getenv("DB_USERNAME"), getenv("DB_PASSWORD")); exit(0); } catch (Throwable $e) { exit(1); }'; do
  echo "[folkcost] Esperando a PostgreSQL..."
  sleep 2
done

echo "[folkcost] Actualizando la base de datos..."
php artisan migrate --force

# Datos de ejemplo solo la primera vez (cuando todavía no hay usuarios)
USUARIOS=$(php -r '$p = new PDO("pgsql:host=".getenv("DB_HOST").";port=".getenv("DB_PORT").";dbname=".getenv("DB_DATABASE"), getenv("DB_USERNAME"), getenv("DB_PASSWORD")); echo (int) $p->query("select count(*) from users")->fetchColumn();')
if [ "$USUARIOS" = "0" ]; then
  echo "[folkcost] Base nueva: cargando datos de ejemplo..."
  php artisan db:seed --force
fi

echo "[folkcost] Listo: backend en http://localhost:8000"
# Servidor web de PHP directo (no "artisan serve": ese borra las variables de Docker como DB_HOST=db
# y Laravel terminaria usando 127.0.0.1 del archivo .env)
cd public
exec php -S 0.0.0.0:8000 ../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php
