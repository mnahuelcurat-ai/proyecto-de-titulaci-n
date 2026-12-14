<?php

require __DIR__ . '/seguridad.php';

// Estados disponibles para filtrar los repartos
$estados = [
    'todos' => 'Todos',
    'asignado' => 'Por iniciar',
    'en_reparto' => 'En camino',
    'entregado' => 'Entregados',
    'cancelado' => 'Cancelados'
];

// Obtener y validar los filtros
$filtro = $_GET['estado'] ?? 'todos';

if (!is_string($filtro) || !isset($estados[$filtro])) {
    $filtro = 'todos';
}

$buscar = is_string($_GET['buscar'] ?? null)
    ? trim($_GET['buscar'])
    : '';

$pagina = max(1, (int) ($_GET['pagina'] ?? 1));

// Consultar exclusivamente los repartos asignados al usuario
$repartos = filas_r(
    "SELECT
        r.*,
        p.estado AS estado_pedido,
        u.nombre AS cliente,
        c.direccion_entrega
    FROM repartos r
    JOIN pedidos p
        ON p.id_pedido = r.id_pedido
    JOIN compras c
        ON c.id_compra = p.id_compra
    JOIN usuarios u
        ON u.id_usuario = c.id_usuario
    WHERE r.id_repartidor = ?
        AND p.id_minimarket = ?
    ORDER BY
        CASE r.estado
            WHEN 'en_reparto' THEN 0
            WHEN 'asignado' THEN 1
            ELSE 2
        END,
        r.id_reparto DESC",
    'ii',
    $uid,
    $local
);

// Inicializar los contadores por estado
$conteos = array_fill_keys(array_keys($estados), 0);
$conteos['todos'] = count($repartos);

foreach ($repartos as $r) {

    if (isset($conteos[$r['estado']])) {
        $conteos[$r['estado']]++;
    }
}

// Filtrar los repartos según su estado y búsqueda
$filtrados = array_values(
    array_filter($repartos, function ($r) use ($filtro, $buscar) {

        return (
            $filtro === 'todos' ||
            $r['estado'] === $filtro
        ) && (
            $buscar === '' ||
            stripos(
                (string) $r['id_pedido'],
                ltrim($buscar, '#')
            ) !== false ||
            stripos($r['cliente'], $buscar) !== false
        );
    })
);

// Calcular la paginación
$paginas = max(1, (int) ceil(count($filtrados) / 15));
$pagina = min($pagina, $paginas);

cab_r(
    'Mis repartos',
    'Consulta y gestiona las entregas asignadas a tu cuenta.'
);

?>

<!-- Indicadores de repartos -->
<section class="rep-grid" aria-label="Resumen">

    <?php foreach ([
        'asignado' => 'Por iniciar',
        'en_reparto' => 'En camino',
        'entregado' => 'Entregados (histórico)'
    ] as $clave => $titulo): ?>

        <article class="rep-card">

            <span><?= e($titulo) ?></span>

            <strong class="rep-numero">
                <?= $conteos[$clave] ?>
            </strong>

        </article>

    <?php endforeach; ?>

</section>

<section class="rep-card">

    <h2>Entregas asignadas</h2>

    <!-- Filtros por estado -->
    <nav class="rep-tabs" aria-label="Filtrar por estado">

        <?php foreach ($estados as $clave => $titulo): ?>

            <a
                href="?<?= e(http_build_query([
                    'estado' => $clave,
                    'buscar' => $buscar
                ])) ?>"
                <?= $filtro === $clave ? 'aria-current="page"' : '' ?>
            >
                <?= e($titulo) ?> (<?= $conteos[$clave] ?>)
            </a>

        <?php endforeach; ?>

    </nav>

    <!-- Formulario de búsqueda -->
    <form class="rep-filtro" method="get">

        <input
            type="hidden"
            name="estado"
            value="<?= e($filtro) ?>"
        >

        <label>
            Buscar pedido o cliente

            <input
                name="buscar"
                value="<?= e($buscar) ?>"
                placeholder="Ej. 25 o nombre"
            >
        </label>

        <button>Buscar</button>

        <a href="?estado=<?= e($filtro) ?>">
            Limpiar
        </a>

    </form>

    <!-- Mensaje cuando no existen resultados -->
    <?php if (!$filtrados): ?>

        <div class="rep-vacio">

            <svg
                width="48"
                height="48"
                viewBox="0 0 24 24"
                fill="none"
                stroke="currentColor"
                stroke-width="1.5"
                aria-hidden="true"
            >
                <path d="M2 4h13v13H2zM15 8h4l3 4v5h-7"/>
                <circle cx="6" cy="18" r="2"/>
                <circle cx="18" cy="18" r="2"/>
            </svg>

            <h3>
                <?= $repartos
                    ? 'No hay resultados para estos filtros'
                    : 'No tienes repartos asignados' ?>
            </h3>

            <p>
                <?= $repartos
                    ? 'Prueba con otra búsqueda o estado.'
                    : 'Cuando tengas una entrega asignada, aparecerá aquí.' ?>
            </p>

        </div>

    <?php endif; ?>

    <!-- Listado de repartos -->
    <?php foreach (
        array_slice($filtrados, ($pagina - 1) * 15, 15) as $r
    ): ?>

        <article class="rep-fila">

            <div>

                <h3>Pedido #<?= (int) $r['id_pedido'] ?></h3>

                <p>
                    <?= e($r['cliente']) ?> ·
                    <?= e($r['fecha_asignacion']) ?>
                </p>

                <span class="rep-estado <?= e($r['estado']) ?>">
                    <?= e(estado_r($r['estado'])) ?>
                </span>

            </div>

            <a
                class="panel-button"
                href="detalle_reparto.php?id=<?= (int) $r['id_reparto'] ?>"
            >
                Ver detalle
            </a>

        </article>

    <?php endforeach; ?>

    <!-- Navegación entre páginas -->
    <?php if ($paginas > 1): ?>

        <nav class="rep-tabs" aria-label="Paginación">

            <?php if ($pagina > 1): ?>

                <a href="?<?= e(http_build_query([
                    'estado' => $filtro,
                    'buscar' => $buscar,
                    'pagina' => $pagina - 1
                ])) ?>">
                    Anterior
                </a>

            <?php endif; ?>

            <span>Página <?= $pagina ?> de <?= $paginas ?></span>

            <?php if ($pagina < $paginas): ?>

                <a href="?<?= e(http_build_query([
                    'estado' => $filtro,
                    'buscar' => $buscar,
                    'pagina' => $pagina + 1
                ])) ?>">
                    Siguiente
                </a>

            <?php endif; ?>

        </nav>

    <?php endif; ?>

</section>

<?php fin_r(); ?>