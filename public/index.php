<?php
/**
 * CURSO: SC-504 Lenguajes de Base de Datos - Defensa Final
 * ARCHIVO: public/index.php
 * DESCRIPCIÓN: Menú principal. Muestra solo los módulos permitidos para el rol de la sesión.
 */

declare(strict_types=1);
require_once __DIR__ . '/../includes/layout.php';

if (!isset($_SESSION['usuario_id'])) {
    redirigir('login.php');
}

$descripciones = [
    'clientes'   => 'Registrar, actualizar y listar clientes con correo y teléfono.',
    'productos'  => 'Catálogo de productos con marca, categoría y precio vigente.',
    'inventario' => 'Existencias por tienda. Se rebajan al vender (trigger).',
    'ordenes'    => 'Crear órdenes, agregar productos y cambiar su estado.',
    'accesos'    => 'Usuarios del sistema, estadísticas por rol y bitácora de accesos.',
];

bikeHeader('Inicio', 'inicio');
?>
<div class="section-card">
    <h2>Módulos disponibles para su rol</h2>
    <div class="tarjetas">
        <?php foreach (BIKE_MODULOS as $clave => $m): ?>
            <?php if (bikePuede($clave, 'ver')): ?>
                <a class="tarjeta" href="<?= h($m['archivo']) ?>">
                    <h3><?= h($m['titulo']) ?></h3>
                    <p><?= h($descripciones[$clave] ?? '') ?></p>
                    <?php if (!bikePuede($clave, 'editar')): ?>
                        <p><span class="tag tag-aviso">Solo lectura</span></p>
                    <?php endif; ?>
                </a>
            <?php endif; ?>
        <?php endforeach; ?>
    </div>
</div>
<?php bikeFooter();
