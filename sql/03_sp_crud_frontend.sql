-- =====================================================================
-- CURSO: SC-504 Lenguajes de Base de Datos - Defensa Final
-- PROYECTO: Sistema Transaccional "Bike Store"
-- ARCHIVO: 03_sp_crud_frontend.sql
-- DESCRIPCIÓN: Procedimientos almacenados que consume el Front-End PHP
--              (Clientes, Productos, Inventario y Órdenes) + datos demo.
--              El PHP NO ejecuta SELECT directos: todo pasa por estos SP.
-- EJECUCIÓN: Después de 02_ddl_plsql_bikestore.sql, como bike_owner o ADMIN.
-- NOTA PARA INTEGRANTE 1: estos SP NO rebajan inventario. El rebajo lo hace
--   el trigger sobre bike_detalle_orden. Aquí solo se valida el stock y se
--   bloquea la fila de inventario (FOR UPDATE) hasta el COMMIT.
-- =====================================================================

ALTER SESSION SET CURRENT_SCHEMA = bike_owner;

--------------------------------------------------------------------------------
-- 1. CATÁLOGOS PARA LISTAS DESPLEGABLES (SYS_REFCURSOR)
--------------------------------------------------------------------------------
CREATE OR REPLACE PROCEDURE sp_listar_marcas (
    p_cursor OUT SYS_REFCURSOR
) AS
BEGIN
    OPEN p_cursor FOR
        SELECT m.marca_id, m.nombre_marca
          FROM bike_marca m
          JOIN bike_estados e ON m.id_estado = e.id_estado
         WHERE e.nombre_estado = 'ACTIVO'
         ORDER BY m.nombre_marca;
END sp_listar_marcas;
/

CREATE OR REPLACE PROCEDURE sp_listar_categorias (
    p_cursor OUT SYS_REFCURSOR
) AS
BEGIN
    OPEN p_cursor FOR
        SELECT c.categoria_id, c.nombre_categoria
          FROM bike_categoria c
          JOIN bike_estados e ON c.id_estado = e.id_estado
         WHERE e.nombre_estado = 'ACTIVO'
         ORDER BY c.nombre_categoria;
END sp_listar_categorias;
/

CREATE OR REPLACE PROCEDURE sp_listar_tiendas (
    p_cursor OUT SYS_REFCURSOR
) AS
BEGIN
    OPEN p_cursor FOR
        SELECT t.tienda_id, t.nombre_tienda
          FROM bike_tienda t
          JOIN bike_estados e ON t.id_estado = e.id_estado
         WHERE e.nombre_estado = 'ACTIVO'
         ORDER BY t.nombre_tienda;
END sp_listar_tiendas;
/

--------------------------------------------------------------------------------
-- 2. CLIENTES (Crear / Actualizar / Listar)
--------------------------------------------------------------------------------
CREATE OR REPLACE PROCEDURE sp_insertar_cliente (
    p_nombre           IN  VARCHAR2,
    p_apellido_paterno IN  VARCHAR2,
    p_apellido_materno IN  VARCHAR2,
    p_correo           IN  VARCHAR2,
    p_telefono         IN  VARCHAR2,
    p_cliente_id       OUT NUMBER,
    p_ok               OUT NUMBER,
    p_mensaje          OUT VARCHAR2
) AS
    v_activo NUMBER;
BEGIN
    p_ok := 0;
    SELECT id_estado INTO v_activo FROM bike_estados WHERE nombre_estado = 'ACTIVO';

    INSERT INTO bike_clientes (nombre, apellido_paterno, apellido_materno, id_estado)
    VALUES (TRIM(p_nombre), TRIM(p_apellido_paterno), TRIM(p_apellido_materno), v_activo)
    RETURNING cliente_id INTO p_cliente_id;

    IF p_correo IS NOT NULL THEN
        INSERT INTO bike_correo_clientes (cliente_id, correo_electronico, id_estado)
        VALUES (p_cliente_id, LOWER(TRIM(p_correo)), v_activo);
    END IF;

    IF p_telefono IS NOT NULL THEN
        INSERT INTO bike_telefono (cliente_id, numero_telefono, tipo_telefono, id_estado)
        VALUES (p_cliente_id, TRIM(p_telefono), 'MOVIL', v_activo);
    END IF;

    COMMIT;
    p_ok      := 1;
    p_mensaje := 'Cliente registrado correctamente.';
EXCEPTION
    WHEN DUP_VAL_ON_INDEX THEN
        ROLLBACK;
        p_cliente_id := NULL;
        p_mensaje    := 'Error: Ya existe un cliente con ese correo electrónico.';
    WHEN OTHERS THEN
        ROLLBACK;
        p_cliente_id := NULL;
        p_mensaje    := 'Error al registrar cliente: ' || SUBSTR(SQLERRM, 1, 300);
END sp_insertar_cliente;
/

CREATE OR REPLACE PROCEDURE sp_actualizar_cliente (
    p_cliente_id       IN  NUMBER,
    p_nombre           IN  VARCHAR2,
    p_apellido_paterno IN  VARCHAR2,
    p_apellido_materno IN  VARCHAR2,
    p_correo           IN  VARCHAR2,
    p_telefono         IN  VARCHAR2,
    p_id_estado        IN  NUMBER,
    p_ok               OUT NUMBER,
    p_mensaje          OUT VARCHAR2
) AS
    v_activo NUMBER;
BEGIN
    p_ok := 0;
    SELECT id_estado INTO v_activo FROM bike_estados WHERE nombre_estado = 'ACTIVO';

    UPDATE bike_clientes
       SET nombre           = TRIM(p_nombre),
           apellido_paterno = TRIM(p_apellido_paterno),
           apellido_materno = TRIM(p_apellido_materno),
           id_estado        = p_id_estado
     WHERE cliente_id = p_cliente_id;

    IF SQL%ROWCOUNT = 0 THEN
        ROLLBACK;
        p_mensaje := 'Error: No se encontró el cliente indicado.';
        RETURN;
    END IF;

    IF p_correo IS NOT NULL THEN
        UPDATE bike_correo_clientes
           SET correo_electronico = LOWER(TRIM(p_correo))
         WHERE correo_cliente_id = (SELECT MIN(x.correo_cliente_id)
                                      FROM bike_correo_clientes x
                                     WHERE x.cliente_id = p_cliente_id);
        IF SQL%ROWCOUNT = 0 THEN
            INSERT INTO bike_correo_clientes (cliente_id, correo_electronico, id_estado)
            VALUES (p_cliente_id, LOWER(TRIM(p_correo)), v_activo);
        END IF;
    END IF;

    IF p_telefono IS NOT NULL THEN
        UPDATE bike_telefono
           SET numero_telefono = TRIM(p_telefono)
         WHERE telefono_id = (SELECT MIN(x.telefono_id)
                                FROM bike_telefono x
                               WHERE x.cliente_id = p_cliente_id);
        IF SQL%ROWCOUNT = 0 THEN
            INSERT INTO bike_telefono (cliente_id, numero_telefono, tipo_telefono, id_estado)
            VALUES (p_cliente_id, TRIM(p_telefono), 'MOVIL', v_activo);
        END IF;
    END IF;

    COMMIT;
    p_ok      := 1;
    p_mensaje := 'Cliente actualizado correctamente.';
EXCEPTION
    WHEN DUP_VAL_ON_INDEX THEN
        ROLLBACK;
        p_mensaje := 'Error: Ese correo electrónico ya pertenece a otro cliente.';
    WHEN OTHERS THEN
        ROLLBACK;
        p_mensaje := 'Error al actualizar cliente: ' || SUBSTR(SQLERRM, 1, 300);
END sp_actualizar_cliente;
/

-- p_cliente_id NULL = todos los clientes; con valor = solo ese cliente (para editar)
CREATE OR REPLACE PROCEDURE sp_listar_clientes (
    p_cliente_id IN  NUMBER,
    p_cursor     OUT SYS_REFCURSOR
) AS
BEGIN
    OPEN p_cursor FOR
        SELECT c.cliente_id,
               c.nombre,
               c.apellido_paterno,
               c.apellido_materno,
               (SELECT MIN(x.correo_electronico) FROM bike_correo_clientes x
                 WHERE x.cliente_id = c.cliente_id) AS correo,
               (SELECT MIN(t.numero_telefono) FROM bike_telefono t
                 WHERE t.cliente_id = c.cliente_id) AS telefono,
               c.id_estado,
               e.nombre_estado
          FROM bike_clientes c
          JOIN bike_estados e ON c.id_estado = e.id_estado
         WHERE p_cliente_id IS NULL OR c.cliente_id = p_cliente_id
         ORDER BY c.cliente_id;
END sp_listar_clientes;
/

--------------------------------------------------------------------------------
-- 3. PRODUCTOS (Crear / Actualizar / Listar) - el precio vive en bike_precio
--------------------------------------------------------------------------------
CREATE OR REPLACE PROCEDURE sp_insertar_producto (
    p_nombre       IN  VARCHAR2,
    p_marca_id     IN  NUMBER,
    p_categoria_id IN  NUMBER,
    p_anyo_modelo  IN  NUMBER,
    p_codigo       IN  VARCHAR2,
    p_precio       IN  NUMBER,
    p_producto_id  OUT NUMBER,
    p_ok           OUT NUMBER,
    p_mensaje      OUT VARCHAR2
) AS
    v_activo      NUMBER;
    v_tipo_precio NUMBER;
BEGIN
    p_ok := 0;
    IF p_precio IS NULL OR p_precio < 0 THEN
        p_mensaje := 'Error: El precio debe ser mayor o igual a cero.';
        RETURN;
    END IF;

    SELECT id_estado INTO v_activo FROM bike_estados WHERE nombre_estado = 'ACTIVO';
    SELECT tipo_precio_id INTO v_tipo_precio FROM bike_tipo_precio WHERE nombre_tipo = 'VENTA';

    INSERT INTO bike_producto (nombre_producto, marca_id, categoria_id, anyo_modelo, codigo_producto, id_estado)
    VALUES (TRIM(p_nombre), p_marca_id, p_categoria_id, p_anyo_modelo, UPPER(TRIM(p_codigo)), v_activo)
    RETURNING producto_id INTO p_producto_id;

    INSERT INTO bike_precio (producto_id, tipo_precio_id, precio, fecha_inicio, id_estado)
    VALUES (p_producto_id, v_tipo_precio, p_precio, SYSDATE, v_activo);

    COMMIT;
    p_ok      := 1;
    p_mensaje := 'Producto registrado correctamente.';
EXCEPTION
    WHEN NO_DATA_FOUND THEN
        ROLLBACK;
        p_producto_id := NULL;
        p_mensaje     := 'Error: Faltan datos base (estado ACTIVO o tipo de precio VENTA). Ejecute 03_sp_crud_frontend.sql completo.';
    WHEN DUP_VAL_ON_INDEX THEN
        ROLLBACK;
        p_producto_id := NULL;
        p_mensaje     := 'Error: Ya existe un producto con ese código.';
    WHEN OTHERS THEN
        ROLLBACK;
        p_producto_id := NULL;
        p_mensaje     := 'Error al registrar producto: ' || SUBSTR(SQLERRM, 1, 300);
END sp_insertar_producto;
/

CREATE OR REPLACE PROCEDURE sp_actualizar_producto (
    p_producto_id  IN  NUMBER,
    p_nombre       IN  VARCHAR2,
    p_marca_id     IN  NUMBER,
    p_categoria_id IN  NUMBER,
    p_anyo_modelo  IN  NUMBER,
    p_codigo       IN  VARCHAR2,
    p_precio       IN  NUMBER,
    p_id_estado    IN  NUMBER,
    p_ok           OUT NUMBER,
    p_mensaje      OUT VARCHAR2
) AS
    v_activo      NUMBER;
    v_tipo_precio NUMBER;
    v_precio_id   NUMBER;
    v_actual      NUMBER;
BEGIN
    p_ok := 0;
    IF p_precio IS NULL OR p_precio < 0 THEN
        p_mensaje := 'Error: El precio debe ser mayor o igual a cero.';
        RETURN;
    END IF;

    SELECT id_estado INTO v_activo FROM bike_estados WHERE nombre_estado = 'ACTIVO';
    SELECT tipo_precio_id INTO v_tipo_precio FROM bike_tipo_precio WHERE nombre_tipo = 'VENTA';

    UPDATE bike_producto
       SET nombre_producto = TRIM(p_nombre),
           marca_id        = p_marca_id,
           categoria_id    = p_categoria_id,
           anyo_modelo     = p_anyo_modelo,
           codigo_producto = UPPER(TRIM(p_codigo)),
           id_estado       = p_id_estado
     WHERE producto_id = p_producto_id;

    IF SQL%ROWCOUNT = 0 THEN
        ROLLBACK;
        p_mensaje := 'Error: No se encontró el producto indicado.';
        RETURN;
    END IF;

    -- Precio vigente (fecha_fin IS NULL). Si cambia, se cierra el anterior y se abre uno nuevo
    -- para conservar el historial que referencian las órdenes ya creadas.
    SELECT MAX(precio_id) INTO v_precio_id
      FROM bike_precio
     WHERE producto_id = p_producto_id
       AND tipo_precio_id = v_tipo_precio
       AND fecha_fin IS NULL;

    IF v_precio_id IS NOT NULL THEN
        SELECT precio INTO v_actual FROM bike_precio WHERE precio_id = v_precio_id;
    END IF;

    IF v_precio_id IS NULL OR v_actual <> p_precio THEN
        IF v_precio_id IS NOT NULL THEN
            UPDATE bike_precio SET fecha_fin = SYSDATE WHERE precio_id = v_precio_id;
        END IF;
        INSERT INTO bike_precio (producto_id, tipo_precio_id, precio, fecha_inicio, id_estado)
        VALUES (p_producto_id, v_tipo_precio, p_precio, SYSDATE, v_activo);
    END IF;

    COMMIT;
    p_ok      := 1;
    p_mensaje := 'Producto actualizado correctamente.';
EXCEPTION
    WHEN DUP_VAL_ON_INDEX THEN
        ROLLBACK;
        p_mensaje := 'Error: Ese código ya pertenece a otro producto.';
    WHEN OTHERS THEN
        ROLLBACK;
        p_mensaje := 'Error al actualizar producto: ' || SUBSTR(SQLERRM, 1, 300);
END sp_actualizar_producto;
/

-- p_producto_id NULL = todos; con valor = solo ese producto
CREATE OR REPLACE PROCEDURE sp_listar_productos (
    p_producto_id IN  NUMBER,
    p_cursor      OUT SYS_REFCURSOR
) AS
BEGIN
    OPEN p_cursor FOR
        SELECT p.producto_id,
               p.codigo_producto,
               p.nombre_producto,
               p.marca_id,
               m.nombre_marca,
               p.categoria_id,
               c.nombre_categoria,
               p.anyo_modelo,
               (SELECT pr.precio FROM bike_precio pr
                 WHERE pr.precio_id = (SELECT MAX(x.precio_id) FROM bike_precio x
                                        WHERE x.producto_id = p.producto_id
                                          AND x.fecha_fin IS NULL)) AS precio_actual,
               (SELECT NVL(SUM(i.cantidad_disponible), 0) FROM bike_inventario i
                 WHERE i.producto_id = p.producto_id) AS stock_total,
               p.id_estado,
               e.nombre_estado
          FROM bike_producto p
          JOIN bike_marca m     ON p.marca_id = m.marca_id
          JOIN bike_categoria c ON p.categoria_id = c.categoria_id
          JOIN bike_estados e   ON p.id_estado = e.id_estado
         WHERE p_producto_id IS NULL OR p.producto_id = p_producto_id
         ORDER BY p.producto_id;
END sp_listar_productos;
/

--------------------------------------------------------------------------------
-- 4. INVENTARIO (fija la cantidad disponible de un producto en una tienda)
--------------------------------------------------------------------------------
CREATE OR REPLACE PROCEDURE sp_ajustar_inventario (
    p_tienda_id   IN  NUMBER,
    p_producto_id IN  NUMBER,
    p_cantidad    IN  NUMBER,
    p_ok          OUT NUMBER,
    p_mensaje     OUT VARCHAR2
) AS
    v_activo NUMBER;
BEGIN
    p_ok := 0;
    IF p_cantidad IS NULL OR p_cantidad < 0 THEN
        p_mensaje := 'Error: La cantidad no puede ser negativa.';
        RETURN;
    END IF;

    SELECT id_estado INTO v_activo FROM bike_estados WHERE nombre_estado = 'ACTIVO';

    UPDATE bike_inventario
       SET cantidad_disponible = p_cantidad
     WHERE tienda_id = p_tienda_id
       AND producto_id = p_producto_id;

    IF SQL%ROWCOUNT = 0 THEN
        INSERT INTO bike_inventario (tienda_id, producto_id, cantidad_disponible, id_estado)
        VALUES (p_tienda_id, p_producto_id, p_cantidad, v_activo);
    END IF;

    COMMIT;
    p_ok      := 1;
    p_mensaje := 'Inventario actualizado correctamente.';
EXCEPTION
    WHEN OTHERS THEN
        ROLLBACK;
        p_mensaje := 'Error al ajustar inventario: ' || SUBSTR(SQLERRM, 1, 300);
END sp_ajustar_inventario;
/

CREATE OR REPLACE PROCEDURE sp_listar_inventario (
    p_cursor OUT SYS_REFCURSOR
) AS
BEGIN
    OPEN p_cursor FOR
        SELECT i.inventario_id,
               i.tienda_id,
               t.nombre_tienda,
               i.producto_id,
               p.codigo_producto,
               p.nombre_producto,
               i.cantidad_disponible,
               e.nombre_estado
          FROM bike_inventario i
          JOIN bike_tienda t   ON i.tienda_id = t.tienda_id
          JOIN bike_producto p ON i.producto_id = p.producto_id
          JOIN bike_estados e  ON i.id_estado = e.id_estado
         ORDER BY t.nombre_tienda, p.nombre_producto;
END sp_listar_inventario;
/

--------------------------------------------------------------------------------
-- 5. ÓRDENES (Crear con su primera línea / agregar línea / cambiar estado / listar)
--------------------------------------------------------------------------------
CREATE OR REPLACE PROCEDURE sp_insertar_orden (
    p_cliente_id  IN  NUMBER,
    p_tienda_id   IN  NUMBER,
    p_producto_id IN  NUMBER,
    p_cantidad    IN  NUMBER,
    p_orden_id    OUT NUMBER,
    p_ok          OUT NUMBER,
    p_mensaje     OUT VARCHAR2
) AS
    v_activo      NUMBER;
    v_tipo_precio NUMBER;
    v_precio_id   NUMBER;
    v_stock       NUMBER;
    v_existe      NUMBER;
BEGIN
    p_ok := 0;
    IF p_cantidad IS NULL OR p_cantidad <= 0 THEN
        p_mensaje := 'Error: La cantidad debe ser mayor a cero.';
        RETURN;
    END IF;

    SELECT id_estado INTO v_activo FROM bike_estados WHERE nombre_estado = 'ACTIVO';
    SELECT tipo_precio_id INTO v_tipo_precio FROM bike_tipo_precio WHERE nombre_tipo = 'VENTA';

    SELECT COUNT(*) INTO v_existe
      FROM bike_clientes
     WHERE cliente_id = p_cliente_id AND id_estado = v_activo;
    IF v_existe = 0 THEN
        p_mensaje := 'Error: El cliente no existe o está inactivo.';
        RETURN;
    END IF;

    SELECT MAX(precio_id) INTO v_precio_id
      FROM bike_precio
     WHERE producto_id = p_producto_id
       AND tipo_precio_id = v_tipo_precio
       AND fecha_fin IS NULL;
    IF v_precio_id IS NULL THEN
        p_mensaje := 'Error: El producto no tiene un precio de venta vigente.';
        RETURN;
    END IF;

    -- Bloquea la fila de inventario hasta el COMMIT/ROLLBACK (evita vender el mismo stock dos veces)
    BEGIN
        SELECT cantidad_disponible INTO v_stock
          FROM bike_inventario
         WHERE tienda_id = p_tienda_id AND producto_id = p_producto_id
           FOR UPDATE;
    EXCEPTION
        WHEN NO_DATA_FOUND THEN
            v_stock := 0;
    END;

    IF v_stock < p_cantidad THEN
        ROLLBACK;
        p_mensaje := 'Error: Stock insuficiente en la tienda (disponible: ' || v_stock || ').';
        RETURN;
    END IF;

    INSERT INTO bike_orden (cliente_id, tienda_id, id_estado)
    VALUES (p_cliente_id, p_tienda_id, v_activo)
    RETURNING orden_id INTO p_orden_id;

    INSERT INTO bike_detalle_orden (orden_id, producto_id, cantidad, precio_id, id_estado)
    VALUES (p_orden_id, p_producto_id, p_cantidad, v_precio_id, v_activo);

    COMMIT;
    p_ok      := 1;
    p_mensaje := 'Orden #' || p_orden_id || ' creada correctamente.';
EXCEPTION
    WHEN OTHERS THEN
        ROLLBACK;
        p_orden_id := NULL;
        p_mensaje  := 'Error al crear la orden: ' || SUBSTR(SQLERRM, 1, 300);
END sp_insertar_orden;
/

CREATE OR REPLACE PROCEDURE sp_agregar_detalle_orden (
    p_orden_id    IN  NUMBER,
    p_producto_id IN  NUMBER,
    p_cantidad    IN  NUMBER,
    p_ok          OUT NUMBER,
    p_mensaje     OUT VARCHAR2
) AS
    v_activo      NUMBER;
    v_tipo_precio NUMBER;
    v_precio_id   NUMBER;
    v_stock       NUMBER;
    v_tienda_id   NUMBER;
    v_estado_ord  VARCHAR2(25);
BEGIN
    p_ok := 0;
    IF p_cantidad IS NULL OR p_cantidad <= 0 THEN
        p_mensaje := 'Error: La cantidad debe ser mayor a cero.';
        RETURN;
    END IF;

    SELECT id_estado INTO v_activo FROM bike_estados WHERE nombre_estado = 'ACTIVO';
    SELECT tipo_precio_id INTO v_tipo_precio FROM bike_tipo_precio WHERE nombre_tipo = 'VENTA';

    BEGIN
        SELECT tienda_id, estado_orden INTO v_tienda_id, v_estado_ord
          FROM bike_orden
         WHERE orden_id = p_orden_id
           FOR UPDATE;
    EXCEPTION
        WHEN NO_DATA_FOUND THEN
            p_mensaje := 'Error: La orden indicada no existe.';
            RETURN;
    END;

    IF v_estado_ord <> 'PENDIENTE' THEN
        ROLLBACK;
        p_mensaje := 'Error: Solo se pueden agregar productos a órdenes PENDIENTES.';
        RETURN;
    END IF;

    SELECT MAX(precio_id) INTO v_precio_id
      FROM bike_precio
     WHERE producto_id = p_producto_id
       AND tipo_precio_id = v_tipo_precio
       AND fecha_fin IS NULL;
    IF v_precio_id IS NULL THEN
        ROLLBACK;
        p_mensaje := 'Error: El producto no tiene un precio de venta vigente.';
        RETURN;
    END IF;

    BEGIN
        SELECT cantidad_disponible INTO v_stock
          FROM bike_inventario
         WHERE tienda_id = v_tienda_id AND producto_id = p_producto_id
           FOR UPDATE;
    EXCEPTION
        WHEN NO_DATA_FOUND THEN
            v_stock := 0;
    END;

    IF v_stock < p_cantidad THEN
        ROLLBACK;
        p_mensaje := 'Error: Stock insuficiente en la tienda (disponible: ' || v_stock || ').';
        RETURN;
    END IF;

    INSERT INTO bike_detalle_orden (orden_id, producto_id, cantidad, precio_id, id_estado)
    VALUES (p_orden_id, p_producto_id, p_cantidad, v_precio_id, v_activo);

    COMMIT;
    p_ok      := 1;
    p_mensaje := 'Producto agregado a la orden #' || p_orden_id || '.';
EXCEPTION
    WHEN OTHERS THEN
        ROLLBACK;
        p_mensaje := 'Error al agregar el producto: ' || SUBSTR(SQLERRM, 1, 300);
END sp_agregar_detalle_orden;
/

CREATE OR REPLACE PROCEDURE sp_actualizar_orden (
    p_orden_id     IN  NUMBER,
    p_estado_orden IN  VARCHAR2,
    p_ok           OUT NUMBER,
    p_mensaje      OUT VARCHAR2
) AS
    v_actual VARCHAR2(25);
BEGIN
    p_ok := 0;
    IF p_estado_orden IS NULL OR p_estado_orden NOT IN ('PENDIENTE','PROCESADA','FACTURADA','CANCELADA') THEN
        p_mensaje := 'Error: Estado de orden no válido.';
        RETURN;
    END IF;

    BEGIN
        SELECT estado_orden INTO v_actual
          FROM bike_orden
         WHERE orden_id = p_orden_id
           FOR UPDATE;
    EXCEPTION
        WHEN NO_DATA_FOUND THEN
            p_mensaje := 'Error: La orden indicada no existe.';
            RETURN;
    END;

    IF v_actual IN ('FACTURADA','CANCELADA') THEN
        ROLLBACK;
        p_mensaje := 'Error: Una orden ' || v_actual || ' ya no se puede modificar.';
        RETURN;
    END IF;

    UPDATE bike_orden SET estado_orden = p_estado_orden WHERE orden_id = p_orden_id;

    COMMIT;
    p_ok      := 1;
    p_mensaje := 'Orden #' || p_orden_id || ' actualizada a ' || p_estado_orden || '.';
EXCEPTION
    WHEN OTHERS THEN
        ROLLBACK;
        p_mensaje := 'Error al actualizar la orden: ' || SUBSTR(SQLERRM, 1, 300);
END sp_actualizar_orden;
/

-- p_orden_id NULL = todas las órdenes; con valor = solo esa orden
CREATE OR REPLACE PROCEDURE sp_listar_ordenes (
    p_orden_id IN  NUMBER,
    p_cursor   OUT SYS_REFCURSOR
) AS
BEGIN
    OPEN p_cursor FOR
        SELECT o.orden_id,
               TO_CHAR(o.fecha_orden, 'YYYY-MM-DD HH24:MI') AS fecha_orden,
               o.cliente_id,
               c.nombre || ' ' || c.apellido_paterno AS cliente,
               o.tienda_id,
               t.nombre_tienda,
               o.estado_orden,
               (SELECT NVL(SUM(d.cantidad * pr.precio), 0)
                  FROM bike_detalle_orden d
                  JOIN bike_precio pr ON pr.precio_id = d.precio_id
                 WHERE d.orden_id = o.orden_id) AS total,
               (SELECT COUNT(*) FROM bike_detalle_orden d
                 WHERE d.orden_id = o.orden_id) AS lineas
          FROM bike_orden o
          JOIN bike_clientes c ON o.cliente_id = c.cliente_id
          JOIN bike_tienda t   ON o.tienda_id = t.tienda_id
         WHERE p_orden_id IS NULL OR o.orden_id = p_orden_id
         ORDER BY o.orden_id DESC;
END sp_listar_ordenes;
/

CREATE OR REPLACE PROCEDURE sp_listar_detalle_orden (
    p_orden_id IN  NUMBER,
    p_cursor   OUT SYS_REFCURSOR
) AS
BEGIN
    OPEN p_cursor FOR
        SELECT d.detalle_orden_id,
               p.codigo_producto,
               p.nombre_producto,
               d.cantidad,
               pr.precio,
               d.cantidad * pr.precio AS subtotal
          FROM bike_detalle_orden d
          JOIN bike_producto p ON d.producto_id = p.producto_id
          JOIN bike_precio pr  ON d.precio_id = pr.precio_id
         WHERE d.orden_id = p_orden_id
         ORDER BY d.detalle_orden_id;
END sp_listar_detalle_orden;
/

--------------------------------------------------------------------------------
-- 6. PRIVILEGIOS EXECUTE POR ROL (la seguridad se prueba con vendedor1 / bodega1 / dev_bike)
--------------------------------------------------------------------------------
-- Administrador y desarrollador: todo el front-end
GRANT EXECUTE ON sp_listar_marcas          TO rol_admin_bike, rol_desarrollador_bike, rol_inventario_bike;
GRANT EXECUTE ON sp_listar_categorias      TO rol_admin_bike, rol_desarrollador_bike, rol_inventario_bike;
GRANT EXECUTE ON sp_listar_tiendas         TO rol_admin_bike, rol_desarrollador_bike, rol_ventas_bike, rol_inventario_bike;
GRANT EXECUTE ON sp_insertar_cliente       TO rol_admin_bike, rol_desarrollador_bike, rol_ventas_bike;
GRANT EXECUTE ON sp_actualizar_cliente     TO rol_admin_bike, rol_desarrollador_bike, rol_ventas_bike;
GRANT EXECUTE ON sp_listar_clientes        TO rol_admin_bike, rol_desarrollador_bike, rol_ventas_bike;
GRANT EXECUTE ON sp_insertar_producto      TO rol_admin_bike, rol_desarrollador_bike, rol_inventario_bike;
GRANT EXECUTE ON sp_actualizar_producto    TO rol_admin_bike, rol_desarrollador_bike, rol_inventario_bike;
GRANT EXECUTE ON sp_listar_productos       TO rol_admin_bike, rol_desarrollador_bike, rol_ventas_bike, rol_inventario_bike;
GRANT EXECUTE ON sp_ajustar_inventario     TO rol_admin_bike, rol_desarrollador_bike, rol_inventario_bike;
GRANT EXECUTE ON sp_listar_inventario      TO rol_admin_bike, rol_desarrollador_bike, rol_ventas_bike, rol_inventario_bike;
GRANT EXECUTE ON sp_insertar_orden         TO rol_admin_bike, rol_desarrollador_bike, rol_ventas_bike;
GRANT EXECUTE ON sp_agregar_detalle_orden  TO rol_admin_bike, rol_desarrollador_bike, rol_ventas_bike;
GRANT EXECUTE ON sp_actualizar_orden       TO rol_admin_bike, rol_desarrollador_bike, rol_ventas_bike;
GRANT EXECUTE ON sp_listar_ordenes         TO rol_admin_bike, rol_desarrollador_bike, rol_ventas_bike;
GRANT EXECUTE ON sp_listar_detalle_orden   TO rol_admin_bike, rol_desarrollador_bike, rol_ventas_bike;

--------------------------------------------------------------------------------
-- 7. DATOS DEMO (idempotentes: se pueden re-ejecutar sin duplicar)
--------------------------------------------------------------------------------
DECLARE
    v_activo NUMBER;
    v_tienda NUMBER;
    v_ok     NUMBER;
    v_msg    VARCHAR2(400);
    v_cli    NUMBER;

    PROCEDURE nuevo_producto (
        p_nom    VARCHAR2, p_marca VARCHAR2, p_cat VARCHAR2, p_anyo NUMBER,
        p_cod    VARCHAR2, p_precio NUMBER,  p_stock NUMBER
    ) IS
        v_marca NUMBER;
        v_categ NUMBER;
        v_prod  NUMBER;
    BEGIN
        SELECT marca_id INTO v_marca FROM bike_marca WHERE nombre_marca = p_marca;
        SELECT MIN(categoria_id) INTO v_categ FROM bike_categoria WHERE nombre_categoria = p_cat;
        sp_insertar_producto(p_nom, v_marca, v_categ, p_anyo, p_cod, p_precio, v_prod, v_ok, v_msg);
        SELECT producto_id INTO v_prod FROM bike_producto WHERE codigo_producto = p_cod;
        sp_ajustar_inventario(v_tienda, v_prod, p_stock, v_ok, v_msg);
    END nuevo_producto;
BEGIN
    SELECT id_estado INTO v_activo FROM bike_estados WHERE nombre_estado = 'ACTIVO';

    MERGE INTO bike_tipo_precio t USING (SELECT 'VENTA' AS n FROM dual) s ON (t.nombre_tipo = s.n)
    WHEN NOT MATCHED THEN INSERT (nombre_tipo, id_estado) VALUES (s.n, v_activo);

    MERGE INTO bike_tipo_categoria t USING (SELECT 'Bicicletas' AS n FROM dual) s ON (t.nombre_tipo_categoria = s.n)
    WHEN NOT MATCHED THEN INSERT (nombre_tipo_categoria, id_estado) VALUES (s.n, v_activo);

    MERGE INTO bike_tipo_categoria t USING (SELECT 'Accesorios' AS n FROM dual) s ON (t.nombre_tipo_categoria = s.n)
    WHEN NOT MATCHED THEN INSERT (nombre_tipo_categoria, id_estado) VALUES (s.n, v_activo);

    MERGE INTO bike_marca t USING (SELECT 'Trek' AS n FROM dual) s ON (t.nombre_marca = s.n)
    WHEN NOT MATCHED THEN INSERT (nombre_marca, id_estado) VALUES (s.n, v_activo);

    MERGE INTO bike_marca t USING (SELECT 'Specialized' AS n FROM dual) s ON (t.nombre_marca = s.n)
    WHEN NOT MATCHED THEN INSERT (nombre_marca, id_estado) VALUES (s.n, v_activo);

    MERGE INTO bike_marca t USING (SELECT 'Giant' AS n FROM dual) s ON (t.nombre_marca = s.n)
    WHEN NOT MATCHED THEN INSERT (nombre_marca, id_estado) VALUES (s.n, v_activo);

    INSERT INTO bike_categoria (nombre_categoria, tipo_categoria_id, id_estado)
    SELECT 'Montaña', (SELECT tipo_categoria_id FROM bike_tipo_categoria WHERE nombre_tipo_categoria = 'Bicicletas'), v_activo
      FROM dual WHERE NOT EXISTS (SELECT 1 FROM bike_categoria WHERE nombre_categoria = 'Montaña');

    INSERT INTO bike_categoria (nombre_categoria, tipo_categoria_id, id_estado)
    SELECT 'Ruta', (SELECT tipo_categoria_id FROM bike_tipo_categoria WHERE nombre_tipo_categoria = 'Bicicletas'), v_activo
      FROM dual WHERE NOT EXISTS (SELECT 1 FROM bike_categoria WHERE nombre_categoria = 'Ruta');

    INSERT INTO bike_categoria (nombre_categoria, tipo_categoria_id, id_estado)
    SELECT 'Cascos', (SELECT tipo_categoria_id FROM bike_tipo_categoria WHERE nombre_tipo_categoria = 'Accesorios'), v_activo
      FROM dual WHERE NOT EXISTS (SELECT 1 FROM bike_categoria WHERE nombre_categoria = 'Cascos');

    INSERT INTO bike_tienda (nombre_tienda, id_estado)
    SELECT 'Bike Store Central', v_activo
      FROM dual WHERE NOT EXISTS (SELECT 1 FROM bike_tienda WHERE nombre_tienda = 'Bike Store Central');

    SELECT tienda_id INTO v_tienda FROM bike_tienda WHERE nombre_tienda = 'Bike Store Central';

    nuevo_producto('Trek Marlin 7',        'Trek',        'Montaña', 2025, 'TRK-MAR7-25', 689000,  10);
    nuevo_producto('Specialized Allez',    'Specialized', 'Ruta',    2025, 'SPZ-ALLEZ-25', 1150000,  5);
    nuevo_producto('Giant Escape 3',       'Giant',       'Ruta',    2024, 'GNT-ESC3-24',  420000,   8);
    nuevo_producto('Casco Trek Solstice',  'Trek',        'Cascos',  2025, 'TRK-CASCO-25', 45000,   25);

    -- Clientes demo solo si no hay ninguno
    SELECT COUNT(*) INTO v_cli FROM bike_clientes;
    IF v_cli = 0 THEN
        sp_insertar_cliente('María', 'Rodríguez', 'Soto',  'maria.rodriguez@example.com', '88881111', v_cli, v_ok, v_msg);
        sp_insertar_cliente('Carlos', 'Jiménez',  NULL,    'carlos.jimenez@example.com',  '88882222', v_cli, v_ok, v_msg);
    END IF;
END;
/
