@echo off
chcp 65001 >nul
title Folk Cost - Reiniciar datos de Docker
cd /d "%~dp0"
echo ==============================================
echo   REINICIAR LOS DATOS DE FOLK COST (Docker)
echo ==============================================
echo Esto BORRA todos los datos de la base de Docker y carga los datos
echo de ejemplo: 5 clientes, 5 alquileres, 5 cotizaciones y 5 consultas.
echo El catalogo de trajes se vuelve a cargar completo.
echo (Tu base de PostgreSQL de Windows NO se toca.)
echo.
set /p RESP=Escribe SI para continuar: 
if /I not "%RESP%"=="SI" goto cancelado

docker info >nul 2>&1
if errorlevel 1 goto sin_docker

echo.
echo [..] Actualizando y encendiendo los contenedores...
docker compose up -d --build
if errorlevel 1 goto fallo

echo [..] Esperando al backend...
set /a INTENTOS=0
:esperar
curl -s -o nul -f http://localhost:8000/up
if not errorlevel 1 goto listo
set /a INTENTOS+=1
if %INTENTOS% GEQ 100 goto fallo
timeout /t 3 /nobreak >nul
goto esperar
:listo

echo [..] Borrando y cargando los datos de ejemplo...
docker compose exec -T backend php artisan migrate:fresh --seed --force
if errorlevel 1 goto fallo
docker compose exec -T backend php artisan optimize:clear >nul
echo.
echo [OK] Datos reiniciados. Abre http://localhost:5173
start "" http://localhost:5173
pause
exit /b 0

:cancelado
echo Cancelado. No se borro nada.
pause
exit /b 0

:sin_docker
echo [X] Docker Desktop no esta encendido. Abrelo, espera "Engine running" y vuelve a intentar.
pause
exit /b 1

:fallo
echo [X] Algo fallo. Revisa el mensaje de arriba o usa ver-logs-docker.bat
pause
exit /b 1
