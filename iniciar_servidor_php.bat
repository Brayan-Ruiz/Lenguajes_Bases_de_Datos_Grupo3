@echo off
chcp 65001 >nul
setlocal
title Servidor Local PHP 8+ - Bike Store (SC-504 Defensa Final)

if "%ORACLE_SERVICE%"=="" set "ORACLE_SERVICE=FREEPDB1"
if "%ORACLE_HOST%"=="" set "ORACLE_HOST=localhost"
if "%ORACLE_PORT%"=="" set "ORACLE_PORT=1521"

echo ==============================================================
echo   SISTEMA TRANSACCIONAL BIKE STORE - SERVIDOR PHP LOCAL
echo   Oracle Destino: //%ORACLE_HOST%:%ORACLE_PORT%/%ORACLE_SERVICE%
echo   URL Web       : http://localhost:8000/login.php
echo   (Presiona Ctrl + C para detener el servidor)
echo ==============================================================
echo.

echo Verificando extensiones Oracle en PHP (pdo_oci / oci8):
php -m | findstr /i "oci"
if errorlevel 1 (
    echo [AVISO] No se detecto pdo_oci/oci8 en este PHP. Se ejecutara en modo simulacion para login/accesos.
)
echo.

start "" "http://localhost:8000/login.php"
php -S localhost:8000 -t "%~dp0public"
pause
