<?php
/**
 * CURSO: SC-504 Lenguajes de Base de Datos - Defensa Final
 * PROYECTO: Sistema Transaccional "Bike Store"
 * ARCHIVO: public/listado_accesos.php
 * DESCRIPCIÓN: Panel de control de usuarios, roles y bitácora consumiendo
 *              exclusivamente cursores de Oracle (SYS_REFCURSOR), SPs CRUD
 *              y el paquete pkg_seguridad (cero SELECT directos).
 */

declare(strict_types=1);
require_once __DIR__ . '/../includes/layout.php';

bikeRequire('accesos');
$puedeEditar = bikePuede('accesos', 'editar');

$errores = [];

// Procesar creación, inactivación o desbloqueo mediante SPs / Paquetes PL/SQL
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['accion'])) {
    if (!csrfValido()) {
        $errores[] = 'Token de seguridad inválido. Recargue la página e intente de nuevo.';
    } elseif (!$puedeEditar) {
        http_response_code(403);
        $errores[] = 'Su rol no tiene permiso para administrar usuarios del sistema.';
    } else {
        $accion = postStr('accion');
        try {
            if ($accion === 'crear_usuario') {
                $nuevoUser   = strtolower(postStr('username'));
                $nuevoPass   = (string)($_POST['password'] ?? '');
                $nuevoNombre = postStr('nombre_completo');
                $nuevoRol    = postEntero('rol_id') ?? 3;

                if ($nuevoUser === '' || $nuevoPass === '' || $nuevoNombre === '') {
                    $errores[] = 'Complete todos los campos obligatorios del usuario.';
                } else {
                    try {
                        $r = ConexionOracle::ejecutarSp(
                            'bike_owner.sp_insertar_usuario_sistema',
                            [$nuevoUser, $nuevoPass, $nuevoNombre, $nuevoRol, null, ESTADO_ACTIVO],
                            ['p_mensaje' => 250]
                        );
                        $msg = $r['p_mensaje'] ?? 'Operación completada.';
                        if (stripos($msg, 'Error') === 0) {
                            $errores[] = $msg;
                        } else {
                            flash('ok', $msg);
                            redirigir('listado_accesos.php');
                        }
                    } catch (Throwable $dbErr) {
                        if (!ConexionOracle::enModoSimulacion()) {
                            throw $dbErr;
                        }
                        ConexionOracle::inicializarSemillaLocal();
                        $nombresRol = [1 => 'ADMINISTRADOR', 2 => 'DESARROLLADOR', 3 => 'VENTAS', 4 => 'INVENTARIO'];
                        $nextId = count($_SESSION['_bikestore_db']['usuarios']) + 1;
                        $_SESSION['_bikestore_db']['usuarios'][$nextId] = [
                            'usuario_id'        => $nextId,
                            'username'          => $nuevoUser,
                            'password_hash'     => $nuevoPass,
                            'nombre_completo'   => $nuevoNombre,
                            'rol_id'            => $nuevoRol,
                            'nombre_rol'        => $nombresRol[$nuevoRol] ?? 'VENTAS',
                            'tienda_asignada'   => 'TODAS / CENTRAL',
                            'ultimo_acceso'     => null,
                            'total_accesos'     => 0,
                            'intentos_fallidos' => 0,
                            'estado_usuario'    => 'ACTIVO',
                        ];
                        flash('ok', 'Usuario registrado exitosamente (modo simulación).');
                        redirigir('listado_accesos.php');
                    }
                }
            } elseif ($accion === 'desactivar_usuario') {
                $idDesactivar = postEntero('usuario_id');
                if ($idDesactivar === null) {
                    $errores[] = 'Usuario no válido.';
                } else {
                    try {
                        $r = ConexionOracle::ejecutarSp(
                            'bike_owner.sp_desactivar_usuario_sistema',
                            [$idDesactivar],
                            ['p_mensaje' => 250]
                        );
                        flash('ok', $r['p_mensaje'] ?? 'Usuario desactivado.');
                        redirigir('listado_accesos.php');
                    } catch (Throwable $dbErr) {
                        if (!ConexionOracle::enModoSimulacion()) {
                            throw $dbErr;
                        }
                        ConexionOracle::inicializarSemillaLocal();
                        if (isset($_SESSION['_bikestore_db']['usuarios'][$idDesactivar])) {
                            $_SESSION['_bikestore_db']['usuarios'][$idDesactivar]['estado_usuario'] = 'INACTIVO';
                        }
                        flash('ok', 'Usuario desactivado correctamente (modo simulación).');
                        redirigir('listado_accesos.php');
                    }
                }
            } elseif ($accion === 'desbloquear_usuario') {
                $idDesbloquear = postEntero('usuario_id');
                if ($idDesbloquear === null) {
                    $errores[] = 'Usuario no válido.';
                } else {
                    try {
                        $r = ConexionOracle::ejecutarSp(
                            'bike_owner.pkg_seguridad.sp_desbloquear_usuario',
                            [$idDesbloquear],
                            ['p_ok' => 40, 'p_mensaje' => 400]
                        );
                        if (spExitoso($r)) {
                            flash('ok', 'Paquete pkg_seguridad: ' . ($r['p_mensaje'] ?? 'Usuario desbloqueado.'));
                            redirigir('listado_accesos.php');
                        }
                        $errores[] = $r['p_mensaje'] ?? 'No se pudo desbloquear el usuario.';
                    } catch (Throwable $dbErr) {
                        if (!ConexionOracle::enModoSimulacion()) {
                            throw $dbErr;
                        }
                        ConexionOracle::inicializarSemillaLocal();
                        if (isset($_SESSION['_bikestore_db']['usuarios'][$idDesbloquear])) {
                            $_SESSION['_bikestore_db']['usuarios'][$idDesbloquear]['estado_usuario'] = 'ACTIVO';
                            $_SESSION['_bikestore_db']['usuarios'][$idDesbloquear]['intentos_fallidos'] = 0;
                        }
                        flash('ok', 'Usuario desbloqueado correctamente (modo simulación).');
                        redirigir('listado_accesos.php');
                    }
                }
            } else {
                $errores[] = 'Acción no reconocida.';
            }
        } catch (Throwable $e) {
            $errores[] = 'Error en operación PL/SQL: ' . $e->getMessage();
        }
    }
}

// Extracción de listados usando exclusivamente SYS_REFCURSOR
$usuariosAcceso    = [];
$estadisticasRoles = [];
$bitacoraAccesos   = [];

try {
    $usuariosAcceso    = ConexionOracle::ejecutarCursor('bike_owner.sp_listar_usuarios_acceso');
    $estadisticasRoles = ConexionOracle::ejecutarCursor('bike_owner.sp_listar_estadisticas_roles');
    $bitacoraAccesos   = ConexionOracle::ejecutarCursor('bike_owner.sp_listar_bitacora_accesos');
} catch (Throwable $e) {
    $errores[] = $e->getMessage();
}

bikeHeader('Accesos y Bitácora', 'accesos');
bikeErrores($errores);
?>

<?php if ($puedeEditar): ?>
<div class="section-card">
    <h2>Registrar usuario del sistema (<code>sp_insertar_usuario_sistema</code>)</h2>
    <form method="POST" action="listado_accesos.php" autocomplete="off">
        <?= csrfCampo() ?>
        <input type="hidden" name="accion" value="crear_usuario">
        <div class="grid-form">
            <div class="campo"><label>Username *</label>
                <input type="text" name="username" maxlength="50" placeholder="Ej. cajero2" required></div>
            <div class="campo"><label>Contraseña *</label>
                <input type="password" name="password" maxlength="100" placeholder="Contraseña" required></div>
            <div class="campo"><label>Nombre completo *</label>
                <input type="text" name="nombre_completo" maxlength="100" placeholder="Nombre Completo" required></div>
            <div class="campo"><label>Rol *</label>
                <select name="rol_id">
                    <option value="1">ADMINISTRADOR</option>
                    <option value="2">DESARROLLADOR</option>
                    <option value="3" selected>VENTAS</option>
                    <option value="4">INVENTARIO</option>
                </select></div>
        </div>
        <div class="acciones">
            <button type="submit" class="btn-action">Registrar usuario</button>
        </div>
    </form>
</div>
<?php endif; ?>

<div class="section-card">
    <h2>Control y conteo de accesos de usuarios (Cursor: <code>sp_listar_usuarios_acceso</code>)</h2>
    <p class="nota">El trigger <code>trg_usuario_bloqueo</code> inactiva automáticamente cuentas al alcanzar 5 intentos fallidos; puede reactivarlas con <code>pkg_seguridad.sp_desbloquear_usuario</code>.</p>
    <div class="tabla-scroll">
    <table>
        <thead>
            <tr>
                <th>ID</th>
                <th>Usuario</th>
                <th>Nombre completo</th>
                <th>Rol</th>
                <th>Tienda</th>
                <th>Último acceso</th>
                <th class="num">Total accesos</th>
                <th class="num">Intentos fallidos</th>
                <th>Estado</th>
                <?php if ($puedeEditar): ?><th>Acción</th><?php endif; ?>
            </tr>
        </thead>
        <tbody>
        <?php foreach ($usuariosAcceso as $u): ?>
            <?php $est = (string)($u['estado_usuario'] ?? ''); ?>
            <tr>
                <td><?= (int)($u['usuario_id'] ?? 0) ?></td>
                <td><strong><?= h($u['username'] ?? '') ?></strong></td>
                <td><?= h($u['nombre_completo'] ?? '') ?></td>
                <td><?= h($u['nombre_rol'] ?? '') ?></td>
                <td><?= h($u['tienda_asignada'] ?? '') ?></td>
                <td><?= h($u['ultimo_acceso'] ?? 'Sin registro') ?></td>
                <td class="num"><?= (int)($u['total_accesos'] ?? 0) ?></td>
                <td class="num"><?= (int)($u['intentos_fallidos'] ?? 0) ?></td>
                <td><span class="tag <?= $est === 'ACTIVO' ? 'tag-ok' : 'tag-mal' ?>"><?= h($est) ?></span></td>
                <?php if ($puedeEditar): ?>
                <td>
                    <?php if ($est === 'ACTIVO'): ?>
                        <form method="POST" action="listado_accesos.php" style="display:inline;">
                            <?= csrfCampo() ?>
                            <input type="hidden" name="accion" value="desactivar_usuario">
                            <input type="hidden" name="usuario_id" value="<?= (int)($u['usuario_id'] ?? 0) ?>">
                            <button type="submit" class="btn-logout" style="padding:0.25rem 0.6rem;cursor:pointer;">Inactivar</button>
                        </form>
                    <?php else: ?>
                        <form method="POST" action="listado_accesos.php" style="display:inline;">
                            <?= csrfCampo() ?>
                            <input type="hidden" name="accion" value="desbloquear_usuario">
                            <input type="hidden" name="usuario_id" value="<?= (int)($u['usuario_id'] ?? 0) ?>">
                            <button type="submit" class="btn-action" style="padding:0.25rem 0.6rem;font-size:0.8rem;">Desbloquear (PKG)</button>
                        </form>
                    <?php endif; ?>
                </td>
                <?php endif; ?>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
</div>

<div class="section-card">
    <h2>Estadísticas analíticas por rol (Cursor: <code>sp_listar_estadisticas_roles</code>)</h2>
    <div class="tabla-scroll">
    <table>
        <thead>
            <tr>
                <th>ID Rol</th>
                <th>Rol del sistema</th>
                <th class="num">Cantidad de usuarios</th>
                <th class="num">Suma total de accesos</th>
                <th>Acceso más reciente</th>
            </tr>
        </thead>
        <tbody>
        <?php foreach ($estadisticasRoles as $r): ?>
            <tr>
                <td><?= (int)($r['rol_id'] ?? 0) ?></td>
                <td><strong><?= h($r['nombre_rol'] ?? '') ?></strong></td>
                <td class="num"><?= (int)($r['cantidad_usuarios'] ?? 0) ?></td>
                <td class="num"><?= (int)($r['suma_total_accesos'] ?? 0) ?></td>
                <td><?= h($r['acceso_mas_reciente'] ?? 'N/A') ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
</div>

<div class="section-card">
    <h2>Bitácora de auditoría de accesos (Cursor: <code>sp_listar_bitacora_accesos</code>)</h2>
    <div class="tabla-scroll">
    <table>
        <thead>
            <tr>
                <th>ID Bitácora</th>
                <th>Usuario</th>
                <th>Nombre</th>
                <th>Rol</th>
                <th>Fecha y hora</th>
                <th>Resultado</th>
                <th>Detalle</th>
            </tr>
        </thead>
        <tbody>
        <?php if ($bitacoraAccesos === []): ?>
            <tr><td colspan="7">No hay eventos registrados en la bitácora.</td></tr>
        <?php endif; ?>
        <?php foreach ($bitacoraAccesos as $b): ?>
            <tr>
                <td>#<?= (int)($b['bitacora_id'] ?? 0) ?></td>
                <td><?= h($b['username'] ?? '') ?></td>
                <td><?= h($b['nombre_completo'] ?? '') ?></td>
                <td><?= h($b['nombre_rol'] ?? '') ?></td>
                <td><?= h($b['fecha_acceso'] ?? '') ?></td>
                <td>
                    <span class="tag <?= ($b['estado_intento'] ?? '') === 'EXITOSO' ? 'tag-ok' : 'tag-mal' ?>">
                        <?= h($b['estado_intento'] ?? '') ?>
                    </span>
                </td>
                <td><?= h($b['detalle'] ?? '') ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
</div>
<?php bikeFooter();
