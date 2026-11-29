<?php
/**
 * CURSO: SC-504 Lenguajes de Base de Datos - Defensa Final
 * ARCHIVO: public/productos.php
 * DESCRIPCIÓN: Mantenimiento de Productos (Crear / Actualizar / Listar).
 *              Usa solo: sp_insertar_producto, sp_actualizar_producto, sp_listar_productos,
 *              sp_listar_marcas y sp_listar_categorias.
 */

declare(strict_types=1);
require_once __DIR__ . '/../includes/layout.php';

bikeRequire('productos');
$puedeEditar = bikePuede('productos', 'editar');

$errores = [];
$f = [
    'producto_id' => '', 'nombre_producto' => '', 'marca_id' => '', 'categoria_id' => '',
    'anyo_modelo' => (string)date('Y'), 'codigo_producto' => '', 'precio' => '',
    'id_estado' => (string)ESTADO_ACTIVO,
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrfValido()) {
        $errores[] = 'Token de seguridad inválido. Recargue la página e intente de nuevo.';
    } elseif (!$puedeEditar) {
        http_response_code(403);
        $errores[] = 'Su rol no tiene permiso para modificar productos.';
    } else {
        foreach (array_keys($f) as $campo) {
            $f[$campo] = postStr($campo);
        }
        $f['precio'] = str_replace(',', '.', $f['precio']);
        $accion = postStr('accion');

        if ($f['nombre_producto'] === '' || largo($f['nombre_producto']) > 200) {
            $errores[] = 'El nombre del producto es obligatorio (máx. 200 caracteres).';
        }
        if (!ctype_digit($f['marca_id'])) {
            $errores[] = 'Seleccione una marca.';
        }
        if (!ctype_digit($f['categoria_id'])) {
            $errores[] = 'Seleccione una categoría.';
        }
        if (preg_match('/^[0-9]{4}$/', $f['anyo_modelo']) !== 1 || (int)$f['anyo_modelo'] < 1900 || (int)$f['anyo_modelo'] > 2100) {
            $errores[] = 'El año del modelo debe estar entre 1900 y 2100.';
        }
        if ($f['codigo_producto'] === '' || largo($f['codigo_producto']) > 40) {
            $errores[] = 'El código del producto es obligatorio (máx. 40 caracteres).';
        }
        if (preg_match('/^[0-9]{1,8}(\.[0-9]{1,2})?$/', $f['precio']) !== 1) {
            $errores[] = 'El precio debe ser un número positivo con hasta 2 decimales (ej. 689000 o 45000.50).';
        }
        if ($accion === 'actualizar' && !ctype_digit($f['producto_id'])) {
            $errores[] = 'Producto no válido.';
        }
        if (!in_array($f['id_estado'], [(string)ESTADO_ACTIVO, (string)ESTADO_INACTIVO], true)) {
            $errores[] = 'Estado no válido.';
        }

        if ($errores === []) {
            try {
                $datos = [
                    $f['nombre_producto'], (int)$f['marca_id'], (int)$f['categoria_id'],
                    (int)$f['anyo_modelo'], $f['codigo_producto'], $f['precio'],
                ];

                if ($accion === 'crear') {
                    $r = ConexionOracle::ejecutarSp(
                        'bike_owner.sp_insertar_producto',
                        $datos,
                        ['p_producto_id' => 40, 'p_ok' => 40, 'p_mensaje' => 400]
                    );
                } elseif ($accion === 'actualizar') {
                    $r = ConexionOracle::ejecutarSp(
                        'bike_owner.sp_actualizar_producto',
                        array_merge([(int)$f['producto_id']], $datos, [(int)$f['id_estado']]),
                        ['p_ok' => 40, 'p_mensaje' => 400]
                    );
                } else {
                    throw new RuntimeException('Acción no reconocida.');
                }

                if (spExitoso($r)) {
                    flash('ok', $r['p_mensaje']);
                    redirigir('productos.php');
                }
                $errores[] = $r['p_mensaje'] !== '' ? $r['p_mensaje'] : 'La operación no se pudo completar.';
            } catch (Throwable $e) {
                $errores[] = 'Error en operación PL/SQL: ' . $e->getMessage();
            }
        }
    }
} elseif ($puedeEditar && ($editarId = getEntero('editar')) !== null) {
    try {
        $fila = ConexionOracle::ejecutarCursor('bike_owner.sp_listar_productos', [$editarId])[0] ?? null;
        if ($fila === null) {
            $errores[] = 'No se encontró el producto solicitado.';
        } else {
            $f = [
                'producto_id'     => (string)$fila['producto_id'],
                'nombre_producto' => (string)$fila['nombre_producto'],
                'marca_id'        => (string)$fila['marca_id'],
                'categoria_id'    => (string)$fila['categoria_id'],
                'anyo_modelo'     => (string)$fila['anyo_modelo'],
                'codigo_producto' => (string)$fila['codigo_producto'],
                'precio'          => (string)($fila['precio_actual'] ?? ''),
                'id_estado'       => (string)$fila['id_estado'],
            ];
        }
    } catch (Throwable $e) {
        $errores[] = $e->getMessage();
    }
}

$productos = $marcas = $categorias = [];
try {
    $productos = ConexionOracle::ejecutarCursor('bike_owner.sp_listar_productos', [null]);
    if ($puedeEditar) {
        $marcas     = ConexionOracle::ejecutarCursor('bike_owner.sp_listar_marcas');
        $categorias = ConexionOracle::ejecutarCursor('bike_owner.sp_listar_categorias');
    }
} catch (Throwable $e) {
    $errores[] = $e->getMessage();
}

$modoEdicion = $f['producto_id'] !== '';

bikeHeader('Productos', 'productos');
bikeErrores($errores);
?>
<?php if ($puedeEditar): ?>
<div class="section-card">
    <h2><?= $modoEdicion ? 'Actualizar producto #' . h($f['producto_id']) : 'Registrar producto' ?>
        (<code><?= $modoEdicion ? 'sp_actualizar_producto' : 'sp_insertar_producto' ?></code>)</h2>
    <form method="POST" action="productos.php" autocomplete="off">
        <?= csrfCampo() ?>
        <input type="hidden" name="accion" value="<?= $modoEdicion ? 'actualizar' : 'crear' ?>">
        <input type="hidden" name="producto_id" value="<?= h($f['producto_id']) ?>">
        <div class="grid-form">
            <div class="campo"><label>Nombre *</label>
                <input type="text" name="nombre_producto" maxlength="200" required value="<?= h($f['nombre_producto']) ?>"></div>
            <div class="campo"><label>Código *</label>
                <input type="text" name="codigo_producto" maxlength="40" required value="<?= h($f['codigo_producto']) ?>"></div>
            <div class="campo"><label>Marca *</label>
                <select name="marca_id" required>
                    <option value="">— Seleccione —</option>
                    <?php foreach ($marcas as $m): ?>
                        <option value="<?= (int)$m['marca_id'] ?>" <?= $f['marca_id'] === (string)$m['marca_id'] ? 'selected' : '' ?>><?= h($m['nombre_marca']) ?></option>
                    <?php endforeach; ?>
                </select></div>
            <div class="campo"><label>Categoría *</label>
                <select name="categoria_id" required>
                    <option value="">— Seleccione —</option>
                    <?php foreach ($categorias as $c): ?>
                        <option value="<?= (int)$c['categoria_id'] ?>" <?= $f['categoria_id'] === (string)$c['categoria_id'] ? 'selected' : '' ?>><?= h($c['nombre_categoria']) ?></option>
                    <?php endforeach; ?>
                </select></div>
            <div class="campo"><label>Año del modelo *</label>
                <input type="number" name="anyo_modelo" min="1900" max="2100" required value="<?= h($f['anyo_modelo']) ?>"></div>
            <div class="campo"><label>Precio de venta (₡) *</label>
                <input type="text" name="precio" inputmode="decimal" required value="<?= h($f['precio']) ?>"></div>
            <?php if ($modoEdicion): ?>
            <div class="campo"><label>Estado</label>
                <select name="id_estado">
                    <option value="<?= ESTADO_ACTIVO ?>" <?= $f['id_estado'] === (string)ESTADO_ACTIVO ? 'selected' : '' ?>>ACTIVO</option>
                    <option value="<?= ESTADO_INACTIVO ?>" <?= $f['id_estado'] === (string)ESTADO_INACTIVO ? 'selected' : '' ?>>INACTIVO</option>
                </select></div>
            <?php else: ?>
                <input type="hidden" name="id_estado" value="<?= ESTADO_ACTIVO ?>">
            <?php endif; ?>
        </div>
        <div class="acciones">
            <button type="submit" class="btn-action"><?= $modoEdicion ? 'Guardar cambios' : 'Registrar producto' ?></button>
            <?php if ($modoEdicion): ?><a href="productos.php" class="btn-sec">Cancelar</a><?php endif; ?>
        </div>
    </form>
</div>
<?php else: ?>
    <div class="alert alert-ok">Su rol tiene acceso de solo lectura en este módulo.</div>
<?php endif; ?>

<div class="section-card">
    <h2>Catálogo de productos (Cursor: <code>sp_listar_productos</code>)</h2>
    <div class="tabla-scroll">
    <table>
        <thead>
            <tr><th>ID</th><th>Código</th><th>Producto</th><th>Marca</th><th>Categoría</th><th>Año</th>
                <th class="num">Precio</th><th class="num">Stock total</th><th>Estado</th><?php if ($puedeEditar): ?><th>Acción</th><?php endif; ?></tr>
        </thead>
        <tbody>
        <?php if ($productos === []): ?>
            <tr><td colspan="10">No hay productos registrados.</td></tr>
        <?php endif; ?>
        <?php foreach ($productos as $p): ?>
            <tr>
                <td><?= (int)$p['producto_id'] ?></td>
                <td><code><?= h($p['codigo_producto']) ?></code></td>
                <td><strong><?= h($p['nombre_producto']) ?></strong></td>
                <td><?= h($p['nombre_marca']) ?></td>
                <td><?= h($p['nombre_categoria']) ?></td>
                <td><?= (int)$p['anyo_modelo'] ?></td>
                <td class="num"><?= $p['precio_actual'] !== null ? h(fmtMoneda($p['precio_actual'])) : '—' ?></td>
                <td class="num"><?= (int)$p['stock_total'] ?></td>
                <td><span class="tag <?= ($p['nombre_estado'] ?? '') === 'ACTIVO' ? 'tag-ok' : 'tag-mal' ?>"><?= h($p['nombre_estado']) ?></span></td>
                <?php if ($puedeEditar): ?>
                    <td><a class="btn-sec" href="productos.php?editar=<?= (int)$p['producto_id'] ?>">Editar</a></td>
                <?php endif; ?>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
</div>
<?php bikeFooter();
