@echo off
title Folk Cost - iniciar
rem Levanta Folk Cost con el PHP de Laragon (el que tiene la extension de PostgreSQL).
set "PHP=C:\laragon\bin\php\php-8.3.30-Win32-vs16-x64\php.exe"

echo Revisando PostgreSQL...
sc query postgresql-x64-18 | find "RUNNING" >nul
if errorlevel 1 (
  echo PostgreSQL esta apagado. Intentando encenderlo...
  net start postgresql-x64-18
  if errorlevel 1 echo   No se pudo: abre Laragon y pulsa "Iniciar todo", o ejecuta este archivo como administrador.
)

cd /d C:\folkcost\backend
"%PHP%" -m | find /i "pdo_pgsql" >nul || echo   AVISO: este PHP no tiene pdo_pgsql.
"%PHP%" artisan config:clear
rem Aplica los cambios pendientes de la base de datos (si no hay, no hace nada)
"%PHP%" artisan migrate --force
start "Folk Cost - backend (no cerrar)" cmd /k ""%PHP%" artisan serve"

cd /d C:\folkcost\frontend
start "Folk Cost - frontend (no cerrar)" cmd /k "npm run dev"

echo Abriendo el sistema en el navegador...
timeout /t 6 >nul
start http://localhost:5173
