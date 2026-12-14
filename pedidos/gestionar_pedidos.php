<?php

require_once __DIR__ . '/seguridad.php';

// Consultar los pedidos del minimarket
$pedidos = filas_pedido(
    'SELECT
        p.*,
        c.estado_pago,
        u.nombre AS cliente
    FROM pedidos p
    JOIN compras c
        ON c.id_compra = p.id_compra
    JOIN usuarios u
        ON u.id_usuario = c.id_usuario
    WHERE p.id_minimarket = ?
    ORDER BY p.id_pedido DESC',
    'i',
    $id_minimarket
);

// Obtener el nombre del minimarket
$local = filas_pedido(
    'SELECT nombre
    FROM minimarkets
    WHERE id_minimarket = ?',
    'i',
    $id_minimarket
);

// Obtener los filtros de búsqueda
$estado = is_string($_GET['estado'] ?? null) && isset($estados[$_GET['estado']])
    ? $_GET['estado']
    : '';

$buscar = is_string($_GET['buscar'] ?? null)
    ? trim($_GET['buscar'])
    : '';

// Inicializar los contadores y resultados
$conteos = array_fill_keys(array_keys($estados), 0);
$filtrados = [];

// Contabilizar y filtrar los pedidos
foreach ($pedidos as $p) {

    $conteos[$p['estado']]++;

    if (
        ($estado === '' || $estado === $p['estado']) &&
        (
            $buscar === '' ||
            mb_stripos($p['cliente'] ?? '', $buscar) !== false ||
            strpos((string) $p['id_pedido'], ltrim($buscar, '#')) !== false
        )
    ) {
        $filtrados[] = $p;
    }
}

// Calcular la paginación
$total = count($filtrados);
$paginas = max(1, (int) ceil($total / 15));

$pagina = min(
    $paginas,
    max(1, (int) filter_input(INPUT_GET, 'pagina', FILTER_VALIDATE_INT))
);

encabezado_pedido('Gestión de pedidos');

?>

<p class="ped-muted">
    <?= e($local[0]['nombre'] ?? 'Mi minimarket') ?> · Organiza y supervisa tus pedidos.
</p>

<!-- Indicadores de pedidos por estado -->
<div class="ped-stats">

    <?php foreach ($estados as $k => $v): ?>

        <a
            class="ped-card"
            href="?<?= e(http_build_query([
                'estado' => $k,
                'buscar' => $buscar
            ])) ?>"
        >
            <span><?= e($v) ?></span>

            <strong class="estado-<?= e($k) ?>">
                <?= $conteos[$k] ?>
            </strong>
        </a>

    <?php endforeach; ?>

</div>

<section class="ped-card">

    <!-- Formulario de búsqueda -->
    <form class="ped-search" method="get">

        <input type="hidden" name="estado" value="<?= e($estado) ?>">

        <label>
            Buscar pedido o cliente

            <input
                name="buscar"
                value="<?= e($buscar) ?>"
                placeholder="Número o nombre"
            >
        </label>

        <button>Buscar</button>

        <a class="ped-link" href="gestionar_pedidos.php">
            Limpiar
        </a>

    </form>

    <!-- Filtros por estado -->
    <nav class="ped-tabs" aria-label="Estados de pedidos">

        <?php foreach (['' => 'Todos'] + $estados as $k => $v): ?>

            <a
                <?= $estado === $k ? 'aria-current="page"' : '' ?>
                href="?<?= e(http_build_query([
                    'estado' => $k,
                    'buscar' => $buscar
                ])) ?>"
            >
                <?= e($v) ?>
            </a>

        <?php endforeach; ?>

    </nav>

    <!-- Cantidad de resultados -->
    <p class="ped-muted">
        <?= $total ?> pedidos encontrados
    </p>

    <?php if (!$total): ?>

        <p>No hay pedidos que coincidan con los filtros.</p>

    <?php endif; ?>

    <!-- Listado de pedidos -->
    <?php foreach (array_slice($filtrados, ($pagina - 1) * 15, 15) as $p): ?>

        <article class="ped-order">

            <div class="ped-row">

                <h2>Pedido #<?= (int) $p['id_pedido'] ?></h2>

                <strong class="estado-<?= e($p['estado']) ?>">
                    <?= e($estados[$p['estado']]) ?>
                </strong>

            </div>

            <!-- Información general del pedido -->
            <div class="ped-row">

                <div>

                    <strong><?= e($p['cliente']) ?></strong>

                    <p class="ped-muted">
                        <?= e(modalidad_pedido($p)) ?> ·
                        <?= e($p['fecha_creacion']) ?> ·
                        Pago: <?= e($p['estado_pago']) ?>
                    </p>

                </div>

                <strong class="ped-total">
                    <?= monto_pedido($p['subtotal'] + $p['costo_delivery']) ?>
                </strong>

            </div>

            <!-- Acciones disponibles -->
            <div class="ped-actions">

                <a
                    class="ped-link"
                    href="detalle_pedido.php?id=<?= (int) $p['id_pedido'] ?>"
                >
                    Ver detalle
                </a>

                <?php accion_pedido($p); ?>

            </div>

        </article>

    <?php endforeach; ?>

    <!-- Navegación entre páginas -->
    <div class="ped-actions">

        <?php if ($pagina > 1): ?>

            <a
                class="ped-link"
                href="?<?= e(http_build_query([
                    'estado' => $estado,
                    'buscar' => $buscar,
                    'pagina' => $pagina - 1
                ])) ?>"
            >
                Anterior
            </a>

        <?php endif; ?>

        <span>Página <?= $pagina ?> de <?= $paginas ?></span>

        <?php if ($pagina < $paginas): ?>

            <a
                class="ped-link"
                href="?<?= e(http_build_query([
                    'estado' => $estado,
                    'buscar' => $buscar,
                    'pagina' => $pagina + 1
                ])) ?>"
            >
                Siguiente
            </a>

        <?php endif; ?>

    </div>

</section>

</main>
</div>
</body>
</html>