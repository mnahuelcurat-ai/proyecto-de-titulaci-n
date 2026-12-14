<?php

require_once __DIR__ . '/historial_ui.php';

// Obtener y validar el filtro de estado del pago
$estado = $_GET['estado'] ?? '';

if (!in_array(
    $estado,
    ['', 'pendiente', 'aprobado', 'rechazado', 'reembolsado'],
    true
)) {
    $estado = '';
}

// Obtener y validar el filtro de fecha
$fecha = $_GET['fecha'] ?? '';

if (
    !is_string($fecha) ||
    !preg_match('/^\d{4}-\d{2}-\d{2}$/D', $fecha) ||
    !checkdate(
        (int) substr($fecha, 5, 2),
        (int) substr($fecha, 8, 2),
        (int) substr($fecha, 0, 4)
    )
) {
    $fecha = '';
}

// Obtener la página solicitada
$pagina = max(
    1,
    (int) filter_input(INPUT_GET, 'pagina', FILTER_VALIDATE_INT)
);

// Filtrar únicamente las compras del usuario autenticado
$where = ' WHERE id_usuario = ?';
$tipos = 'i';
$args = [$id_usuario];

// Incorporar el filtro de estado del pago
if ($estado !== '') {

    $where .= ' AND estado_pago = ?';
    $tipos .= 's';
    $args[] = $estado;
}

// Incorporar el filtro de fecha de compra
if ($fecha !== '') {

    $where .= ' AND DATE(fecha_compra) = ?';
    $tipos .= 's';
    $args[] = $fecha;
}

// Obtener la cantidad total de compras que coinciden con los filtros
$total = (int) filas_compra(
    'SELECT COUNT(*) AS n
     FROM compras' . $where,
    $tipos,
    ...$args
)[0]['n'];

// Calcular la paginación
$paginas = max(1, (int) ceil($total / 15));
$pagina = min($pagina, $paginas);

// Consultar las compras de la página actual
$rows = filas_compra(
    'SELECT *
     FROM compras' . $where . '
     ORDER BY id_compra DESC
     LIMIT ? OFFSET ?',
    $tipos . 'ii',
    ...array_merge($args, [15, ($pagina - 1) * 15])
);

historial_cabecera('Mis compras');

?>

<p class="hc-muted">
    Consulta tu historial y sigue el progreso de tus pedidos.
</p>

<!-- Filtros del historial de compras -->

<form class="hc-card hc-filtros" method="get">

    <label>

        Fecha de compra

        <input
            type="date"
            name="fecha"
            value="<?= e($fecha) ?>"
        >

    </label>

    <label>

        Estado del pago

        <select name="estado">

            <option value="">Todos</option>

            <?php foreach ([
                'pendiente',
                'aprobado',
                'rechazado',
                'reembolsado'
            ] as $op): ?>

                <option
                    value="<?= e($op) ?>"
                    <?= $estado === $op ? 'selected' : '' ?>
                >
                    <?= e(ucfirst($op)) ?>
                </option>

            <?php endforeach; ?>

        </select>

    </label>

    <button class="hc-btn">Filtrar</button>

    <a href="mis_compras.php">Limpiar</a>

</form>

<!-- Mensaje cuando no existen compras para mostrar -->

<?php if (!$rows): ?>

    <section class="hc-card hc-vacio">

        <h2>No hay compras para mostrar</h2>

        <p>Prueba otros filtros o explora nuestro catálogo.</p>

        <a class="hc-btn" href="../productos.php">
            Ver productos
        </a>

    </section>

<?php endif; ?>

<!-- Listado de compras del cliente -->

<?php foreach ($rows as $c): ?>

    <section class="hc-card">

        <div class="hc-row">

            <div>

                <h2>Compra #<?= (int) $c['id_compra'] ?></h2>

                <p class="hc-muted">
                    <?= e($c['fecha_compra']) ?> ·
                    Pago simulado: <?= e($c['estado_pago']) ?>
                </p>

            </div>

            <strong class="hc-total">
                <?= dinero($c['total']) ?>
            </strong>

        </div>

        <!-- Pedidos asociados a cada compra -->

        <?php foreach (
            pedidos_historial((int) $c['id_compra'], $id_usuario) as $p
        ): ?>

            <div class="hc-row hc-linea">

                <span>
                    <?= e($p['nombre']) ?> · Pedido #<?= (int) $p['id_pedido'] ?>
                </span>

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

        <?php endforeach; ?>

        <a
            class="hc-btn"
            href="detalle_compra.php?id=<?= (int) $c['id_compra'] ?>"
        >
            Ver detalle y seguimiento
        </a>

    </section>

<?php endforeach; ?>

<!-- Paginación del historial -->

<nav class="hc-row" aria-label="Paginación">

    <?php if ($pagina > 1): ?>

        <a href="?<?= e(http_build_query([
            'fecha' => $fecha,
            'estado' => $estado,
            'pagina' => $pagina - 1
        ])) ?>">
            Anterior
        </a>

    <?php endif; ?>

    <span>Página <?= $pagina ?> de <?= $paginas ?></span>

    <?php if ($pagina < $paginas): ?>

        <a href="?<?= e(http_build_query([
            'fecha' => $fecha,
            'estado' => $estado,
            'pagina' => $pagina + 1
        ])) ?>">
            Siguiente
        </a>

    <?php endif; ?>

</nav>

</main>

</body>

</html>