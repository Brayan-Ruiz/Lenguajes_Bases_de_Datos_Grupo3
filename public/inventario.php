<?php
/**
 * CURSO: SC-504 Lenguajes de Base de Datos - Defensa Final
 * ARCHIVO: public/inventario.php
 * DESCRIPCIÓN: Consulta y ajuste de existencias por tienda.
 *              Usa solo: sp_listar_inventario, sp_ajustar_inventario,
 *              sp_listar_tiendas y sp_listar_productos.
 */

declare(strict_types=1);
require_once __DIR__ . '/../includes/layout.php';

bikeRequire('inventario');
$puedeEditar = bikePuede('inventario', 'editar');

$errores = [];
$f = ['tienda_id' => (string)(getEntero('tienda') ?? ''), 'producto_id' => (string)(getEntero('producto') ?? ''), 'cantidad' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrfValido()) {
        $errores[] = 'Token de seguridad inválido. Recargue la página e intente de nuevo.';
    } elseif (!$puedeEditar) {
        http_response_code(403);
        $errores[] = 'Su rol no tiene permiso para ajustar el inventario.';
    } else {
        foreach (array_keys($f) as $campo) {
            $f[$campo] = postStr($campo);
        }
        if (!ctype_digit($f['tienda_id'])) {
            $errores[] = 'Seleccione una tienda.';
        }
        if (!ctype_digit($f['producto_id'])) {
            $errores[] = 'Seleccione un producto.';
        }
        if (preg_match('/^[0-9]{1,6}$/', $f['cantidad']) !== 1) {
            $errores[] = 'La cantidad debe ser un entero entre 0 y 999999.';
        }

        if ($errores === []) {
            try {
                $r = ConexionOracle::ejecutarSp(
                    'bike_owner.sp_ajustar_inventario',
                    [(int)$f['tienda_id'], (int)$f['producto_id'], (int)$f['cantidad']],
                    ['p_ok' => 40, 'p_mensaje' => 400]
                );
                if (spExitoso($r)) {
                    flash('ok', $r['p_mensaje']);
                    redirigir('inventario.php');
                }
                $errores[] = $r['p_mensaje'] !== '' ? $r['p_mensaje'] : 'La operación no se pudo completar.';
            } catch (Throwable $e) {
                $errores[] = 'Error en operación PL/SQL: ' . $e->getMessage();
            }
        }
    }
}

$inventario = $tiendas = $productos = $bajoStock = $auditoriaPrecios = [];
try {
    $inventario = ConexionOracle::ejecutarCursor('bike_owner.sp_listar_inventario');
    if ($puedeEditar) {
        $tiendas   = ConexionOracle::ejecutarCursor('bike_owner.sp_listar_tiendas');
        $productos = ConexionOracle::ejecutarCursor('bike_owner.sp_listar_productos', [null]);
    }
    try {
        $bajoStock        = ConexionOracle::ejecutarCursor('bike_owner.pkg_inventario.sp_productos_bajo_stock', [5]);
        $auditoriaPrecios = ConexionOracle::ejecutarCursor('bike_owner.pkg_inventario.sp_listar_auditoria_precios', [null]);
    } catch (Throwable $pkgErr) {
        $bajoStock = [];
        $auditoriaPrecios = [];
    }
} catch (Throwable $e) {
    $errores[] = $e->getMessage();
}

bikeHeader('Inventario', 'inventario');
bikeErrores($errores);
?>
<?php if ($puedeEditar): ?>
<div class="section-card">
    <h2>Ajustar existencias (<code>sp_ajustar_inventario</code>)</h2>
    <p class="nota">Fija la cantidad disponible de un producto en una tienda. Si el registro no existe, se crea.</p>
    <form method="POST" action="inventario.php" autocomplete="off">
        <?= csrfCampo() ?>
        <div class="grid-form">
            <div class="campo"><label>Tienda *</label>
                <select name="tienda_id" required>
                    <option value="">— Seleccione —</option>
                    <?php foreach ($tiendas as $t): ?>
                        <option value="<?= (int)$t['tienda_id'] ?>" <?= $f['tienda_id'] === (string)$t['tienda_id'] ? 'selected' : '' ?>><?= h($t['nombre_tienda']) ?></option>
                    <?php endforeach; ?>
                </select></div>
            <div class="campo"><label>Producto *</label>
                <select name="producto_id" required>
                    <option value="">— Seleccione —</option>
                    <?php foreach ($productos as $p): ?>
                        <option value="<?= (int)$p['producto_id'] ?>" <?= $f['producto_id'] === (string)$p['producto_id'] ? 'selected' : '' ?>><?= h($p['codigo_producto'] . ' — ' . $p['nombre_producto']) ?></option>
                    <?php endforeach; ?>
                </select></div>
            <div class="campo"><label>Nueva cantidad disponible *</label>
                <input type="number" name="cantidad" min="0" max="999999" required value="<?= h($f['cantidad']) ?>"></div>
        </div>
        <div class="acciones"><button type="submit" class="btn-action">Guardar existencias</button></div>
    </form>
</div>
<?php else: ?>
    <div class="alert alert-ok">Su rol tiene acceso de solo lectura en este módulo.</div>
<?php endif; ?>

<div class="section-card">
    <h2>Existencias por tienda (Cursor: <code>sp_listar_inventario</code>)</h2>
    <div class="tabla-scroll">
    <table>
        <thead>
            <tr><th>Tienda</th><th>Código</th><th>Producto</th><th class="num">Disponible</th><th>Estado</th><?php if ($puedeEditar): ?><th>Acción</th><?php endif; ?></tr>
        </thead>
        <tbody>
        <?php if ($inventario === []): ?>
            <tr><td colspan="6">No hay existencias registradas.</td></tr>
        <?php endif; ?>
        <?php foreach ($inventario as $i): ?>
            <?php $cant = (int)$i['cantidad_disponible']; ?>
            <tr>
                <td><?= h($i['nombre_tienda']) ?></td>
                <td><code><?= h($i['codigo_producto']) ?></code></td>
                <td><strong><?= h($i['nombre_producto']) ?></strong></td>
                <td class="num"><span class="tag <?= $cant === 0 ? 'tag-mal' : ($cant <= 5 ? 'tag-aviso' : 'tag-ok') ?>"><?= $cant ?></span></td>
                <td><?= h($i['nombre_estado']) ?></td>
                <?php if ($puedeEditar): ?>
                    <td><a class="btn-sec" href="inventario.php?tienda=<?= (int)$i['tienda_id'] ?>&amp;producto=<?= (int)$i['producto_id'] ?>">Ajustar</a></td>
                <?php endif; ?>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
</div>

<div class="section-card">
    <h2>Alertas de bajo stock (&le; 5 unidades) (Paquete: <code>pkg_inventario.sp_productos_bajo_stock</code>)</h2>
    <div class="tabla-scroll">
    <table>
        <thead>
            <tr><th>Tienda</th><th>Código</th><th>Producto</th><th class="num">Disponible</th></tr>
        </thead>
        <tbody>
        <?php if ($bajoStock === []): ?>
            <tr><td colspan="4">Todos los productos tienen stock por encima del mínimo (5 unidades).</td></tr>
        <?php endif; ?>
        <?php foreach ($bajoStock as $bs): ?>
            <tr>
                <td><?= h($bs['nombre_tienda']) ?></td>
                <td><code><?= h($bs['codigo_producto']) ?></code></td>
                <td><strong><?= h($bs['nombre_producto']) ?></strong></td>
                <td class="num"><span class="tag tag-mal"><?= (int)$bs['cantidad_disponible'] ?></span></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
</div>

<div class="section-card">
    <h2>Auditoría automática de precios (Paquete: <code>pkg_inventario.sp_listar_auditoria_precios</code>)</h2>
    <p class="nota">Alimentada por el trigger <code>trg_auditoria_precio</code> cada vez que se crea o actualiza el precio de un producto.</p>
    <div class="tabla-scroll">
    <table>
        <thead>
            <tr><th>ID</th><th>Producto</th><th class="num">Precio</th><th>Acción</th><th>Vigencia inicio</th><th>Vigencia fin</th><th>Usuario BD</th><th>Fecha registro</th></tr>
        </thead>
        <tbody>
        <?php if ($auditoriaPrecios === []): ?>
            <tr><td colspan="8">No hay cambios de precio auditados aún (actualice un precio en Productos para ver el trigger).</td></tr>
        <?php endif; ?>
        <?php foreach ($auditoriaPrecios as $ap): ?>
            <tr>
                <td>#<?= (int)$ap['auditoria_id'] ?></td>
                <td><strong><?= h($ap['nombre_producto']) ?></strong></td>
                <td class="num"><?= h(fmtMoneda($ap['precio'])) ?></td>
                <td><span class="tag <?= ($ap['accion'] ?? '') === 'ALTA' ? 'tag-ok' : 'tag-aviso' ?>"><?= h($ap['accion']) ?></span></td>
                <td><?= h($ap['fecha_inicio'] ?? '—') ?></td>
                <td><?= h($ap['fecha_fin'] ?? 'Vigente') ?></td>
                <td><code><?= h($ap['usuario_bd'] ?? '') ?></code></td>
                <td><?= h($ap['fecha_registro'] ?? '') ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
</div>
<?php bikeFooter();
