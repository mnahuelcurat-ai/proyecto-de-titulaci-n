<?php

require __DIR__ . '/seguridad.php';

// Obtener el identificador del reparto
$id = (int) ($_GET['id'] ?? 0);

// Consultar la información del reparto asignado al usuario
$a = filas_r(
    "SELECT
        r.*,
        p.estado AS estado_pedido,
        c.direccion_entrega,
        u.nombre AS cliente
    FROM repartos r
    JOIN pedidos p
        ON p.id_pedido = r.id_pedido
    JOIN compras c
        ON c.id_compra = p.id_compra
    JOIN usuarios u
        ON u.id_usuario = c.id_usuario
    WHERE r.id_reparto = ?
        AND r.id_repartidor = ?
        AND p.id_minimarket = ?",
    'iii',
    $id,
    $uid,
    $local
)[0] ?? null;

// Comprobar que el reparto exista
if (!$a) {
    http_response_code(404);
    exit('Reparto no encontrado.');
}

// Consultar los productos asociados al pedido
$productos = filas_r(
    'SELECT
        nombre_producto,
        cantidad
    FROM pedido_detalle
    WHERE id_pedido = ?',
    'i',
    $a['id_pedido']
);

cab_r(
    'Pedido #' . $a['id_pedido'],
    'Información y progreso de tu entrega.'
);

?>

<p>
    <a class="rep-volver" href="mis_repartos.php">
        ← Volver a mis repartos
    </a>
</p>

<!-- Estado y progreso de la entrega -->
<section class="rep-card">

    <h2>Estado de la entrega</h2>

    <span class="rep-estado <?= e($a['estado']) ?>">
        <?= e(estado_r($a['estado'])) ?>
    </span>

    <?php if ($a['estado'] !== 'cancelado'): ?>

        <ol class="rep-progreso">

            <?php foreach ([
                'asignado' => ['Asignado', 'fecha_asignacion'],
                'en_reparto' => ['En camino', 'fecha_inicio'],
                'entregado' => ['Entregado', 'fecha_entrega']
            ] as $estado => $datos): ?>

                <li class="<?= $a[$datos[1]] ? 'completo' : '' ?>">

                    <strong><?= e($datos[0]) ?></strong>

                    <small>
                        <?= e($a[$datos[1]] ?? 'Pendiente') ?>
                    </small>

                </li>

            <?php endforeach; ?>

        </ol>

    <?php endif; ?>

</section>

<div class="rep-detalle">

    <!-- Información del cliente y dirección -->
    <section class="rep-card">

        <h2>Datos de entrega</h2>

        <dl>

            <dt>Cliente</dt>
            <dd><?= e($a['cliente']) ?></dd>

            <dt>Dirección</dt>
            <dd><?= e($a['direccion_entrega'] ?: 'No registrada') ?></dd>

        </dl>

    </section>

    <!-- Productos incluidos en el pedido -->
    <section class="rep-card">

        <h2>Productos del pedido</h2>

        <?php foreach ($productos as $d): ?>

            <div class="rep-fila">

                <span><?= e($d['nombre_producto']) ?></span>

                <strong>× <?= (int) $d['cantidad'] ?></strong>

            </div>

        <?php endforeach; ?>

    </section>

</div>

<!-- Acciones disponibles según el estado del reparto -->
<?php if (in_array($a['estado'], ['asignado', 'en_reparto'], true)): ?>

    <section class="rep-card">

        <h2>Siguiente paso</h2>

        <p>
            <?= $a['estado'] === 'asignado'
                ? 'Inicia el reparto cuando estés listo para salir.'
                : 'Confirma únicamente cuando hayas entregado el pedido al cliente.' ?>
        </p>

        <form
            method="post"
            action="actualizar_estado.php"
            data-confirmar="<?= $a['estado'] === 'asignado'
                ? '¿Iniciar este reparto?'
                : '¿Confirmar que el pedido fue entregado?' ?>"
        >

            <?php token_r(); ?>

            <input
                type="hidden"
                name="id"
                value="<?= $id ?>"
            >

            <input
                type="hidden"
                name="actual"
                value="<?= e($a['estado']) ?>"
            >

            <button>
                <?= $a['estado'] === 'asignado'
                    ? 'Iniciar reparto'
                    : 'Confirmar entrega' ?>
            </button>

        </form>

    </section>

<?php endif; ?>

<?php fin_r(); ?>