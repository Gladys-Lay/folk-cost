@echo off
chcp 65001 >nul
title Folk Cost - Registros de Docker
cd /d "%~dp0"
echo Mostrando los registros en vivo (Ctrl+C para salir)...
docker compose logs -f --tail=100
pause
