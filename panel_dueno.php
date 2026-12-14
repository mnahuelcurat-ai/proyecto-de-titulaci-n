<?php

session_start();

require_once __DIR__ . '/conexion.php';
require_once __DIR__ . '/includes/reposicion.php';

// Validar la sesión y el rol del propietario
$id = (int) ($_SESSION['id_usuario'] ?? 0);

if (!$id || ($_SESSION['rol'] ?? '') !== 'dueno') {
    http_response_code(403);
    exit('Acceso no permitido.');
}


// Ejecutar consultas y obtener sus resultados
function datosDueno($conexion, $sql, $id) {

    $stmt = $conexion->prepare($sql);

    $stmt->bind_param('i', $id);
    $stmt->execute();

    $filas = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

    $stmt->close();

    return $filas;
}


// Escapar contenido antes de mostrarlo en HTML
function e($v) {

    return htmlspecialchars(
        (string) $v,
        ENT_QUOTES,
        'UTF-8'
    );
}


// Formatear valores en pesos chilenos
function clp($v) {

    return '$' . number_format($v, 0, ',', '.');
}


// Consultar los datos del minimarket y su propietario
$local = datosDueno(
    $conexion,
    "SELECT
        m.id_minimarket,
        m.nombre,
        m.actividad,
        u.nombre AS propietario
    FROM usuarios u
    JOIN minimarkets m
        ON m.id_minimarket = u.id_minimarket
    WHERE u.id_usuario = ?
        AND u.rol = 'dueno'
        AND u.activo = 1",
    $id
)[0] ?? null;

if (!$local) {
    http_response_code(403);
    exit('Acceso no permitido.');
}

$tienda = (int) $local['id_minimarket'];
$activo = (int) $local['actividad'] === 1;
$error = false;


// Consultar los indicadores comerciales
try {

    // Ventas del día y del mes
    $ventas = datosDueno(
        $conexion,
        "SELECT
            COALESCE(
                SUM(
                    CASE
                        WHEN c.fecha_compra >= CURDATE()
                        THEN p.subtotal
                        ELSE 0
                    END
                ),
                0
            ) AS hoy,
            COALESCE(SUM(p.subtotal), 0) AS mes
        FROM pedidos p
        JOIN compras c
            ON c.id_compra = p.id_compra
        WHERE p.id_minimarket = ?
            AND p.estado <> 'cancelado'
            AND c.estado_pago = 'aprobado'
            AND c.fecha_compra >= DATE_FORMAT(CURDATE(), '%Y-%m-01')
            AND c.fecha_compra < CURDATE() + INTERVAL 1 DAY",
        $tienda
    )[0];

    // Cantidad de pedidos pendientes
    $pendientes = datosDueno(
        $conexion,
        "SELECT COUNT(*) AS total
        FROM pedidos p
        JOIN compras c
            ON c.id_compra = p.id_compra
        WHERE p.id_minimarket = ?
            AND p.estado = 'pendiente'
            AND c.estado_pago = 'aprobado'",
        $tienda
    )[0]['total'];

    // Cantidad de trabajadores y repartidores activos
    $personal = datosDueno(
        $conexion,
        "SELECT COUNT(*) AS total
        FROM usuarios
        WHERE id_minimarket = ?
            AND activo = 1
            AND rol IN ('trabajador', 'repartidor')",
        $tienda
    )[0]['total'];

    // Consultar las ventas de los últimos siete días
    $dias = datosDueno(
        $conexion,
        "SELECT
            DATE(c.fecha_compra) AS dia,
            SUM(p.subtotal) AS total
        FROM pedidos p
        JOIN compras c
            ON c.id_compra = p.id_compra
        WHERE p.id_minimarket = ?
            AND p.estado <> 'cancelado'
            AND c.estado_pago = 'aprobado'
            AND c.fecha_compra >= CURDATE() - INTERVAL 6 DAY
            AND c.fecha_compra < CURDATE() + INTERVAL 1 DAY
        GROUP BY DATE(c.fecha_compra)",
        $tienda
    );

    // Obtener la fecha actual desde la base de datos
    $hoy = datosDueno(
        $conexion,
        "SELECT CURDATE() AS dia
        FROM minimarkets
        WHERE id_minimarket = ?",
        $tienda
    )[0]['dia'];

    // Inicializar la serie de ventas de los últimos siete días
    $serie = [];

    for ($i = 6; $i >= 0; $i--) {

        $serie[
            date('Y-m-d', strtotime($hoy . ' -' . $i . ' days'))
        ] = 0;
    }

    // Incorporar las ventas registradas en cada fecha
    foreach ($dias as $d) {
        $serie[$d['dia']] = (int) $d['total'];
    }

    // Obtener el valor máximo para calcular la altura de las barras
    $maximo = max(1, max($serie));

    // Consultar los cinco productos más vendidos del mes
    $top = datosDueno(
        $conexion,
        "SELECT
            d.id_producto,
            MAX(d.nombre_producto) AS nombre,
            SUM(d.cantidad) AS unidades
        FROM pedido_detalle d
        JOIN pedidos p
            ON p.id_pedido = d.id_pedido
        JOIN compras c
            ON c.id_compra = p.id_compra
        WHERE p.id_minimarket = ?
            AND p.estado <> 'cancelado'
            AND c.estado_pago = 'aprobado'
            AND c.fecha_compra >= DATE_FORMAT(CURDATE(), '%Y-%m-01')
            AND c.fecha_compra < CURDATE() + INTERVAL 1 DAY
        GROUP BY d.id_producto
        ORDER BY unidades DESC, d.id_producto
        LIMIT 5",
        $tienda
    );

    // Consultar las recomendaciones de reposición
    $reposicion = mkConsultarReposicion($conexion, $tienda);

    $reponer = array_filter(
        $reposicion,
        fn($p) => $p['cantidad'] > 0
    );

} catch (Throwable $ex) {

    error_log($ex->getMessage());

    $error = true;
}

?>

<!DOCTYPE html>
<html lang="es">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <title>Panel del propietario | MiniAppKet</title>

    <link rel="icon" href="assets/img/identidad/favicon.svg">

    <link rel="stylesheet" href="css/variables.css">
    <link rel="stylesheet" href="css/paneles.css">
    <link rel="stylesheet" href="css/reposicion.css">
    <link rel="stylesheet" href="css/dashboard-dueno.css">

</head>

<body>

    <div class="panel-layout">

        <?php

        $seccion = 'panel';

        require __DIR__ . '/includes/sidebar_trabajador.php';

        ?>

        <main class="panel-main">

            <!-- Encabezado del panel -->
            <header class="panel-top">

                <span>Mi minimarket / Propietario</span>

                <strong><?= e($local['nombre']) ?></strong>

            </header>

            <!-- Bienvenida al propietario -->
            <section class="panel-hero">

                <p class="panel-kicker">
                    PANEL DEL PROPIETARIO
                </p>

                <h1>
                    ¡Bienvenido, <?= e($local['propietario']) ?>!
                </h1>

                <p>
                    Resumen comercial de <?= e($local['nombre']) ?> ·
                    <?= $activo ? 'Activo' : 'Inactivo' ?>
                </p>

            </section>

            <!-- Aviso de comercio inactivo -->
            <?php if (!$activo): ?>

                <p role="alert">
                    El comercio está inactivo. Las operaciones están restringidas.
                </p>

            <?php endif; ?>

            <!-- Comprobar la disponibilidad de los indicadores -->
            <?php if ($error): ?>

                <p role="alert">
                    No fue posible cargar los indicadores. Intenta nuevamente.
                </p>

            <?php else: ?>

                <p class="dueno-nota">
                    Ventas simuladas de productos, sin costo de delivery
                    ni pedidos cancelados.
                </p>

                <!-- Indicadores comerciales -->
                <section
                    class="repo-indicadores"
                    aria-label="Indicadores comerciales"
                >

                    <?php foreach ([
                        'Ventas de hoy' => clp($ventas['hoy']),
                        'Ventas del mes' => clp($ventas['mes']),
                        'Pedidos pendientes' => $pendientes,
                        'Personal activo' => $personal
                    ] as $titulo => $valor): ?>

                        <article class="repo-card dueno-kpi">

                            <p><?= e($titulo) ?></p>

                            <strong><?= e($valor) ?></strong>

                        </article>

                    <?php endforeach; ?>

                </section>

                <div class="dueno-grid">

                    <!-- Gráfico de ventas semanales -->
                    <section class="repo-card">

                        <h2>Ventas de los últimos 7 días</h2>

                        <div class="dueno-chart">

                            <?php foreach ($serie as $dia => $total): ?>

                                <div class="dueno-bar">

                                    <span><?= clp($total) ?></span>

                                    <div class="dueno-track">

                                        <div
                                            style="height:<?= 100 * $total / $maximo ?>%"
                                        ></div>

                                    </div>

                                    <small>
                                        <?= e(date('d/m', strtotime($dia))) ?>
                                    </small>

                                </div>

                            <?php endforeach; ?>

                        </div>

                    </section>

                    <!-- Productos más vendidos -->
                    <section class="repo-card">

                        <h2>Productos más vendidos del mes</h2>

                        <?php if (!$top): ?>

                            <p>Aún no hay ventas registradas.</p>

                        <?php endif; ?>

                        <ul class="repo-alertas">

                            <?php foreach ($top as $p): ?>

                                <li>

                                    <span><?= e($p['nombre']) ?></span>

                                    <strong>
                                        <?= (int) $p['unidades'] ?> uds.
                                    </strong>

                                </li>

                            <?php endforeach; ?>

                        </ul>

                    </section>

                </div>

                <!-- Recomendaciones de reposición -->
                <section class="repo-card" id="reposicion">

                    <h2>Reposición inteligente</h2>

                    <p>
                        <?= count($reponer) ?> productos con reposición sugerida.
                        Estimación de siete días basada en 30 días completos de ventas.
                    </p>

                    <div class="repo-tabla">

                        <table>

                            <thead>

                                <tr>
                                    <th>Producto</th>
                                    <th>Stock</th>
                                    <th>Ventas (30 días)</th>
                                    <th>Reposición sugerida</th>
                                </tr>

                            </thead>

                            <tbody>

                                <?php foreach ($reposicion as $p): ?>

                                    <tr>

                                        <td><?= e($p['nombre']) ?></td>

                                        <td><?= (int) $p['stock'] ?></td>

                                        <td><?= (int) $p['ventas'] ?></td>

                                        <td>
                                            <?= $p['cantidad'] === null
                                                ? 'Historial insuficiente'
                                                : (int) $p['cantidad'] . ' uds.' ?>
                                        </td>

                                    </tr>

                                <?php endforeach; ?>

                                <?php if (!$reposicion): ?>

                                    <tr>
                                        <td colspan="4">
                                            No hay productos activos.
                                        </td>
                                    </tr>

                                <?php endif; ?>

                            </tbody>

                        </table>

                    </div>

                </section>

            <?php endif; ?>

            <!-- Accesos de administración del negocio -->
            <section class="repo-card">

                <h2>Administración del negocio</h2>

                <p>Administra tu personal y configura el delivery.</p>

                <?php if ($activo): ?>

                    <a
                        class="panel-button"
                        href="personal/equipo.php"
                    >
                        Mi equipo de trabajo
                    </a>

                    <a
                        class="panel-button"
                        href="delivery/configuracion.php"
                    >
                        Configurar delivery
                    </a>

                <?php endif; ?>

            </section>

        </main>

    </div>

</body>

</html>