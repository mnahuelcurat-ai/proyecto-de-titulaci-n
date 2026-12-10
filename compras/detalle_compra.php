<?php

require_once __DIR__ . '/comun.php';

// Obtener y validar el ID de la compra
$id = filter_input(
    INPUT_GET,
    'id',
    FILTER_VALIDATE_INT,
    ['options' => ['min_range' => 1]]
);

// Consultar la compra del usuario
$r = $id ? filas_compra(
    'SELECT * FROM compras
    WHERE id_compra = ?
    AND id_usuario = ?',
    'ii',
    $id,
    $id_usuario
) : [];

// Verificar que la compra exista
if (!$r) {

    http_response_code(404);

    exit('Compra no encontrada.');

}

$c = $r[0];

// Mostrar encabezado de la página
cabecera_compra('Compra #' . $id);

?>

<!-- INFORMACIÓN DE LA COMPRA -->

<p>
    Comprobante no tributario ·
    Pago simulado <?= e($c['estado_pago']) ?> ·
    <?= e($c['metodo_pago']) ?>
</p>

<p><?= e($c['fecha_compra']) ?></p>

<!-- PEDIDOS AGRUPADOS POR MINIMARKET -->

<?php foreach (filas_compra(
    'SELECT p.*, m.nombre
    FROM pedidos p
    JOIN minimarkets m ON m.id_minimarket = p.id_minimarket
    WHERE p.id_compra = ?
    ORDER BY p.id_pedido',
    'i',
    $id
) as $p): ?>

    <section>

        <h2>
            <?= e($p['nombre']) ?> —
            Pedido #<?= (int)$p['id_pedido'] ?>
        </h2>

        <p>Estado: <?= e($p['estado']) ?></p>

        <!-- Productos del pedido -->

        <?php foreach (filas_compra(
            'SELECT * FROM pedido_detalle
            WHERE id_pedido = ?
            ORDER BY id_detalle',
            'i',
            (int)$p['id_pedido']
        ) as $d): ?>

            <p>
                <?= e($d['nombre_producto']) ?>
                × <?= (int)$d['cantidad'] ?>
                · <?= dinero($d['precio_unitario']) ?> c/u
                — <?= dinero($d['subtotal']) ?>
            </p>

        <?php endforeach; ?>

        <!-- Información de entrega -->

        <p>
            Modalidad: <?= e($p['modalidad_entrega'] ?? 'No registrada') ?>
            · Envío: <?= dinero($p['costo_delivery']) ?>
        </p>

        <?php if ($p['modalidad_entrega'] === 'delivery'): ?>

            <p>
                Dirección: <?= e($c['direccion_entrega']) ?>
            </p>

        <?php endif; ?>

        <!-- Subtotal del minimarket -->

        <strong>
            Subtotal: <?= dinero($p['subtotal']) ?>
        </strong>

    </section>

<?php endforeach; ?>

<!-- RESUMEN FINAL DE LA COMPRA -->

<p>
    Productos: <?= dinero($c['subtotal_productos']) ?>
    · Envíos: <?= dinero($c['total_delivery']) ?>
</p>

<h2>Total: <?= dinero($c['total']) ?></h2>

<?php

pie_compra();