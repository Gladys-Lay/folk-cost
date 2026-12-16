@echo off
chcp 65001 >nul
title Folk Cost - Docker
cd /d "%~dp0"

echo ==============================================
echo    FOLK COST - iniciando con Docker
echo ==============================================
echo.

REM ---- 1) Docker instalado? (se busca en las carpetas habituales aunque no este en el PATH) ----
if exist "C:\Program Files\Docker\Docker\resources\bin\docker.exe" set "PATH=C:\Program Files\Docker\Docker\resources\bin;%PATH%"
if exist "%LOCALAPPDATA%\Programs\DockerDesktop\resources\bin\docker.exe" set "PATH=%LOCALAPPDATA%\Programs\DockerDesktop\resources\bin;%PATH%"
if exist "%LOCALAPPDATA%\Docker\resources\bin\docker.exe" set "PATH=%LOCALAPPDATA%\Docker\resources\bin;%PATH%"
where docker >nul 2>&1
if errorlevel 1 goto sin_docker

REM ---- 2) Docker Desktop encendido? Si no, se abre y se espera hasta 3 min ----
docker info >nul 2>&1
if not errorlevel 1 goto docker_listo
echo [..] Abriendo Docker Desktop, espera un momento...
if exist "C:\Program Files\Docker\Docker\Docker Desktop.exe" (
  start "" "C:\Program Files\Docker\Docker\Docker Desktop.exe"
) else if exist "%LOCALAPPDATA%\Programs\DockerDesktop\Docker Desktop.exe" (
  start "" "%LOCALAPPDATA%\Programs\DockerDesktop\Docker Desktop.exe"
) else if exist "%APPDATA%\Microsoft\Windows\Start Menu\Programs\Docker Desktop.lnk" (
  start "" "%APPDATA%\Microsoft\Windows\Start Menu\Programs\Docker Desktop.lnk"
) else if exist "%ProgramData%\Microsoft\Windows\Start Menu\Programs\Docker Desktop.lnk" (
  start "" "%ProgramData%\Microsoft\Windows\Start Menu\Programs\Docker Desktop.lnk"
) else (
  echo [!] No encontre Docker Desktop: abrelo tu desde el menu Inicio.
)
set /a INTENTOS=0
:esperar_docker
timeout /t 5 /nobreak >nul
docker info >nul 2>&1
if not errorlevel 1 goto docker_listo
set /a INTENTOS+=1
if %INTENTOS% GEQ 36 goto docker_no_responde
goto esperar_docker

:docker_listo
echo [OK] Docker esta encendido.

REM ---- 3) Si Folk Cost ya corre en Docker, no revisamos puertos ----
docker compose ps --services --status running 2>nul | findstr /X "backend" >nul
if not errorlevel 1 goto levantar

REM Puertos ocupados por el modo antiguo (Laragon: php artisan serve / npm run dev)
netstat -ano | findstr /R /C:":8000 .*LISTENING" >nul
if not errorlevel 1 goto puerto_8000
netstat -ano | findstr /R /C:":5173 .*LISTENING" >nul
if not errorlevel 1 goto puerto_5173

:levantar
REM ---- 4) Construir (la primera vez tarda) y levantar los contenedores ----
echo.
echo [..] Levantando contenedores (la primera vez descarga e instala todo: 5-10 min)...
docker compose up -d --build
if errorlevel 1 goto fallo_compose

REM ---- 5) Esperar al backend ----
echo.
echo [..] Esperando al backend (la primera vez crea las tablas y los datos de ejemplo)...
set /a INTENTOS=0
:esperar_backend
curl -s -o nul -f http://localhost:8000/up
if not errorlevel 1 goto backend_listo
set /a INTENTOS+=1
if %INTENTOS% GEQ 100 goto fallo_backend
timeout /t 3 /nobreak >nul
goto esperar_backend
:backend_listo
echo [OK] Backend listo:  http://localhost:8000

REM ---- 6) Esperar al frontend ----
set /a INTENTOS=0
:esperar_frontend
curl -s -o nul http://localhost:5173
if not errorlevel 1 goto frontend_listo
set /a INTENTOS+=1
if %INTENTOS% GEQ 60 goto fallo_frontend
timeout /t 2 /nobreak >nul
goto esperar_frontend
:frontend_listo
echo [OK] Frontend listo: http://localhost:5173

REM ---- 7) Direccion del tunel para el QR de pago (se abre desde el celular) ----
echo [..] Esperando el tunel del QR de pago...
set "TUNEL="
set /a INTENTOS=0
:esperar_tunel
for /f "tokens=*" %%L in ('docker compose logs tunel 2^>nul ^| findstr /R /C:"https://[a-z0-9-]*\.trycloudflare\.com"') do set "TUNEL=%%L"
if defined TUNEL goto tunel_listo
set /a INTENTOS+=1
if %INTENTOS% GEQ 20 goto tunel_sin
timeout /t 2 /nobreak >nul
goto esperar_tunel
:tunel_sin
echo [!] El tunel aun no tiene direccion (necesita internet). El QR funcionara cuando conecte.
goto resumen
:tunel_listo
echo [OK] Tunel del QR listo (los QR de pago ya abren en el celular).
:resumen
echo.
echo ==============================================
echo   Web:      http://localhost:5173
echo   API:      http://localhost:8000
echo   pgAdmin:  localhost  puerto 5433  usuario folkcost
echo   QR pago:  automatico (no hace falta tunel-qr.bat)
echo   Apagar:   detener-docker.bat
echo ==============================================
start "" http://localhost:5173
pause
exit /b 0

:sin_docker
echo [X] No encuentro el comando "docker".
echo     1. Abre Docker Desktop desde el menu Inicio y espera "Engine running".
echo     2. Si acabas de instalarlo, reinicia la laptop una vez.
echo     3. Vuelve a ejecutar este archivo.
pause
exit /b 1

:docker_no_responde
echo [X] Docker Desktop no respondio en 3 minutos. Abrelo a mano y vuelve a intentar.
pause
exit /b 1

:puerto_8000
echo [!] El puerto 8000 esta ocupado (seguramente el backend de Laragon).
echo     Cierra la ventana "Folk Cost - Backend" y vuelve a ejecutar este archivo.
pause
exit /b 1

:puerto_5173
echo [!] El puerto 5173 esta ocupado (seguramente "npm run dev").
echo     Cierra la ventana "Folk Cost - Frontend" y vuelve a ejecutar este archivo.
pause
exit /b 1

:fallo_compose
echo [X] No se pudieron levantar los contenedores. Lee el mensaje de arriba.
pause
exit /b 1

:fallo_backend
echo [X] El backend no respondio. Revisa los registros con ver-logs-docker.bat
pause
exit /b 1

:fallo_frontend
echo [X] El frontend no respondio. Revisa los registros con ver-logs-docker.bat
pause
exit /b 1
