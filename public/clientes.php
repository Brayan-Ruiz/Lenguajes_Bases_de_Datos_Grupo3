<?php
/**
 * CURSO: SC-504 Lenguajes de Base de Datos - Defensa Final
 * ARCHIVO: public/clientes.php
 * DESCRIPCIÓN: Mantenimiento de Clientes (Crear / Actualizar / Listar).
 *              Usa solo: sp_insertar_cliente, sp_actualizar_cliente, sp_listar_clientes.
 */

declare(strict_types=1);
require_once __DIR__ . '/../includes/layout.php';

bikeRequire('clientes');
$puedeEditar = bikePuede('clientes', 'editar');

$errores = [];
$f = [
    'cliente_id' => '', 'nombre' => '', 'apellido_paterno' => '', 'apellido_materno' => '',
    'correo' => '', 'telefono' => '', 'id_estado' => (string)ESTADO_ACTIVO,
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrfValido()) {
        $errores[] = 'Token de seguridad inválido. Recargue la página e intente de nuevo.';
    } elseif (!$puedeEditar) {
        http_response_code(403);
        $errores[] = 'Su rol no tiene permiso para modificar clientes.';
    } else {
        foreach (array_keys($f) as $campo) {
            $f[$campo] = postStr($campo);
        }
        $accion = postStr('accion');

        if (!esNombreValido($f['nombre'])) {
            $errores[] = 'El nombre es obligatorio y solo puede contener letras y espacios (máx. 60).';
        }
        if (!esNombreValido($f['apellido_paterno'])) {
            $errores[] = 'El apellido paterno es obligatorio y solo puede contener letras y espacios (máx. 60).';
        }
        if ($f['apellido_materno'] !== '' && !esNombreValido($f['apellido_materno'])) {
            $errores[] = 'El apellido materno solo puede contener letras y espacios (máx. 60).';
        }
        if ($f['correo'] !== '' && (largo($f['correo']) > 150 || !filter_var($f['correo'], FILTER_VALIDATE_EMAIL))) {
            $errores[] = 'El correo electrónico no tiene un formato válido.';
        }
        if ($f['telefono'] !== '' && preg_match('/^[0-9]{8}$/', $f['telefono']) !== 1) {
            $errores[] = 'El teléfono debe tener exactamente 8 dígitos.';
        }
        if ($accion === 'actualizar' && !ctype_digit($f['cliente_id'])) {
            $errores[] = 'Cliente no válido.';
        }
        if (!in_array($f['id_estado'], [(string)ESTADO_ACTIVO, (string)ESTADO_INACTIVO], true)) {
            $errores[] = 'Estado no válido.';
        }

        if ($errores === []) {
            try {
                $entradas = [
                    $f['nombre'], $f['apellido_paterno'],
                    $f['apellido_materno'] !== '' ? $f['apellido_materno'] : null,
                    $f['correo'] !== '' ? $f['correo'] : null,
                    $f['telefono'] !== '' ? $f['telefono'] : null,
                ];

                if ($accion === 'crear') {
                    $r = ConexionOracle::ejecutarSp(
                        'bike_owner.sp_insertar_cliente',
                        $entradas,
                        ['p_cliente_id' => 40, 'p_ok' => 40, 'p_mensaje' => 400]
                    );
                } elseif ($accion === 'actualizar') {
                    $r = ConexionOracle::ejecutarSp(
                        'bike_owner.sp_actualizar_cliente',
                        array_merge([(int)$f['cliente_id']], $entradas, [(int)$f['id_estado']]),
                        ['p_ok' => 40, 'p_mensaje' => 400]
                    );
                } else {
                    throw new RuntimeException('Acción no reconocida.');
                }

                if (spExitoso($r)) {
                    flash('ok', $r['p_mensaje']);
                    redirigir('clientes.php');
                }
                $errores[] = $r['p_mensaje'] !== '' ? $r['p_mensaje'] : 'La operación no se pudo completar.';
            } catch (Throwable $e) {
                $errores[] = 'Error en operación PL/SQL: ' . $e->getMessage();
            }
        }
    }
} elseif ($puedeEditar && ($editarId = getEntero('editar')) !== null) {
    try {
        $fila = ConexionOracle::ejecutarCursor('bike_owner.sp_listar_clientes', [$editarId])[0] ?? null;
        if ($fila === null) {
            $errores[] = 'No se encontró el cliente solicitado.';
        } else {
            $f = [
                'cliente_id'       => (string)$fila['cliente_id'],
                'nombre'           => (string)$fila['nombre'],
                'apellido_paterno' => (string)$fila['apellido_paterno'],
                'apellido_materno' => (string)($fila['apellido_materno'] ?? ''),
                'correo'           => (string)($fila['correo'] ?? ''),
                'telefono'         => (string)($fila['telefono'] ?? ''),
                'id_estado'        => (string)$fila['id_estado'],
            ];
        }
    } catch (Throwable $e) {
        $errores[] = $e->getMessage();
    }
}

$clientes = [];
try {
    $clientes = ConexionOracle::ejecutarCursor('bike_owner.sp_listar_clientes', [null]);
} catch (Throwable $e) {
    $errores[] = $e->getMessage();
}

$modoEdicion = $f['cliente_id'] !== '';

bikeHeader('Clientes', 'clientes');
bikeErrores($errores);
?>
<?php if ($puedeEditar): ?>
<div class="section-card">
    <h2><?= $modoEdicion ? 'Actualizar cliente #' . h($f['cliente_id']) : 'Registrar cliente' ?>
        (<code><?= $modoEdicion ? 'sp_actualizar_cliente' : 'sp_insertar_cliente' ?></code>)</h2>
    <form method="POST" action="clientes.php" autocomplete="off">
        <?= csrfCampo() ?>
        <input type="hidden" name="accion" value="<?= $modoEdicion ? 'actualizar' : 'crear' ?>">
        <input type="hidden" name="cliente_id" value="<?= h($f['cliente_id']) ?>">
        <div class="grid-form">
            <div class="campo"><label>Nombre *</label>
                <input type="text" name="nombre" maxlength="60" required value="<?= h($f['nombre']) ?>"></div>
            <div class="campo"><label>Apellido paterno *</label>
                <input type="text" name="apellido_paterno" maxlength="60" required value="<?= h($f['apellido_paterno']) ?>"></div>
            <div class="campo"><label>Apellido materno</label>
                <input type="text" name="apellido_materno" maxlength="60" value="<?= h($f['apellido_materno']) ?>"></div>
            <div class="campo"><label>Correo electrónico</label>
                <input type="email" name="correo" maxlength="150" value="<?= h($f['correo']) ?>"></div>
            <div class="campo"><label>Teléfono (8 dígitos)</label>
                <input type="text" name="telefono" maxlength="8" pattern="[0-9]{8}" value="<?= h($f['telefono']) ?>"></div>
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
            <button type="submit" class="btn-action"><?= $modoEdicion ? 'Guardar cambios' : 'Registrar cliente' ?></button>
            <?php if ($modoEdicion): ?><a href="clientes.php" class="btn-sec">Cancelar</a><?php endif; ?>
        </div>
    </form>
</div>
<?php else: ?>
    <div class="alert alert-ok">Su rol tiene acceso de solo lectura en este módulo.</div>
<?php endif; ?>

<div class="section-card">
    <h2>Listado de clientes (Cursor: <code>sp_listar_clientes</code>)</h2>
    <div class="tabla-scroll">
    <table>
        <thead>
            <tr><th>ID</th><th>Nombre completo</th><th>Correo</th><th>Teléfono</th><th>Estado</th><?php if ($puedeEditar): ?><th>Acción</th><?php endif; ?></tr>
        </thead>
        <tbody>
        <?php if ($clientes === []): ?>
            <tr><td colspan="6">No hay clientes registrados.</td></tr>
        <?php endif; ?>
        <?php foreach ($clientes as $c): ?>
            <tr>
                <td><?= (int)$c['cliente_id'] ?></td>
                <td><strong><?= h(trim($c['nombre'] . ' ' . $c['apellido_paterno'] . ' ' . ($c['apellido_materno'] ?? ''))) ?></strong></td>
                <td><?= h($c['correo'] ?? '—') ?></td>
                <td><?= h($c['telefono'] ?? '—') ?></td>
                <td><span class="tag <?= ($c['nombre_estado'] ?? '') === 'ACTIVO' ? 'tag-ok' : 'tag-mal' ?>"><?= h($c['nombre_estado'] ?? '') ?></span></td>
                <?php if ($puedeEditar): ?>
                    <td><a class="btn-sec" href="clientes.php?editar=<?= (int)$c['cliente_id'] ?>">Editar</a></td>
                <?php endif; ?>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
</div>
<?php bikeFooter();
