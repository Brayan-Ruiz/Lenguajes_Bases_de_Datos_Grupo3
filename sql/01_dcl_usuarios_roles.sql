-- =====================================================================
-- CURSO: SC-504 Lenguajes de Base de Datos - Defensa Final
-- PROYECTO: Sistema Transaccional "Bike Store"
-- ARCHIVO: 01_dcl_usuarios_roles.sql
-- DESCRIPCIÓN: DCL - Creación del dueño del esquema (bike_owner),
--              roles transaccionales y usuarios de base de datos.
--              Asigna cuota automáticamente sobre DATA (Cloud) o USERS (Free/XE).
-- EJECUCIÓN: Conectado como ADMIN / SYSTEM en Oracle SQL Developer o SQL*Plus
-- =====================================================================

-- 1. Limpieza directa con IF EXISTS de Usuarios y Roles
DROP USER IF EXISTS bike_owner CASCADE;
DROP USER IF EXISTS bike_admin_usr CASCADE;
DROP USER IF EXISTS bike_dev_usr CASCADE;
DROP USER IF EXISTS bike_ventas_usr CASCADE;
DROP USER IF EXISTS bike_inventario_usr CASCADE;

DROP ROLE IF EXISTS rol_admin_bike;
DROP ROLE IF EXISTS rol_desarrollador_bike;
DROP ROLE IF EXISTS rol_ventas_bike;
DROP ROLE IF EXISTS rol_inventario_bike;

-- 2. Creación del dueño del esquema principal
CREATE USER bike_owner IDENTIFIED BY "BikeStore1234Fide";

GRANT CREATE SESSION, CREATE TABLE, CREATE VIEW,
      CREATE SEQUENCE, CREATE PROCEDURE, CREATE TRIGGER
   TO bike_owner;

-- 3. Creación de Roles del Sistema Transaccional
CREATE ROLE rol_admin_bike;
CREATE ROLE rol_desarrollador_bike;
CREATE ROLE rol_ventas_bike;
CREATE ROLE rol_inventario_bike;

GRANT CREATE SESSION, CREATE TABLE, CREATE VIEW,
      CREATE SEQUENCE, CREATE PROCEDURE, CREATE TRIGGER
   TO rol_admin_bike;

GRANT CREATE SESSION, CREATE VIEW, CREATE PROCEDURE,
      CREATE SEQUENCE, CREATE TRIGGER
   TO rol_desarrollador_bike;

GRANT CREATE SESSION TO rol_ventas_bike;
GRANT CREATE SESSION TO rol_inventario_bike;

-- 4. Creación de Usuarios de Base de Datos y asignación de Roles
CREATE USER bike_admin_usr IDENTIFIED BY "BikeStore1234Fide";
GRANT rol_admin_bike TO bike_admin_usr;

CREATE USER bike_dev_usr IDENTIFIED BY "BikeStore1234Fide";
GRANT rol_desarrollador_bike TO bike_dev_usr;

CREATE USER bike_ventas_usr IDENTIFIED BY "BikeStore1234Fide";
GRANT rol_ventas_bike TO bike_ventas_usr;

CREATE USER bike_inventario_usr IDENTIFIED BY "BikeStore1234Fide";
GRANT rol_inventario_bike TO bike_inventario_usr;

-- 5. Asignación de cuotas compatible con Oracle Autonomous (DATA) y Oracle Free/XE (USERS)
DECLARE
    v_ts VARCHAR2(30);
BEGIN
    SELECT tablespace_name
      INTO v_ts
      FROM (
          SELECT tablespace_name
            FROM dba_tablespaces
           WHERE tablespace_name IN ('DATA', 'USERS')
           ORDER BY CASE tablespace_name WHEN 'DATA' THEN 1 ELSE 2 END
      )
     WHERE ROWNUM = 1;

    EXECUTE IMMEDIATE 'ALTER USER bike_owner DEFAULT TABLESPACE ' || v_ts || ' QUOTA UNLIMITED ON ' || v_ts;
    EXECUTE IMMEDIATE 'ALTER USER bike_admin_usr DEFAULT TABLESPACE ' || v_ts || ' QUOTA UNLIMITED ON ' || v_ts;
    EXECUTE IMMEDIATE 'ALTER USER bike_dev_usr DEFAULT TABLESPACE ' || v_ts || ' QUOTA 50M ON ' || v_ts;
END;
/
