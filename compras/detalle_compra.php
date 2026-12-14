<?php

require_once __DIR__ . '/historial_ui.php';

// Obtener y validar el identificador de la compra
$id = filter_input(
    INPUT_GET,
    'id',
    FILTER_VALIDATE_INT,
    ['options' => ['min_range' => 1]]
);

// Consultar la compra y verificar que pertenezca al cliente
$r = $id ? filas_compra(
    'SELECT *
     FROM compras
     WHERE id_compra = ?
     AND id_usuario = ?',
    'ii',
    $id,
    $id_usuario
) : [];

if (!$r) {
    http_response_code(404);
    exit('Compra no encontrada.');
}

$c = $r[0];

// Obtener los pedidos asociados a la compra
$pedidos = pedidos_historial($id, $id_usuario);

// Calcular el importe de los reembolsos simulados
$reembolso = 0;

foreach ($pedidos as $pedido) {

    if ($pedido['estado'] === 'cancelado') {
        $reembolso += (int) $pedido['subtotal']
            + (int) $pedido['costo_delivery'];
    }
}

historial_cabecera('Compra #' . $id);

?>

<a href="mis_compras.php">← Volver a mis compras</a>

<p class="hc-muted">
    Comprobante no tributario ·
    Pago simulado <?= e($c['estado_pago']) ?> ·
    <?= e($c['metodo_pago']) ?> ·
    <?= e($c['fecha_compra']) ?>
</p>

<!-- Notificación de cancelación -->

<?php if (isset($_SESSION['mensaje_cancelacion'])): ?>

    <?php

    $mensaje = $_SESSION['mensaje_cancelacion'];

    unset($_SESSION['mensaje_cancelacion']);

    ?>

    <p
        role="status"
        class="hc-card"
        style="border-left:4px solid <?= $mensaje['ok'] ? '#15803D' : '#DC2626' ?>"
    >
        <?= e($mensaje['texto']) ?>
    </p>

<?php endif; ?>

<div class="hc-detalle" data-compra="<?= (int) $id ?>">

    <div>

        <!-- Seguimiento automático de los pedidos -->

        <p id="hc-conexion" role="status">
            Seguimiento automático cada 15 segundos
            mientras esta página esté visible.
        </p>

        <noscript>

            <p>
                Activa JavaScript o recarga la página
                para actualizar el seguimiento.
            </p>

        </noscript>

        <!-- Detalle de los pedidos por minimarket -->

        <?php foreach ($pedidos as $p): ?>

            <section
                class="hc-card"
                data-pedido="<?= (int) $p['id_pedido'] ?>"
            >

                <div class="hc-row">

                    <h2>
                        <?= e($p['nombre']) ?> · Pedido #<?= (int) $p['id_pedido'] ?>
                    </h2>

                    <span
                        class="hc-estado"
                        data-estado="<?= e($p['estado']) ?>"
                    >
                        <?= e(etiqueta_estado(
                            $p['estado'],
                            $p['modalidad_entrega']
                        )) ?>
                    </span>

                </div>

                <!-- Información de entrega -->

                <p class="hc-muted">
                    Modalidad:
                    <?= e([
                        'retiro' => 'Retiro en tienda',
                        'delivery' => 'Entrega a domicilio'
                    ][$p['modalidad_entrega'] ?? ''] ?? 'No registrada') ?>
                </p>

                <?php if ($p['modalidad_entrega'] === 'delivery'): ?>

                    <p>Dirección: <?= e($c['direccion_entrega']) ?></p>

                <?php endif; ?>

                <!-- Progreso del pedido -->

                <ol
                    class="hc-progreso"
                    <?= $p['estado'] === 'cancelado' ? 'hidden' : '' ?>
                >

                    <?php foreach (progreso_pedido($p) as $paso): ?>

                        <li
                            class="<?= e($paso['clase']) ?>"
                            <?= $paso['clase'] === 'actual' ? 'aria-current="step"' : '' ?>
                        >
                            <?= e($paso['texto']) ?>
                        </li>

                    <?php endforeach; ?>

                </ol>

                <p
                    class="hc-cancelado"
                    <?= $p['estado'] !== 'cancelado' ? 'hidden' : '' ?>
                >
                    Este pedido fue cancelado.
                </p>

                <!-- Productos asociados al pedido -->

                <h3>Productos</h3>

                <?php foreach (filas_compra(
                    'SELECT *
                     FROM pedido_detalle
                     WHERE id_pedido = ?
                     ORDER BY id_detalle',
                    'i',
                    (int) $p['id_pedido']
                ) as $d): ?>

                    <div class="hc-row hc-linea">

                        <span>

                            <?= e($d['nombre_producto']) ?> × <?= (int) $d['cantidad'] ?>

                            <small>
                                <?= dinero($d['precio_unitario']) ?> c/u
                            </small>

                        </span>

                        <strong><?= dinero($d['subtotal']) ?></strong>

                    </div>

                <?php endforeach; ?>

                <!-- Importes del pedido -->

                <div class="hc-row hc-linea">

                    <span>Subtotal productos</span>

                    <strong><?= dinero($p['subtotal']) ?></strong>

                </div>

                <div class="hc-row">

                    <span>Envío</span>

                    <strong><?= dinero($p['costo_delivery']) ?></strong>

                </div>

                <!-- Cancelación del pedido -->

                <?php if (
                    $c['estado_pago'] === 'aprobado' &&
                    in_array($p['estado'], ['pendiente', 'aceptado'], true)
                ): ?>

                    <form
                        method="post"
                        action="cancelar_pedido.php"
                        class="hc-cancelar"
                        data-cancelar
                    >

                        <input
                            type="hidden"
                            name="csrf"
                            value="<?= e($_SESSION['csrf_carrito']) ?>"
                        >

                        <input
                            type="hidden"
                            name="id_compra"
                            value="<?= (int) $id ?>"
                        >

                        <input
                            type="hidden"
                            name="id_pedido"
                            value="<?= (int) $p['id_pedido'] ?>"
                        >

                        <button type="submit" class="hc-btn">
                            Cancelar pedido
                        </button>

                        <small>
                            Reembolso simulado:
                            <?= dinero(
                                (int) $p['subtotal']
                                + (int) $p['costo_delivery']
                            ) ?>
                        </small>

                    </form>

                <?php endif; ?>

            </section>

        <?php endforeach; ?>

    </div>

    <!-- Resumen general de la compra -->

    <aside class="hc-card hc-resumen">

        <h2>Resumen de compra</h2>

        <div class="hc-row">

            <span>Productos</span>

            <strong><?= dinero($c['subtotal_productos']) ?></strong>

        </div>

        <div class="hc-row">

            <span>Envíos</span>

            <strong><?= dinero($c['total_delivery']) ?></strong>

        </div>

        <div class="hc-row hc-linea">

            <strong>Total original</strong>

            <strong class="hc-total"><?= dinero($c['total']) ?></strong>

        </div>

        <div class="hc-row hc-linea">

            <span>Reembolso simulado</span>

            <strong><?= dinero($reembolso) ?></strong>

        </div>

        <div class="hc-row">

            <strong>Total neto</strong>

            <strong>
                <?= dinero((int) $c['total'] - $reembolso) ?>
            </strong>

        </div>

        <p class="hc-muted">
            Los montos corresponden a la operación original.
            No constituyen un cobro real.
        </p>

    </aside>

</div>

<script defer src="../js/seguimiento-compras.js"></script>

</main>

</body>

</html>