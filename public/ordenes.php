<?php
/**
 * CURSO: SC-504 Lenguajes de Base de Datos - Defensa Final
 * ARCHIVO: public/ordenes.php
 * DESCRIPCIÓN: Mantenimiento de Órdenes (Crear / Actualizar / Listar).
 *   - Crear:      sp_insertar_orden (orden + primera línea en una sola transacción)
 *   - Actualizar: sp_agregar_detalle_orden y sp_actualizar_orden (estado)
 *   - Listar:     sp_listar_ordenes y sp_listar_detalle_orden
 *   El rebajo de inventario NO se hace aquí: lo ejecuta el trigger sobre bike_detalle_orden.
 */

declare(strict_types=1);
require_once __DIR__ . '/../includes/layout.php';

bikeRequire('ordenes');
$puedeEditar = bikePuede('ordenes', 'editar');

$errores   = [];
$detalleId = getEntero('detalle');
$f = ['cliente_id' => '', 'tienda_id' => '', 'producto_id' => '', 'cantidad' => '1'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrfValido()) {
        $errores[] = 'Token de seguridad inválido. Recargue la página e intente de nuevo.';
    } elseif (!$puedeEditar) {
        http_response_code(403);
        $errores[] = 'Su rol no tiene permiso para modificar órdenes.';
    } else {
        $accion = postStr('accion');
        foreach (array_keys($f) as $campo) {
            $f[$campo] = postStr($campo);
        }
        $ordenPost = postEntero('orden_id');

        try {
            if ($accion === 'crear') {
                if (!ctype_digit($f['cliente_id'])) {
                    $errores[] = 'Seleccione un cliente.';
                }
                if (!ctype_digit($f['tienda_id'])) {
                    $errores[] = 'Seleccione una tienda.';
                }
                if (!ctype_digit($f['producto_id'])) {
                    $errores[] = 'Seleccione un producto.';
                }
                if (preg_match('/^[0-9]{1,5}$/', $f['cantidad']) !== 1 || (int)$f['cantidad'] < 1) {
                    $errores[] = 'La cantidad debe ser un entero mayor a cero.';
                }
                if ($errores === []) {
                    $r = ConexionOracle::ejecutarSp(
                        'bike_owner.sp_insertar_orden',
                        [(int)$f['cliente_id'], (int)$f['tienda_id'], (int)$f['producto_id'], (int)$f['cantidad']],
                        ['p_orden_id' => 40, 'p_ok' => 40, 'p_mensaje' => 400]
                    );
                    if (spExitoso($r)) {
                        flash('ok', $r['p_mensaje']);
                        redirigir('ordenes.php?detalle=' . (int)$r['p_orden_id']);
                    }
                    $errores[] = $r['p_mensaje'] !== '' ? $r['p_mensaje'] : 'La operación no se pudo completar.';
                }
            } elseif ($accion === 'agregar_detalle') {
                if ($ordenPost === null) {
                    $errores[] = 'Orden no válida.';
                }
                if (!ctype_digit($f['producto_id'])) {
                    $errores[] = 'Seleccione un producto.';
                }
                if (preg_match('/^[0-9]{1,5}$/', $f['cantidad']) !== 1 || (int)$f['cantidad'] < 1) {
                    $errores[] = 'La cantidad debe ser un entero mayor a cero.';
                }
                if ($errores === []) {
                    $r = ConexionOracle::ejecutarSp(
                        'bike_owner.sp_agregar_detalle_orden',
                        [$ordenPost, (int)$f['producto_id'], (int)$f['cantidad']],
                        ['p_ok' => 40, 'p_mensaje' => 400]
                    );
                    if (spExitoso($r)) {
                        flash('ok', $r['p_mensaje']);
                        redirigir('ordenes.php?detalle=' . $ordenPost);
                    }
                    $errores[] = $r['p_mensaje'] !== '' ? $r['p_mensaje'] : 'La operación no se pudo completar.';
                    $detalleId = $ordenPost;
                }
            } elseif ($accion === 'cambiar_estado') {
                $nuevo = postStr('estado_orden');
                if ($ordenPost === null || !in_array($nuevo, ESTADOS_ORDEN, true)) {
                    $errores[] = 'Orden o estado no válido.';
                } else {
                    $r = ConexionOracle::ejecutarSp(
                        'bike_owner.sp_actualizar_orden',
                        [$ordenPost, $nuevo],
                        ['p_ok' => 40, 'p_mensaje' => 400]
                    );
                    if (spExitoso($r)) {
                        flash('ok', $r['p_mensaje']);
                        redirigir('ordenes.php?detalle=' . $ordenPost);
                    }
                    $errores[] = $r['p_mensaje'] !== '' ? $r['p_mensaje'] : 'La operación no se pudo completar.';
                    $detalleId = $ordenPost;
                }
            } else {
                $errores[] = 'Acción no reconocida.';
            }
        } catch (Throwable $e) {
            $errores[] = 'Error en operación PL/SQL: ' . $e->getMessage();
        }
    }
}

$ordenes = $clientes = $tiendas = $productos = $lineas = $facturas = [];
$orden = null;
try {
    $ordenes = ConexionOracle::ejecutarCursor('bike_owner.sp_listar_ordenes', [null]);
    if ($puedeEditar) {
        $clientes  = array_values(array_filter(
            ConexionOracle::ejecutarCursor('bike_owner.sp_listar_clientes', [null]),
            static fn(array $c): bool => ($c['nombre_estado'] ?? '') === 'ACTIVO'
        ));
        $tiendas   = ConexionOracle::ejecutarCursor('bike_owner.sp_listar_tiendas');
        $productos = array_values(array_filter(
            ConexionOracle::ejecutarCursor('bike_owner.sp_listar_productos', [null]),
            static fn(array $p): bool => ($p['nombre_estado'] ?? '') === 'ACTIVO' && $p['precio_actual'] !== null
        ));
    }
    if ($detalleId !== null) {
        $orden = ConexionOracle::ejecutarCursor('bike_owner.sp_listar_ordenes', [$detalleId])[0] ?? null;
        if ($orden === null) {
            $errores[] = 'No se encontró la orden #' . $detalleId . '.';
        } else {
            $lineas = ConexionOracle::ejecutarCursor('bike_owner.sp_listar_detalle_orden', [$detalleId]);
        }
    }
    try {
        $facturas = ConexionOracle::ejecutarCursor('bike_owner.pkg_ventas.sp_listar_facturas');
    } catch (Throwable $pkgErr) {
        $facturas = [];
    }
} catch (Throwable $e) {
    $errores[] = $e->getMessage();
}

$selectProducto = static function (array $productos, string $sel): void {
    echo '<option value="">— Seleccione —</option>';
    foreach ($productos as $p) {
        printf(
            '<option value="%d"%s>%s</option>',
            (int)$p['producto_id'],
            $sel === (string)$p['producto_id'] ? ' selected' : '',
            h($p['codigo_producto'] . ' — ' . $p['nombre_producto'] . ' (' . fmtMoneda($p['precio_actual']) . ')')
        );
    }
};

bikeHeader('Órdenes', 'ordenes');
bikeErrores($errores);
?>
<?php if ($orden !== null): ?>
<div class="section-card">
    <h2>Orden #<?= (int)$orden['orden_id'] ?>
        <span class="tag <?= $orden['estado_orden'] === 'CANCELADA' ? 'tag-mal' : ($orden['estado_orden'] === 'PENDIENTE' ? 'tag-aviso' : 'tag-ok') ?>"><?= h($orden['estado_orden']) ?></span></h2>
    <p class="nota">
        Cliente: <strong><?= h($orden['cliente']) ?></strong> · Tienda: <strong><?= h($orden['nombre_tienda']) ?></strong> ·
        Fecha: <strong><?= h($orden['fecha_orden']) ?></strong> · Total: <strong><?= h(fmtMoneda($orden['total'])) ?></strong>
    </p>
    <div class="tabla-scroll">
    <table>
        <thead><tr><th>Código</th><th>Producto</th><th class="num">Cantidad</th><th class="num">Precio</th><th class="num">Subtotal</th></tr></thead>
        <tbody>
        <?php if ($lineas === []): ?><tr><td colspan="5">La orden no tiene productos.</td></tr><?php endif; ?>
        <?php foreach ($lineas as $l): ?>
            <tr>
                <td><code><?= h($l['codigo_producto']) ?></code></td>
                <td><?= h($l['nombre_producto']) ?></td>
                <td class="num"><?= (int)$l['cantidad'] ?></td>
                <td class="num"><?= h(fmtMoneda($l['precio'])) ?></td>
                <td class="num"><?= h(fmtMoneda($l['subtotal'])) ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>

    <?php if ($puedeEditar && $orden['estado_orden'] === 'PENDIENTE'): ?>
        <h3>Agregar producto (<code>sp_agregar_detalle_orden</code>)</h3>
        <form method="POST" action="ordenes.php?detalle=<?= (int)$orden['orden_id'] ?>" autocomplete="off">
            <?= csrfCampo() ?>
            <input type="hidden" name="accion" value="agregar_detalle">
            <input type="hidden" name="orden_id" value="<?= (int)$orden['orden_id'] ?>">
            <div class="grid-form">
                <div class="campo"><label>Producto *</label>
                    <select name="producto_id" required><?php $selectProducto($productos, $f['producto_id']); ?></select></div>
                <div class="campo"><label>Cantidad *</label>
                    <input type="number" name="cantidad" min="1" max="99999" required value="<?= h($f['cantidad']) ?>"></div>
            </div>
            <div class="acciones"><button type="submit" class="btn-action">Agregar a la orden</button></div>
        </form>
    <?php endif; ?>

    <?php if ($puedeEditar && !in_array($orden['estado_orden'], ['FACTURADA', 'CANCELADA'], true)): ?>
        <h3>Cambiar estado (<code>sp_actualizar_orden</code>)</h3>
        <form method="POST" action="ordenes.php?detalle=<?= (int)$orden['orden_id'] ?>">
            <?= csrfCampo() ?>
            <input type="hidden" name="accion" value="cambiar_estado">
            <input type="hidden" name="orden_id" value="<?= (int)$orden['orden_id'] ?>">
            <div class="grid-form">
                <div class="campo"><label>Nuevo estado</label>
                    <select name="estado_orden">
                        <?php foreach (ESTADOS_ORDEN as $e): ?>
                            <option value="<?= h($e) ?>" <?= $orden['estado_orden'] === $e ? 'selected' : '' ?>><?= h($e) ?></option>
                        <?php endforeach; ?>
                    </select></div>
            </div>
            <div class="acciones">
                <button type="submit" class="btn-action">Actualizar estado</button>
                <a href="ordenes.php" class="btn-sec">Volver al listado</a>
            </div>
        </form>
    <?php else: ?>
        <div class="acciones"><a href="ordenes.php" class="btn-sec">Volver al listado</a></div>
    <?php endif; ?>
</div>
<?php endif; ?>

<?php if ($puedeEditar): ?>
<div class="section-card">
    <h2>Nueva orden (<code>sp_insertar_orden</code>)</h2>
    <form method="POST" action="ordenes.php" autocomplete="off">
        <?= csrfCampo() ?>
        <input type="hidden" name="accion" value="crear">
        <div class="grid-form">
            <div class="campo"><label>Cliente *</label>
                <select name="cliente_id" required>
                    <option value="">— Seleccione —</option>
                    <?php foreach ($clientes as $c): ?>
                        <option value="<?= (int)$c['cliente_id'] ?>" <?= $f['cliente_id'] === (string)$c['cliente_id'] ? 'selected' : '' ?>><?= h($c['nombre'] . ' ' . $c['apellido_paterno']) ?></option>
                    <?php endforeach; ?>
                </select></div>
            <div class="campo"><label>Tienda *</label>
                <select name="tienda_id" required>
                    <option value="">— Seleccione —</option>
                    <?php foreach ($tiendas as $t): ?>
                        <option value="<?= (int)$t['tienda_id'] ?>" <?= $f['tienda_id'] === (string)$t['tienda_id'] ? 'selected' : '' ?>><?= h($t['nombre_tienda']) ?></option>
                    <?php endforeach; ?>
                </select></div>
            <div class="campo"><label>Producto *</label>
                <select name="producto_id" required><?php $selectProducto($productos, $f['producto_id']); ?></select></div>
            <div class="campo"><label>Cantidad *</label>
                <input type="number" name="cantidad" min="1" max="99999" required value="<?= h($f['cantidad']) ?>"></div>
        </div>
        <div class="acciones"><button type="submit" class="btn-action">Crear orden</button></div>
    </form>
</div>
<?php else: ?>
    <div class="alert alert-ok">Su rol tiene acceso de solo lectura en este módulo.</div>
<?php endif; ?>

<div class="section-card">
    <h2>Listado de órdenes (Cursor: <code>sp_listar_ordenes</code>)</h2>
    <div class="tabla-scroll">
    <table>
        <thead>
            <tr><th>Orden</th><th>Fecha</th><th>Cliente</th><th>Tienda</th><th class="num">Líneas</th><th class="num">Total</th><th>Estado</th><th>Acción</th></tr>
        </thead>
        <tbody>
        <?php if ($ordenes === []): ?><tr><td colspan="8">No hay órdenes registradas.</td></tr><?php endif; ?>
        <?php foreach ($ordenes as $o): ?>
            <tr>
                <td>#<?= (int)$o['orden_id'] ?></td>
                <td><?= h($o['fecha_orden']) ?></td>
                <td><?= h($o['cliente']) ?></td>
                <td><?= h($o['nombre_tienda']) ?></td>
                <td class="num"><?= (int)$o['lineas'] ?></td>
                <td class="num"><?= h(fmtMoneda($o['total'])) ?></td>
                <td><span class="tag <?= $o['estado_orden'] === 'CANCELADA' ? 'tag-mal' : ($o['estado_orden'] === 'PENDIENTE' ? 'tag-aviso' : 'tag-ok') ?>"><?= h($o['estado_orden']) ?></span></td>
                <td><a class="btn-sec" href="ordenes.php?detalle=<?= (int)$o['orden_id'] ?>"><?= $puedeEditar ? 'Ver / Editar' : 'Ver' ?></a></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
</div>

<div class="section-card">
    <h2>Facturas generadas automáticamente (Paquete: <code>pkg_ventas.sp_listar_facturas</code>)</h2>
    <p class="nota">Se generan automáticamente por el trigger <code>trg_orden_facturada_genera_factura</code> cuando una orden cambia a estado <code>FACTURADA</code>.</p>
    <div class="tabla-scroll">
    <table>
        <thead>
            <tr><th>Factura #</th><th>Orden #</th><th>Cliente</th><th>Tienda</th><th>Fecha</th><th class="num">Total facturado</th></tr>
        </thead>
        <tbody>
        <?php if ($facturas === []): ?><tr><td colspan="6">Aún no se han generado facturas (facture una orden para ver el trigger en acción).</td></tr><?php endif; ?>
        <?php foreach ($facturas as $fac): ?>
            <tr>
                <td><strong>#<?= (int)$fac['factura_id'] ?></strong></td>
                <td>#<?= (int)$fac['orden_id'] ?></td>
                <td><?= h($fac['cliente']) ?></td>
                <td><?= h($fac['nombre_tienda']) ?></td>
                <td><?= h($fac['fecha_factura']) ?></td>
                <td class="num"><strong><?= h(fmtMoneda($fac['total_factura'])) ?></strong></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
</div>
<?php bikeFooter();
