@echo off
chcp 65001 >nul
setlocal EnableDelayedExpansion

title Instalador Automatizado de Base de Datos Oracle - Bike Store (SC-504)

echo ============================================================================
echo   SISTEMA TRANSACCIONAL BIKE STORE - DESPLIEGUE AUTOMATIZADO ORACLE PL/SQL
echo   Curso: SC-504 Lenguajes de Base de Datos - Defensa Final (Grupo 3)
echo ============================================================================
echo.

set "ROOT_DIR=%~dp0"
set "SQL_DIR=%ROOT_DIR%sql"
set "LOG_DIR=%ROOT_DIR%logs"
set "LOG_FILE=%LOG_DIR%\instalacion_bd.log"
set "OWNER_USER=bike_owner"
set "OWNER_PASS=BikeStore1234Fide"

if not exist "%LOG_DIR%" mkdir "%LOG_DIR%"
echo [Inicio de despliegue: %DATE% %TIME%] > "%LOG_FILE%"

REM --- Validar existencia de los scripts obligatorios ---
for %%F in (01_dcl_usuarios_roles.sql 02_ddl_plsql_bikestore.sql 03_sp_crud_frontend.sql 04_triggers_paquetes.sql) do (
    if not exist "%SQL_DIR%\%%F" (
        echo [ERROR] No se encontro el archivo obligatorio: %SQL_DIR%\%%F
        pause
        exit /b 1
    )
)

REM --- Detectar motor CLI disponible (sqlplus, sqlcl o Docker oracle-free) ---
set "MODO_EJECUCION="
where sqlplus >nul 2>&1
if %ERRORLEVEL%==0 set "MODO_EJECUCION=SQLPLUS"

if not defined MODO_EJECUCION (
    where sql >nul 2>&1
    if %ERRORLEVEL%==0 set "MODO_EJECUCION=SQLCL"
)

if not defined MODO_EJECUCION (
    where docker >nul 2>&1
    if %ERRORLEVEL%==0 set "MODO_EJECUCION=DOCKER"
)

if not defined MODO_EJECUCION (
    echo [ERROR] No se detecto 'sqlplus', 'sql' (SQLcl) ni 'docker' en el PATH.
    echo.
    echo Alternativas:
    echo   1. Agregue Oracle Instant Client / SQL*Plus o SQLcl al PATH de Windows.
    echo   2. O ejecute los scripts manualmente en Oracle SQL Developer en este orden:
    echo      - Paso 1 (ADMIN/SYSTEM): sql\01_dcl_usuarios_roles.sql
    echo      - Paso 2 (bike_owner)  : sql\02_ddl_plsql_bikestore.sql
    echo      - Paso 3 (bike_owner)  : sql\03_sp_crud_frontend.sql
    echo      - Paso 4 (bike_owner)  : sql\04_triggers_paquetes.sql
    echo      - Paso 5 (opcional)    : sql\05_pruebas_acid.sql
    echo.
    pause
    exit /b 1
)

echo Motor CLI detectado automaticamente: [%MODO_EJECUCION%]
echo.

REM --- Solicitar parametros de conexion ---
set "ORACLE_HOST=localhost"
set "ORACLE_PORT=1521"
set "ORACLE_SERVICE=FREEPDB1"
set "ADMIN_USER=SYSTEM"
set "DOCKER_CONTAINER=oracle-free"

if /I "%MODO_EJECUCION%"=="DOCKER" (
    set /p "DOCKER_CONTAINER=Nombre del contenedor Docker Oracle [oracle-free]: "
    if "!DOCKER_CONTAINER!"=="" set "DOCKER_CONTAINER=oracle-free"
) else (
    set /p "ORACLE_HOST=Host Oracle [localhost]: "
    if "!ORACLE_HOST!"=="" set "ORACLE_HOST=localhost"

    set /p "ORACLE_PORT=Puerto Oracle [1521]: "
    if "!ORACLE_PORT!"=="" set "ORACLE_PORT=1521"
)

set /p "ORACLE_SERVICE=Service Name (FREEPDB1 / XE / FREE) [FREEPDB1]: "
if "%ORACLE_SERVICE%"=="" set "ORACLE_SERVICE=FREEPDB1"

set /p "ADMIN_USER=Usuario Administrador Oracle (SYSTEM / ADMIN) [SYSTEM]: "
if "%ADMIN_USER%"=="" set "ADMIN_USER=SYSTEM"

set /p "ADMIN_PASS=Contrasena de %ADMIN_USER%: "
if "%ADMIN_PASS%"=="" (
    echo [ERROR] La contrasena de %ADMIN_USER% no puede estar vacia.
    pause
    exit /b 1
)

if /I "%MODO_EJECUCION%"=="DOCKER" (
    set "CONN_ADMIN=%ADMIN_USER%/%ADMIN_PASS%@localhost:1521/%ORACLE_SERVICE%"
    set "CONN_OWNER=%OWNER_USER%/%OWNER_PASS%@localhost:1521/%ORACLE_SERVICE%"
) else (
    set "CONN_ADMIN=%ADMIN_USER%/%ADMIN_PASS%@//%ORACLE_HOST%:%ORACLE_PORT%/%ORACLE_SERVICE%"
    set "CONN_OWNER=%OWNER_USER%/%OWNER_PASS%@//%ORACLE_HOST%:%ORACLE_PORT%/%ORACLE_SERVICE%"
)

echo.
echo ============================================================================
echo   PASO 1/4: Ejecutando DCL (Usuarios, Roles y Cuotas) - 01_dcl_usuarios_roles.sql
echo ============================================================================
call :EjecutarScript "%CONN_ADMIN%" "%SQL_DIR%\01_dcl_usuarios_roles.sql" "01_DCL"
if errorlevel 1 goto :ErrorDespliegue

echo.
echo ============================================================================
echo   PASO 2/4: Ejecutando DDL + Vistas + Funciones + SPs Login - 02_ddl_plsql_bikestore.sql
echo ============================================================================
call :EjecutarScript "%CONN_OWNER%" "%SQL_DIR%\02_ddl_plsql_bikestore.sql" "02_DDL_PLSQL"
if errorlevel 1 goto :ErrorDespliegue

echo.
echo ============================================================================
echo   PASO 3/4: Ejecutando SPs CRUD Front-End + Datos Semilla - 03_sp_crud_frontend.sql
echo ============================================================================
call :EjecutarScript "%CONN_OWNER%" "%SQL_DIR%\03_sp_crud_frontend.sql" "03_SP_CRUD_SEMILLA"
if errorlevel 1 goto :ErrorDespliegue

echo.
echo ============================================================================
echo   PASO 4/4: Ejecutando Paquetes PL/SQL y Triggers - 04_triggers_paquetes.sql
echo ============================================================================
call :EjecutarScript "%CONN_OWNER%" "%SQL_DIR%\04_triggers_paquetes.sql" "04_TRIGGERS_PAQUETES"
if errorlevel 1 goto :ErrorDespliegue

echo.
echo ============================================================================
echo   VERIFICACION DE OBJETOS COMPILADOS EN EL ESQUEMA %OWNER_USER%
echo ============================================================================
set "VERIFY_SQL=%TEMP%\bikestore_verify.sql"
(
    echo SET LINESIZE 120 PAGESIZE 100 FEEDBACK OFF
    echo PROMPT --- Resumen de objetos creados ---
    echo SELECT object_type, status, COUNT^(*^) AS total
    echo   FROM user_objects
    echo  GROUP BY object_type, status
    echo  ORDER BY object_type, status;
    echo PROMPT --- Objetos INVALIDOS ^(debe estar vacio^) ---
    echo SELECT object_type, object_name FROM user_objects WHERE status ^<^> 'VALID';
    echo EXIT;
) > "%VERIFY_SQL%"
call :EjecutarScriptDirecto "%CONN_OWNER%" "%VERIFY_SQL%"
del "%VERIFY_SQL%" >nul 2>&1

echo.
set /p "CORRER_ACID=Desea ejecutar ahora las pruebas ACID (05_pruebas_acid.sql)? [S/N]: "
if /I "%CORRER_ACID%"=="S" (
    echo.
    echo ============================================================================
    echo   PASO EXTRA: Ejecutando Pruebas ACID - 05_pruebas_acid.sql
    echo ============================================================================
    call :EjecutarScript "%CONN_OWNER%" "%SQL_DIR%\05_pruebas_acid.sql" "05_PRUEBAS_ACID"
)

echo.
echo ============================================================================
echo   [OK] DESPLIEGUE COMPLETADO EXITOSAMENTE.
echo   Log detallado guardado en: %LOG_FILE%
echo   Siguiente paso: Ejecute iniciar_servidor_php.bat para abrir Bike Store.
echo ============================================================================
pause
exit /b 0

REM ----------------------------------------------------------------------------
REM Subrutina: Ejecuta un script SQL envolviendo configuracion y EXIT
REM ----------------------------------------------------------------------------
:EjecutarScript
set "TARGET_CONN=%~1"
set "TARGET_FILE=%~2"
set "STEP_NAME=%~3"
set "WRAPPER_SQL=%TEMP%\bikestore_step_%STEP_NAME%.sql"

echo. >> "%LOG_FILE%"
echo === [%STEP_NAME%] %TARGET_FILE% === >> "%LOG_FILE%"

if /I "%MODO_EJECUCION%"=="DOCKER" (
    docker cp "%TARGET_FILE%" "%DOCKER_CONTAINER%:/tmp/%STEP_NAME%.sql" >> "%LOG_FILE%" 2>&1
    if errorlevel 1 (
        echo [ERROR] No se pudo copiar el script al contenedor Docker '%DOCKER_CONTAINER%'. Verifique que este iniciado ^(docker start %DOCKER_CONTAINER%^).
        exit /b 1
    )
    (
        echo SET DEFINE OFF
        echo SET SERVEROUTPUT ON
        echo WHENEVER SQLERROR EXIT SQL.SQLCODE
        echo @/tmp/%STEP_NAME%.sql
        echo EXIT 0
    ) | docker exec -i "%DOCKER_CONTAINER%" sqlplus -S "%TARGET_CONN%" >> "%LOG_FILE%" 2>&1
    set "EXIT_CODE=!ERRORLEVEL!"
) else (
    (
        echo SET DEFINE OFF
        echo SET SERVEROUTPUT ON
        echo WHENEVER SQLERROR EXIT SQL.SQLCODE
        echo @"%TARGET_FILE%"
        echo EXIT 0
    ) > "%WRAPPER_SQL%"

    if /I "%MODO_EJECUCION%"=="SQLPLUS" (
        sqlplus -S "%TARGET_CONN%" @"%WRAPPER_SQL%" >> "%LOG_FILE%" 2>&1
        set "EXIT_CODE=!ERRORLEVEL!"
    ) else (
        sql -S "%TARGET_CONN%" @"%WRAPPER_SQL%" >> "%LOG_FILE%" 2>&1
        set "EXIT_CODE=!ERRORLEVEL!"
    )
    del "%WRAPPER_SQL%" >nul 2>&1
)

if not "!EXIT_CODE!"=="0" (
    echo [ERROR] Fallo el paso %STEP_NAME% ^(codigo Oracle: !EXIT_CODE!^). Revise %LOG_FILE%
    exit /b !EXIT_CODE!
)
echo [OK] Paso %STEP_NAME% ejecutado correctamente.
exit /b 0

:EjecutarScriptDirecto
set "TARGET_CONN=%~1"
set "TARGET_FILE=%~2"
if /I "%MODO_EJECUCION%"=="DOCKER" (
    type "%TARGET_FILE%" | docker exec -i "%DOCKER_CONTAINER%" sqlplus -S "%TARGET_CONN%"
) else if /I "%MODO_EJECUCION%"=="SQLPLUS" (
    sqlplus -S "%TARGET_CONN%" @"%TARGET_FILE%"
) else (
    sql -S "%TARGET_CONN%" @"%TARGET_FILE%"
)
exit /b 0

:ErrorDespliegue
echo.
echo ============================================================================
echo   [FALLO] El despliegue se detuvo por un error de ejecucion.
echo   Revise las ultimas lineas del log: %LOG_FILE%
echo ============================================================================
powershell -NoProfile -Command "Get-Content -Path '%LOG_FILE%' -Tail 25"
pause
exit /b 1
