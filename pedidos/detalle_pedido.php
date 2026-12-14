<?php

require_once __DIR__ . '/seguridad.php';

// Obtener el identificador del pedido
$id = filter_input(
    INPUT_GET,
    'id',
    FILTER_VALIDATE_INT,
    ['options' => ['min_range' => 1]]
);

// Consultar los datos del pedido
$r = $id ? filas_pedido(
    'SELECT
        p.*,
        c.estado_pago,
        c.direccion_entrega,
        u.nombre AS cliente
    FROM pedidos p
    JOIN compras c
        ON c.id_compra = p.id_compra
    JOIN usuarios u
        ON u.id_usuario = c.id_usuario
    WHERE p.id_pedido = ?
        AND p.id_minimarket = ?',
    'ii',
    $id,
    $id_minimarket
) : [];

// Comprobar que el pedido exista
if (!$r) {
    http_response_code(404);
    exit('Pedido no encontrado.');
}

$p = $r[0];

// Definir las etapas de seguimiento
$pasos = [
    'pendiente',
    'aceptado',
    'en_preparacion',
    'listo'
];

// Incorporar la etapa de reparto según la modalidad de entrega
if ($p['modalidad_entrega'] !== 'retiro') {
    $pasos[] = 'en_reparto';
}

$pasos[] = 'entregado';

// Identificar la etapa actual del pedido
$actual = array_search($p['estado'], $pasos, true);

encabezado_pedido('Pedido #' . $id);

?>

<a class="ped-link" href="gestionar_pedidos.php">
    ← Volver a pedidos
</a>

<!-- Seguimiento e información del pedido -->
<section class="ped-card ped-detail">

    <div class="ped-row">

        <h2>Seguimiento</h2>

        <strong class="estado-<?= e($p['estado']) ?>">
            <?= e($estados[$p['estado']]) ?>
        </strong>

    </div>

    <!-- Etapas de seguimiento -->
    <?php if ($actual !== false): ?>

        <ol class="ped-progress">

            <?php foreach ($pasos as $i => $paso): ?>

                <li
                    class="<?= $i < $actual ? 'complete' : ($i === $actual ? 'current' : '') ?>"
                    <?= $i === $actual ? 'aria-current="step"' : '' ?>
                >
                    <span>
                        <?= $i < $actual ? '✓' : $i + 1 ?>
                    </span>

                    <?= e($estados[$paso]) ?>
                </li>

            <?php endforeach; ?>

        </ol>

    <?php else: ?>

        <p>Pedido cancelado.</p>

    <?php endif; ?>

    <!-- Información general -->
    <div class="ped-info">

        <div>
            <small>Cliente</small>
            <strong><?= e($p['cliente']) ?></strong>
        </div>

        <div>
            <small>Modalidad</small>
            <strong><?= e(modalidad_pedido($p)) ?></strong>
        </div>

        <div>
            <small>Pago</small>
            <strong><?= e($p['estado_pago']) ?></strong>
        </div>

        <div>
            <small>Fecha</small>
            <strong><?= e($p['fecha_creacion']) ?></strong>
        </div>

    </div>

    <!-- Dirección para pedidos con delivery -->
    <?php if ($p['modalidad_entrega'] === 'delivery'): ?>

        <p>Dirección: <?= e($p['direccion_entrega']) ?></p>

    <?php endif; ?>

</section>

<!-- Productos y montos del pedido -->
<section class="ped-card ped-detail">

    <h2>Productos del pedido</h2>

    <?php foreach (
        filas_pedido(
            'SELECT *
            FROM pedido_detalle
            WHERE id_pedido = ?
            ORDER BY id_detalle',
            'i',
            $id
        ) as $d
    ): ?>

        <div class="ped-row ped-item">

            <div>

                <strong>
                    <?= e($d['nombre_producto']) ?>
                </strong>

                <p class="ped-muted">
                    <?= (int) $d['cantidad'] ?> × <?= monto_pedido($d['precio_unitario']) ?>
                </p>

            </div>

            <strong>
                <?= monto_pedido($d['subtotal']) ?>
            </strong>

        </div>

    <?php endforeach; ?>

    <!-- Resumen de montos -->
    <div class="ped-row ped-item">

        <span>Subtotal</span>

        <strong>
            <?= monto_pedido($p['subtotal']) ?>
        </strong>

    </div>

    <div class="ped-row ped-item">

        <span>Envío</span>

        <strong>
            <?= monto_pedido($p['costo_delivery']) ?>
        </strong>

    </div>

    <div class="ped-row ped-item">

        <strong>Total</strong>

        <strong class="ped-total">
            <?= monto_pedido($p['subtotal'] + $p['costo_delivery']) ?>
        </strong>

    </div>

    <!-- Acciones disponibles según el estado del pedido -->
    <div class="ped-actions">

        <?php accion_pedido($p); ?>

    </div>

</section>

</main>
</div>
</body>
</html>