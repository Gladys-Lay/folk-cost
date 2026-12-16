@echo off
chcp 65001 >nul
title Folk Cost - Apagar Docker
cd /d "%~dp0"
echo [..] Apagando Folk Cost (tus datos quedan guardados)...
docker compose down
echo [OK] Listo. Para volver a encenderlo usa iniciar-docker.bat
pause
