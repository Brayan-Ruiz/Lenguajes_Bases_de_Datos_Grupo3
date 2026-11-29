<?php
/**
 * CURSO: SC-504 Lenguajes de Base de Datos - Defensa Final
 * PROYECTO: Sistema Transaccional "Bike Store"
 * ARCHIVO: includes/layout.php
 * DESCRIPCIÓN: Utilidades compartidas del Front-End: sesión, permisos por rol,
 *              token CSRF, mensajes flash y encabezado/pie de página.
 *              Ninguna función de este archivo ejecuta SQL.
 */

declare(strict_types=1);

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

require_once __DIR__ . '/../config/conexion.php';

const ESTADO_ACTIVO   = 1;
const ESTADO_INACTIVO = 2;

const ESTADOS_ORDEN = ['PENDIENTE', 'PROCESADA', 'FACTURADA', 'CANCELADA'];

/**
 * Permisos por módulo. 'ver' = puede entrar; 'editar' = puede crear/actualizar.
 * Coinciden con los roles de bike_roles_sistema y con los GRANT EXECUTE de 03_sp_crud_frontend.sql.
 */
const BIKE_MODULOS = [
    'clientes' => [
        'titulo' => 'Clientes', 'archivo' => 'clientes.php',
        'ver'    => ['ADMINISTRADOR', 'DESARROLLADOR', 'VENTAS'],
        'editar' => ['ADMINISTRADOR', 'DESARROLLADOR', 'VENTAS'],
    ],
    'productos' => [
        'titulo' => 'Productos', 'archivo' => 'productos.php',
        'ver'    => ['ADMINISTRADOR', 'DESARROLLADOR', 'VENTAS', 'INVENTARIO'],
        'editar' => ['ADMINISTRADOR', 'DESARROLLADOR', 'INVENTARIO'],
    ],
    'inventario' => [
        'titulo' => 'Inventario', 'archivo' => 'inventario.php',
        'ver'    => ['ADMINISTRADOR', 'DESARROLLADOR', 'VENTAS', 'INVENTARIO'],
        'editar' => ['ADMINISTRADOR', 'DESARROLLADOR', 'INVENTARIO'],
    ],
    'ordenes' => [
        'titulo' => 'Órdenes', 'archivo' => 'ordenes.php',
        'ver'    => ['ADMINISTRADOR', 'DESARROLLADOR', 'VENTAS'],
        'editar' => ['ADMINISTRADOR', 'DESARROLLADOR', 'VENTAS'],
    ],
    'accesos' => [
        'titulo' => 'Accesos y Bitácora', 'archivo' => 'listado_accesos.php',
        'ver'    => ['ADMINISTRADOR', 'DESARROLLADOR'],
        'editar' => ['ADMINISTRADOR', 'DESARROLLADOR'],
    ],
];

function h(mixed $valor): string
{
    return htmlspecialchars((string)($valor ?? ''), ENT_QUOTES, 'UTF-8');
}

function fmtMoneda(mixed $valor): string
{
    return '₡' . number_format((float)$valor, 2, '.', ',');
}

function redirigir(string $url): never
{
    header('Location: ' . $url);
    exit;
}

/* ---------------------------- Permisos ---------------------------- */

function bikePuede(string $modulo, string $nivel = 'ver'): bool
{
    $rol = (string)($_SESSION['nombre_rol'] ?? '');
    return in_array($rol, BIKE_MODULOS[$modulo][$nivel] ?? [], true);
}

/** Exige sesión iniciada y permiso sobre el módulo; si no, 403. */
function bikeRequire(string $modulo, string $nivel = 'ver'): void
{
    if (!isset($_SESSION['usuario_id'])) {
        redirigir('login.php');
    }
    if (!bikePuede($modulo, $nivel)) {
        http_response_code(403);
        bikeHeader('Acceso denegado', '');
        echo '<div class="alert alert-err"><strong>Acceso denegado:</strong> el rol <strong>'
            . h($_SESSION['nombre_rol'] ?? '') . '</strong> no tiene permiso para este módulo.</div>';
        bikeFooter();
        exit;
    }
}

/* ------------------------------ CSRF ------------------------------ */

function csrfToken(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return (string)$_SESSION['csrf'];
}

function csrfCampo(): string
{
    return '<input type="hidden" name="csrf" value="' . h(csrfToken()) . '">';
}

function csrfValido(): bool
{
    return hash_equals((string)($_SESSION['csrf'] ?? ''), (string)($_POST['csrf'] ?? ''));
}

/* --------------------------- Mensajes flash --------------------------- */

function flash(string $tipo, string $mensaje): void
{
    $_SESSION['flash'] = ['tipo' => $tipo, 'mensaje' => $mensaje];
}

function flashConsumir(): ?array
{
    $f = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    return is_array($f) ? $f : null;
}

/* --------------------------- Entradas POST --------------------------- */

function postStr(string $clave): string
{
    return trim((string)($_POST[$clave] ?? ''));
}

function postEntero(string $clave): ?int
{
    $v = postStr($clave);
    return ($v !== '' && ctype_digit($v)) ? (int)$v : null;
}

function getEntero(string $clave): ?int
{
    $v = (string)($_GET[$clave] ?? '');
    return ($v !== '' && ctype_digit($v)) ? (int)$v : null;
}

/** Largo en caracteres (UTF-8) sin depender de la extensión mbstring. */
function largo(string $texto): int
{
    return (int)preg_match_all('/./su', $texto);
}

/** Valida un nombre/apellido igual que los CHECK de bike_clientes (solo letras y espacios). */
function esNombreValido(string $texto, int $max = 60): bool
{
    return $texto !== '' && largo($texto) <= $max && preg_match('/^[\p{L}][\p{L} ]*$/u', $texto) === 1;
}

/** Interpreta el resultado estándar (p_ok / p_mensaje) de los procedimientos del CRUD. */
function spExitoso(array $r): bool
{
    return (int)($r['p_ok'] ?? 0) === 1;
}

/* ------------------------------ Plantilla ------------------------------ */

function bikeHeader(string $titulo, string $activo): void
{
    $flash = flashConsumir();
    ?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Bike Store | <?= h($titulo) ?></title>
    <link rel="stylesheet" href="assets/bikestore.css">
</head>
<body>
<div class="container">
    <header class="topbar">
        <div>
            <h1>Sistema Transaccional Bike Store</h1>
            <p class="user-meta">
                Sesión: <strong><?= h($_SESSION['nombre_completo'] ?? '') ?></strong>
                (Rol: <strong><?= h($_SESSION['nombre_rol'] ?? '') ?></strong>)
            </p>
        </div>
        <a href="logout.php" class="btn-logout">Cerrar Sesión</a>
    </header>

    <?php if (isset($_SESSION['usuario_id'])): ?>
    <nav class="menu">
        <a href="index.php" class="<?= $activo === 'inicio' ? 'activo' : '' ?>">Inicio</a>
        <?php foreach (BIKE_MODULOS as $clave => $m): ?>
            <?php if (bikePuede($clave, 'ver')): ?>
                <a href="<?= h($m['archivo']) ?>" class="<?= $activo === $clave ? 'activo' : '' ?>"><?= h($m['titulo']) ?></a>
            <?php endif; ?>
        <?php endforeach; ?>
    </nav>
    <?php endif; ?>

    <?php if ($flash !== null): ?>
        <div class="alert <?= $flash['tipo'] === 'ok' ? 'alert-ok' : 'alert-err' ?>"><?= h($flash['mensaje']) ?></div>
    <?php endif; ?>
<?php
}

function bikeFooter(): void
{
    ?>
</div>
</body>
</html>
<?php
}

/** Muestra una lista de errores de validación/SP dentro de la página. */
function bikeErrores(array $errores): void
{
    foreach ($errores as $e) {
        echo '<div class="alert alert-err">' . h($e) . '</div>';
    }
}
