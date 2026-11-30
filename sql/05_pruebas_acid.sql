ALTER SESSION SET CURRENT_SCHEMA = bike_owner;
SET SERVEROUTPUT ON;

-- atomicidad
DECLARE
    v_cli             NUMBER;
    v_tienda          NUMBER;
    v_prod            NUMBER;
    v_precio          NUMBER;
    v_orden           NUMBER;
    v_activo          NUMBER := pkg_util.fn_id_estado('ACTIVO');
    v_ordenes_antes   NUMBER;
    v_ordenes_despues NUMBER;
    v_stock_antes     NUMBER;
BEGIN
    SELECT MIN(cliente_id) INTO v_cli FROM bike_clientes;
    SELECT tienda_id, producto_id INTO v_tienda, v_prod
      FROM bike_inventario
     WHERE cantidad_disponible >= 1
       AND pkg_util.fn_precio_vigente_id(producto_id) IS NOT NULL
     ORDER BY inventario_id
     FETCH FIRST 1 ROWS ONLY;
    v_precio      := pkg_util.fn_precio_vigente_id(v_prod);
    v_stock_antes := pkg_inventario.fn_stock_disponible(v_tienda, v_prod);
    SELECT COUNT(*) INTO v_ordenes_antes FROM bike_orden;

    BEGIN
        INSERT INTO bike_orden (cliente_id, tienda_id, id_estado)
        VALUES (v_cli, v_tienda, v_activo)
        RETURNING orden_id INTO v_orden;

        INSERT INTO bike_detalle_orden (orden_id, producto_id, cantidad, precio_id, id_estado)
        VALUES (v_orden, v_prod, 1, v_precio, v_activo);

        INSERT INTO bike_detalle_orden (orden_id, producto_id, cantidad, precio_id, id_estado)
        VALUES (v_orden, v_prod, v_stock_antes + 100, v_precio, v_activo);

        COMMIT;
    EXCEPTION
        WHEN OTHERS THEN
            ROLLBACK;
            DBMS_OUTPUT.PUT_LINE('atomicidad error esperado: ' || SQLERRM);
    END;

    SELECT COUNT(*) INTO v_ordenes_despues FROM bike_orden;
    DBMS_OUTPUT.PUT_LINE('atomicidad ordenes antes ' || v_ordenes_antes || ' despues ' || v_ordenes_despues);
    DBMS_OUTPUT.PUT_LINE('atomicidad stock antes ' || v_stock_antes || ' despues ' || pkg_inventario.fn_stock_disponible(v_tienda, v_prod));
END;
/

-- consistencia
DECLARE
    v_cli    NUMBER;
    v_tienda NUMBER;
    v_prod   NUMBER;
    v_orden  NUMBER;
    v_ok     NUMBER;
    v_msg    VARCHAR2(400);
    v_stock  NUMBER;
    v_fact   NUMBER;
BEGIN
    SELECT MIN(cliente_id) INTO v_cli FROM bike_clientes;
    SELECT tienda_id, producto_id INTO v_tienda, v_prod
      FROM bike_inventario
     WHERE cantidad_disponible >= 1
       AND pkg_util.fn_precio_vigente_id(producto_id) IS NOT NULL
     ORDER BY inventario_id
     FETCH FIRST 1 ROWS ONLY;
    v_stock := pkg_inventario.fn_stock_disponible(v_tienda, v_prod);

    sp_insertar_orden(v_cli, v_tienda, v_prod, v_stock + 1, v_orden, v_ok, v_msg);
    DBMS_OUTPUT.PUT_LINE('consistencia venta sin stock: ' || v_msg);
    DBMS_OUTPUT.PUT_LINE('consistencia stock antes ' || v_stock || ' despues ' || pkg_inventario.fn_stock_disponible(v_tienda, v_prod));

    BEGIN
        UPDATE bike_inventario SET cantidad_disponible = -1
         WHERE tienda_id = v_tienda AND producto_id = v_prod;
        DBMS_OUTPUT.PUT_LINE('consistencia stock negativo: no bloqueo');
    EXCEPTION
        WHEN OTHERS THEN
            DBMS_OUTPUT.PUT_LINE('consistencia stock negativo: ' || SQLERRM);
    END;

    SELECT MIN(orden_id) INTO v_fact FROM bike_facturacion;
    IF v_fact IS NULL THEN
        DBMS_OUTPUT.PUT_LINE('consistencia factura duplicada: sin facturas para probar');
    ELSE
        BEGIN
            INSERT INTO bike_facturacion (orden_id, total_factura, precios_id, id_estado)
            SELECT orden_id, total_factura, precios_id, id_estado FROM bike_facturacion WHERE orden_id = v_fact;
            DBMS_OUTPUT.PUT_LINE('consistencia factura duplicada: no bloqueo');
        EXCEPTION
            WHEN OTHERS THEN
                DBMS_OUTPUT.PUT_LINE('consistencia factura duplicada: ' || SQLERRM);
        END;
    END IF;
    ROLLBACK;
END;
/

-- aislamiento: requiere dos sesiones, no se ejecuta con f5
-- 1. abrir una hoja no compartida de bk_owner (ctrl+shift+n) como sesion b
-- 2. sesion a: ejecutar y no hacer commit
/*
UPDATE bike_inventario
   SET cantidad_disponible = cantidad_disponible - 1
 WHERE inventario_id = (SELECT MIN(inventario_id) FROM bike_inventario WHERE cantidad_disponible >= 2);
*/
-- 3. sesion b: lectura consistente, debe mostrar el valor sin el cambio de la sesion a
/*
SELECT inventario_id, cantidad_disponible
  FROM bike_inventario
 WHERE inventario_id = (SELECT MIN(inventario_id) FROM bike_inventario WHERE cantidad_disponible >= 1);
*/
-- 4. sesion b: intentar modificar la misma fila, queda en espera por el bloqueo
/*
UPDATE bike_inventario
   SET cantidad_disponible = cantidad_disponible - 1
 WHERE inventario_id = (SELECT MIN(inventario_id) FROM bike_inventario WHERE cantidad_disponible >= 1);
*/
-- 5. sesion a: ROLLBACK; la sesion b se libera
-- 6. sesion b: ROLLBACK;

-- durabilidad
DECLARE
    v_cli    NUMBER;
    v_tienda NUMBER;
    v_prod   NUMBER;
    v_orden  NUMBER;
    v_ok     NUMBER;
    v_msg    VARCHAR2(400);
BEGIN
    SELECT MIN(cliente_id) INTO v_cli FROM bike_clientes;
    SELECT tienda_id, producto_id INTO v_tienda, v_prod
      FROM bike_inventario
     WHERE cantidad_disponible >= 1
       AND pkg_util.fn_precio_vigente_id(producto_id) IS NOT NULL
     ORDER BY inventario_id
     FETCH FIRST 1 ROWS ONLY;

    sp_insertar_orden(v_cli, v_tienda, v_prod, 1, v_orden, v_ok, v_msg);
    DBMS_OUTPUT.PUT_LINE('durabilidad: ' || v_msg);
END;
/
-- durabilidad: reiniciar la base (docker restart oracle-free), reconectar y consultar
-- SELECT * FROM bike_orden ORDER BY orden_id DESC FETCH FIRST 1 ROWS ONLY;
