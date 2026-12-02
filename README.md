# 🚲 Sistema Transaccional Bike Store — Defensa Final (SC-504)

Repositorio oficial del **Proyecto Final (Semana 15)** del curso **SC-504: Lenguajes de Base de Datos** (Universidad Fidélitas, Grupo 3).  
El sistema implementa una arquitectura transaccional con **Oracle Database (PL/SQL)** en el backend de datos y **PHP 8+ (PDO_OCI / OCI8)** en la capa de aplicación, cumpliendo estrictamente con la normativa de **cero consultas `SELECT`, `INSERT`, `UPDATE` o `DELETE` directas** desde PHP.

---

## 📁 Estructura del Repositorio

```text
bike-store/
├── config/
│   └── conexion.php                 # Conexión segura PDO hacia Oracle + soporte de cursores SYS_REFCURSOR
├── public/
│   ├── login.php                    # Inicio de sesión invocando exclusivamente sp_validar_login (IN / OUT)
│   ├── index.php                    # Menú principal filtrado por rol
│   ├── clientes.php                 # Mantenimiento CRUD de Clientes (solo SPs)
│   ├── productos.php                # Mantenimiento CRUD de Productos y precio vigente (solo SPs)
│   ├── inventario.php               # Consulta y ajuste de existencias por tienda (solo SPs)
│   ├── ordenes.php                  # Mantenimiento de Órdenes: crear, agregar productos, cambiar estado (solo SPs)
│   ├── listado_accesos.php          # Listados analíticos y bitácora consumiendo SYS_REFCURSOR y SPs CRUD
│   ├── assets/bikestore.css         # Estilos compartidos
│   └── logout.php                   # Cierre seguro de sesión
├── includes/
│   └── layout.php                   # Sesión, permisos por rol, CSRF, mensajes flash y plantilla (sin SQL)
├── sql/
│   ├── 01_dcl_usuarios_roles.sql    # Bloque 1: DCL (Esquema bike_owner, roles y cuotas automáticas DATA/USERS)
│   ├── 02_ddl_plsql_bikestore.sql   # Bloque 2: DDL (DROP TABLE IF EXISTS + 25 tablas), Vistas, Funciones, Cursores y SPs
│   ├── 03_sp_crud_frontend.sql      # Bloque 3: SPs del front-end (Clientes, Productos, Inventario, Órdenes) + datos demo
│   ├── 04_triggers_paquetes.sql     # Bloque 4: 4 Paquetes PL/SQL, 7 Triggers, auditoría de precios e integridad
│   └── 05_pruebas_acid.sql          # Bloque 5: Pruebas de Atomicidad, Consistencia, Aislamiento y Durabilidad
├── instalar_bd.bat                  # Despliegue automatizado secuencial de los scripts SQL (SQL*Plus / SQLcl / Docker)
├── iniciar_servidor_php.bat         # Arranque rápido del servidor local PHP 8+ en http://localhost:8000/login.php
├── .gitignore
└── README.md
```

---

## 🛠️ Componentes Implementados en este Avance

1. **Seguridad y Control de Accesos en Oracle (DCL):**
   - Creación del dueño del esquema `bike_owner` con cuota sobre el tablespace `DATA`.
   - Definición de 4 roles transaccionales (`rol_admin_bike`, `rol_desarrollador_bike`, `rol_ventas_bike`, `rol_inventario_bike`) bajo el principio de menor privilegio.
2. **Modelo Físico y Limpieza Idempotente (DDL):**
   - Bloque inicial de limpieza con `DROP TABLE IF EXISTS ... CASCADE CONSTRAINTS PURGE`.
   - Creación de las 22 tablas del negocio **Bike Store** más las 3 tablas de seguridad y auditoría (`bike_roles_sistema`, `bike_usuarios_sistema`, `bike_bitacora_accesos`).
3. **Objetos de Programación PL/SQL (Cero `SELECT` directos en PHP):**
   - **3 Vistas Analíticas:** `vw_usuarios_control_acceso`, `vw_estadisticas_acceso_por_rol`, `vw_bitacora_accesos_detalle`.
   - **3 Funciones PL/SQL:** `fn_obtener_conteo_accesos`, `fn_obtener_rol_usuario`, `fn_usuario_esta_activo`.
   - **Procedimientos Almacenados (CRUD + Cursores `SYS_REFCURSOR`):**
     - Roles: `sp_insertar_rol_sistema`, `sp_actualizar_rol_sistema`, `sp_desactivar_rol_sistema`, `sp_listar_roles_sistema`.
     - Usuarios y Auditoría: `sp_insertar_usuario_sistema`, `sp_actualizar_usuario_sistema`, `sp_desactivar_usuario_sistema`, `sp_listar_usuarios_acceso`, `sp_listar_estadisticas_roles`, `sp_listar_bitacora_accesos`.
   - **Procedimiento Principal de Autenticación (`sp_validar_login`):**
     - Valida estado del usuario (`ACTIVO` / `INACTIVO`), incrementa `total_accesos`, reinicia o incrementa `intentos_fallidos`, registra cada evento en `bike_bitacora_accesos` y maneja bloques `EXCEPTION` (`NO_DATA_FOUND`, `OTHERS`).

---

## 🔐 Credenciales de Base de Datos Oracle (DCL)

Todos los usuarios de base de datos fueron configurados para pruebas académicas con la siguiente contraseña estándar:

| Usuario Oracle | Contraseña | Rol Asignado | Propósito / Alcance en el Sistema |
| :--- | :--- | :--- | :--- |
| **`bike_owner`** | `BikeStore1234Fide` | *Dueño del Esquema* | Propietario de todas las tablas, vistas, funciones y procedimientos PL/SQL. |
| **`bike_admin_usr`** | `BikeStore1234Fide` | `rol_admin_bike` | Administración general de objetos y control total de tablas y seguridad. |
| **`bike_dev_usr`** | `BikeStore1234Fide` | `rol_desarrollador_bike` | Desarrollo y mantenimiento de objetos PL/SQL, vistas, secuencias y triggers. |
| **`bike_ventas_usr`** | `BikeStore1234Fide` | `rol_ventas_bike` | Operación exclusiva sobre clientes, órdenes, detalle de orden, facturación y login. |
| **`bike_inventario_usr`** | `BikeStore1234Fide` | `rol_inventario_bike` | Operación sobre marcas, categorías, catálogo de productos, existencias y login. |

---

## 👤 Usuarios Semilla de la Aplicación (`sp_validar_login`)

Para probar el inicio de sesión desde `public/login.php` (tabla `bike_usuarios_sistema`):

| Username App | Contraseña | Rol en Aplicación |
| :--- | :--- | :--- |
| `bike_owner` | `BikeStore1234Fide` | `ADMINISTRADOR` |
| `dev_bike` | `BikeStore1234Fide` | `DESARROLLADOR` |
| `vendedor1` | `BikeStore1234Fide` | `VENTAS` |
| `bodega1` | `BikeStore1234Fide` | `INVENTARIO` |

---

## 🚀 Orden de Instalación y Ejecución

1. **En Oracle SQL Developer (como `ADMIN` o `SYSTEM`):**
   - Ejecutar `sql/01_dcl_usuarios_roles.sql`.
2. **En Oracle SQL Developer (conectado como `bike_owner` o `ADMIN`):**
   - Ejecutar `sql/02_ddl_plsql_bikestore.sql`.
3. **En Oracle SQL Developer (conectado como `bike_owner` o `ADMIN`), después del paso 2:**
   - Ejecutar `sql/03_sp_crud_frontend.sql` (SPs de Clientes, Productos, Inventario y Órdenes + datos demo; se puede re-ejecutar).
4. **En Oracle SQL Developer (conectado como `bike_owner`), después del paso 3:**
   - Ejecutar `sql/04_triggers_paquetes.sql` (paquetes, triggers, auditoria de precios e integridad).
   - Opcional: `sql/05_pruebas_acid.sql` para demostrar las propiedades ACID.
5. **En el servidor web PHP (XAMPP / Apache / PHP Built-in Server):**
   - Habilitar la extensión `pdo_oci` (y opcionalmente `oci8`) en `php.ini`.
   - Iniciar el servidor local desde la raíz del proyecto:
     ```bash
     php -S localhost:8000 -t public
     ```
   - Abrir en el navegador: `http://localhost:8000/login.php`.

> Si se vuelve a ejecutar el 02, hay que ejecutar de nuevo el 03 y el 04: el 02 borra las tablas y con ellas los triggers.

### Instalacion local (Oracle Free en Docker + XAMPP en Windows)

- La base se puede levantar con Docker: `docker start oracle-free` (Service name `FREEPDB1`).
- En Oracle Free / XE no existe el tablespace `DATA`. Despues del 01, ejecutar como SYSTEM:
  ```sql
  ALTER USER bike_owner QUOTA UNLIMITED ON USERS;
  ```
- Conexion PHP con Oracle:
  1. Descargar Oracle Instant Client Basic (x64) y descomprimirlo en `C:\oracle\`.
  2. Agregar al PATH la carpeta que contiene `oci.dll` (ej. `C:\oracle\...\instantclient_23_26`).
  3. En `C:\xampp\php\php.ini` activar `extension=oci8_19` y `extension=pdo_oci`.
  4. Verificar: `C:\xampp\php\php.exe -m | findstr /i oci` (deben salir `oci8` y `PDO_OCI`).
  5. Iniciar el servidor apuntando a la base local:
     ```
     $env:ORACLE_SERVICE="FREEPDB1"
     C:\xampp\php\php.exe -S localhost:8000 -t public
     ```

---

## 🧭 Permisos por rol en el Front-End (PHP)

| Rol de la aplicación | Clientes | Productos | Inventario | Órdenes | Accesos y bitácora |
| :--- | :---: | :---: | :---: | :---: | :---: |
| `ADMINISTRADOR` / `DESARROLLADOR` | Editar | Editar | Editar | Editar | Ver |
| `VENTAS` (`vendedor1`) | Editar | Solo lectura | Solo lectura | Editar | — |
| `INVENTARIO` (`bodega1`) | — | Editar | Editar | — | — |

El permiso se valida en el servidor en cada página y en cada POST (no solo se oculta el botón).

---

## ⚙️ Bloque 4: Paquetes, Triggers e Integridad (`04_triggers_paquetes.sql`)

**Estructura e integridad**
- `bike_auditoria_precios`: historial de precios (ALTA / CIERRE) con usuario y fecha.
- `uk_factura_orden`: una sola factura por orden.
- Indices sobre llaves foraneas de orden, detalle, precio e inventario.

**Paquetes PL/SQL**

| Paquete | Contenido | Roles con EXECUTE |
| :--- | :--- | :--- |
| `pkg_util` | `fn_id_estado`, `fn_precio_vigente_id` | admin, desarrollador |
| `pkg_inventario` | `fn_stock_disponible`, `sp_productos_bajo_stock` (cursor), `sp_listar_auditoria_precios` (cursor) | admin, desarrollador, inventario, ventas |
| `pkg_ventas` | `fn_total_orden`, `sp_reporte_ventas_tienda` (cursor), `sp_listar_facturas` (cursor) | admin, desarrollador, ventas |
| `pkg_seguridad` | `c_max_intentos` (5), `fn_intentos_restantes`, `sp_desbloquear_usuario` | admin, desarrollador |

**Triggers**

| Trigger | Evento | Efecto |
| :--- | :--- | :--- |
| `trg_detalle_descuenta_stock` | INSERT / UPDATE / DELETE en `bike_detalle_orden` | Rebaja o devuelve stock en `bike_inventario`; bloquea la venta sin stock |
| `trg_orden_cancelada_devuelve_stock` | Orden pasa a `CANCELADA` | Devuelve el stock de todas sus lineas (cursor FOR LOOP) |
| `trg_orden_facturada_genera_factura` | Orden pasa a `FACTURADA` | Crea el registro en `bike_facturacion` con el total de la orden |
| `trg_detalle_valida_orden` | INSERT / UPDATE / DELETE en `bike_detalle_orden` | Solo permite modificar el detalle de ordenes `PENDIENTE` |
| `trg_orden_transicion_estado` | Cambio de `estado_orden` | Impide cambiar el estado de ordenes `FACTURADA` o `CANCELADA` |
| `trg_auditoria_precio` | INSERT / cierre de precio en `bike_precio` | Registra ALTA y CIERRE en `bike_auditoria_precios` |
| `trg_usuario_bloqueo` | Aumento de `intentos_fallidos` | Pasa el usuario a `INACTIVO` al llegar a 5 intentos fallidos |

> Los SPs del 03 no tocan el inventario ni la facturacion: el rebajo, la devolucion de stock y la factura los hacen estos triggers.

> Usuario bloqueado: se reactiva con `pkg_seguridad.sp_desbloquear_usuario(usuario_id, p_ok, p_mensaje)`.

**Avisos importantes**

> ⚠️ **Historial de precios:** cada vez que se ejecuta el 04, la tabla `bike_auditoria_precios` se borra y se crea de nuevo vacia. Es decir, se pierde el registro de cambios de precio que se tenia hasta ese momento. Los precios de los productos no se tocan, solo su historial.

> ✅ **Login con Oracle real (Corregido):** En `config/conexion.php`, los parámetros `OUT` numéricos (`:p_usuario_id` y `:p_total_accesos`) de `sp_validar_login` fueron corregidos a `PDO::PARAM_STR | PDO::PARAM_INPUT_OUTPUT` para total compatibilidad con `PDO_OCI` contra Oracle real.

> 🚀 **Despliegue Automatizado (`.bat`):** Puede ejecutar toda la secuencia (`01` $\rightarrow$ `02` $\rightarrow$ `03` $\rightarrow$ `04` + validación de objetos compilados + `05` opcional) haciendo doble clic en `instalar_bd.bat`. Compatible con SQL*Plus, SQLcl y contenedor Docker `oracle-free`.

**Pruebas ACID (`05_pruebas_acid.sql`)**

| Propiedad | Prueba |
| :--- | :--- |
| Atomicidad | Orden con una linea valida y otra sin stock: el trigger la rechaza y el ROLLBACK deshace todo |
| Consistencia | Venta sin stock, stock negativo (CHECK) y factura duplicada (UNIQUE) son rechazados |
| Aislamiento | Dos sesiones (`Ctrl+Shift+N`): lectura consistente y bloqueo de fila (pasos manuales comentados) |
| Durabilidad | Orden confirmada que persiste despues de `docker restart oracle-free` |
