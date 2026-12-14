<?php

require __DIR__ . '/usuarios_seguridad.php';

// La antigua ruta de edición ahora es una ficha de supervisión de solo lectura
$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$id || $_SERVER['REQUEST_METHOD'] !== 'GET') {
    header('Location: minimarkets_admin.php', true, 303);
    exit;
}

// Obtener la información del minimarket
$stmt = $conexion->prepare(
    'SELECT m.*, z.nombre AS zona
     FROM minimarkets m
     LEFT JOIN zona z ON z.id = m.id_zona
     WHERE m.id_minimarket = ?'
);

$stmt->bind_param('i', $id);
$stmt->execute();

$m = $stmt->get_result()->fetch_assoc();

$stmt->close();

if (!$m) {
    http_response_code(404);
    exit('Minimarket no encontrado.');
}

// Obtener el personal vinculado al minimarket
$stmt = $conexion->prepare(
    "SELECT nombre, rol, activo
     FROM usuarios
     WHERE id_minimarket = ?
     AND rol IN ('dueno', 'trabajador', 'repartidor')
     ORDER BY rol, nombre"
);

$stmt->bind_param('i', $id);
$stmt->execute();

$personal = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

$stmt->close();

// Obtener la cantidad de productos registrados y activos
$stmt = $conexion->prepare(
    "SELECT
        COUNT(*) AS total,
        COALESCE(SUM(actividad = 1), 0) AS activos
     FROM productos
     WHERE id_minimarket = ?"
);

$stmt->bind_param('i', $id);
$stmt->execute();

$productos = $stmt->get_result()->fetch_assoc();

$stmt->close();

// Obtener las estadísticas de pedidos y ventas
$stmt = $conexion->prepare(
    "SELECT
        COUNT(*) AS pedidos,
        COALESCE(
            SUM(p.estado NOT IN ('entregado', 'cancelado')), 0
        ) AS pendientes,
        COALESCE(
            SUM(
                CASE
                    WHEN c.estado_pago = 'aprobado'
                    AND p.estado <> 'cancelado'
                    THEN p.subtotal
                    ELSE 0
                END
            ), 0
        ) AS ventas
     FROM pedidos p
     JOIN compras c ON c.id_compra = p.id_compra
     WHERE p.id_minimarket = ?"
);

$stmt->bind_param('i', $id);
$stmt->execute();

$ventas = $stmt->get_result()->fetch_assoc();

$stmt->close();

// Cargar la cabecera del panel administrativo
$seccion_admin = 'minimarkets';

require __DIR__ . '/minimarkets_cabecera.php';

?>

<p>
    <a href="minimarkets_admin.php">← Volver a minimarkets</a>
</p>

<section class="panel-hero">

    <h1><?= e($m['nombre']) ?></h1>

    <p>
        Ficha comercial · <?= $m['actividad'] ? 'Activo' : 'Inactivo' ?>
    </p>

</section>

<!-- Estadísticas del minimarket -->

<div class="ua-stats">

    <?php foreach ([
        'Productos activos' => $productos['activos'],
        'Productos totales' => $productos['total'],
        'Pedidos' => $ventas['pedidos'],
        'Pedidos abiertos' => $ventas['pendientes'],
        'Ventas simuladas históricas' => '$' . number_format(
            (float) $ventas['ventas'], 0, ',', '.'
        )
    ] as $k => $v): ?>

        <div>
            <?= e($k) ?>
            <strong><?= e($v) ?></strong>
        </div>

    <?php endforeach; ?>

</div>

<div class="mm-grid">

    <!-- Información comercial -->

    <section class="mm-card">

        <h2>Información comercial</h2>

        <?php if ($m['imagen']): ?>

            <img
                class="mm-foto"
                src="../<?= e($m['imagen']) ?>"
                alt=""
            >

        <?php endif; ?>

        <dl>

            <?php foreach ([
                'Descripción' => $m['descripcion'],
                'Dirección' => $m['direccion'],
                'Zona' => $m['zona'],
                'Teléfono' => $m['telefono'],
                'Delivery' => $m['delivery_disponible']
                    ? 'Configurado'
                    : 'No disponible',
                'Costo delivery' => '$' . number_format(
                    (float) $m['costo_delivery'], 0, ',', '.'
                ),
                'Radio' => $m['radio_delivery'] . ' km',
                'Preparación' => $m['tiempo_preparacion'] . ' min',
                'Mínimo delivery' => '$' . number_format(
                    (float) $m['monto_minimo_delivery'], 0, ',', '.'
                )
            ] as $k => $v): ?>

                <dt><?= e($k) ?></dt>
                <dd><?= e($v ?? 'No registrado') ?></dd>

            <?php endforeach; ?>

        </dl>

    </section>

    <!-- Personal vinculado al minimarket -->

    <section class="mm-card">

        <h2>Personal vinculado</h2>

        <?php foreach ($personal as $u): ?>

            <p>
                <strong><?= e($u['nombre']) ?></strong>
                <br>

                <?= e($u['rol'] === 'dueno' ? 'Dueño' : ucfirst($u['rol'])) ?>
                · <?= $u['activo'] ? 'Activo' : 'Inactivo' ?>
            </p>

        <?php endforeach; ?>

        <?php if (!$personal): ?>

            <p>Sin personal vinculado.</p>

        <?php endif; ?>

    </section>

</div>

<!-- Administración del estado del minimarket -->

<section class="mm-card">

    <h2>Estado del comercio</h2>

    <p>
        Desactivar oculta el comercio y bloquea su operación.
        No elimina su historial.
        Debe finalizar primero todos los pedidos abiertos.
    </p>

    <form
        method="post"
        action="cambiar_estado_minimarket.php"
        onsubmit="return confirm('¿Confirmas el cambio de estado del comercio?');"
    >

        <input
            type="hidden"
            name="csrf_token"
            value="<?= e($_SESSION['csrf_token']) ?>"
        >

        <input
            type="hidden"
            name="id_minimarket"
            value="<?= $id ?>"
        >

        <button
            class="ua-btn"
            name="accion"
            value="<?= $m['actividad'] ? 'desactivar' : 'activar' ?>"
            <?= $m['actividad'] && $ventas['pendientes'] ? 'disabled' : '' ?>
        >
            <?= $m['actividad'] ? 'Desactivar' : 'Activar' ?>
        </button>

    </form>

</section>

</main>
</div>
</body>
</html>