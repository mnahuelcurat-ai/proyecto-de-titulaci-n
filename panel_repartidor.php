<?php

require_once __DIR__ . '/repartos/seguridad.php';

// Validar el rol del usuario
if ($rol !== 'repartidor') {
    http_response_code(403);
    exit('Acceso no autorizado.');
}

// Inicializar las variables del panel
$errorConsulta = false;
$pendientes = [];
$recientes = [];
$indicadores = [];
$nombreLocal = '';


// Consultar la información del repartidor
try {

    // Obtener el nombre del minimarket
    $nombreLocal = filas_r(
        'SELECT nombre
        FROM minimarkets
        WHERE id_minimarket = ?',
        'i',
        $local
    )[0]['nombre'] ?? '';

    // Consultar los indicadores de entregas
    $indicadores = filas_r(
        "SELECT
            COUNT(
                CASE
                    WHEN r.estado = 'asignado'
                    THEN 1
                END
            ) AS asignados,
            COUNT(
                CASE
                    WHEN r.estado = 'en_reparto'
                    THEN 1
                END
            ) AS en_reparto,
            COUNT(
                CASE
                    WHEN r.estado = 'entregado'
                        AND r.fecha_entrega >= CURDATE()
                        AND r.fecha_entrega < CURDATE() + INTERVAL 1 DAY
                    THEN 1
                END
            ) AS entregados
        FROM repartos r
        JOIN pedidos p
            ON p.id_pedido = r.id_pedido
        WHERE r.id_repartidor = ?
            AND p.id_minimarket = ?",
        'ii',
        $uid,
        $local
    )[0];

    // Consultar las entregas activas del repartidor
    $pendientes = filas_r(
        "SELECT
            r.id_reparto,
            r.id_pedido,
            r.estado,
            r.fecha_asignacion
        FROM repartos r
        JOIN pedidos p
            ON p.id_pedido = r.id_pedido
        WHERE r.id_repartidor = ?
            AND p.id_minimarket = ?
            AND r.estado IN ('asignado', 'en_reparto')
        ORDER BY
            (r.estado = 'en_reparto') DESC,
            r.fecha_asignacion ASC,
            r.id_reparto ASC",
        'ii',
        $uid,
        $local
    );

    // Consultar las últimas cinco entregas realizadas
    $recientes = filas_r(
        "SELECT
            r.id_reparto,
            r.id_pedido,
            r.fecha_entrega
        FROM repartos r
        JOIN pedidos p
            ON p.id_pedido = r.id_pedido
        WHERE r.id_repartidor = ?
            AND p.id_minimarket = ?
            AND r.estado = 'entregado'
        ORDER BY
            r.fecha_entrega DESC,
            r.id_reparto DESC
        LIMIT 5",
        'ii',
        $uid,
        $local
    );

} catch (Throwable $error) {

    error_log($error->getMessage());

    $errorConsulta = true;
}

?>

<!DOCTYPE html>
<html lang="es">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Panel del repartidor | MiniAppKet</title>

    <link rel="icon" href="assets/img/identidad/favicon.svg">

    <link rel="stylesheet" href="css/variables.css">
    <link rel="stylesheet" href="css/paneles.css">
    <link rel="stylesheet" href="css/dashboard-repartidor.css">

</head>

<body>

    <div class="panel-layout">

        <!-- Menú lateral del repartidor -->
        <aside class="panel-sidebar">

            <a class="panel-brand" href="index.php">

                <img
                    src="assets/img/identidad/favicon.svg"
                    alt=""
                >

                <span>MiniApp<b>Ket</b></span>

            </a>

            <p class="panel-side-label">Repartidor</p>

            <nav
                class="panel-nav"
                aria-label="Navegación del repartidor"
            >

                <a
                    href="panel_repartidor.php"
                    aria-current="page"
                >
                    Mi panel
                </a>

                <a href="repartos/mis_repartos.php">
                    Mis repartos
                </a>

            </nav>

            <div class="panel-side-bottom">

                <a href="index.php">Ir a la tienda</a>

                <a href="mi_cuenta.php">Mi cuenta</a>

                <a href="cerrar_sesion.php">Cerrar sesión</a>

            </div>

        </aside>

        <main class="panel-main">

            <!-- Encabezado del panel -->
            <header class="panel-top">

                <span>Espacio de trabajo / Repartidor</span>

                <strong>
                    <?= e($_SESSION['nombre'] ?? 'Repartidor') ?>
                </strong>

            </header>

            <section class="panel-hero">

                <p class="panel-kicker">
                    PANEL DEL REPARTIDOR
                </p>

                <h1>Mis entregas</h1>

                <p>
                    <?= e($nombreLocal) ?> ·
                    Consulta tus repartos y organiza tu jornada.
                </p>

            </section>

            <!-- Comprobar la disponibilidad de los datos -->
            <?php if ($errorConsulta): ?>

                <p role="alert">
                    No fue posible consultar tus repartos. Intenta nuevamente.
                </p>

            <?php else: ?>

                <!-- Indicadores de entregas -->
                <section
                    class="rep-indicadores"
                    aria-label="Resumen de repartos"
                >

                    <?php foreach ([
                        'Por iniciar' => 'asignados',
                        'En reparto' => 'en_reparto',
                        'Entregados hoy' => 'entregados'
                    ] as $titulo => $clave): ?>

                        <article class="rep-card">

                            <p><?= e($titulo) ?></p>

                            <strong class="rep-numero">
                                <?= (int) $indicadores[$clave] ?>
                            </strong>

                        </article>

                    <?php endforeach; ?>

                </section>

                <!-- Entregas pendientes y en curso -->
                <section class="rep-card rep-seccion">

                    <h2>Entregas activas</h2>

                    <?php if (!$pendientes): ?>

                        <p>
                            No tienes entregas pendientes por el momento.
                        </p>

                    <?php endif; ?>

                    <?php foreach ($pendientes as $reparto): ?>

                        <article class="rep-fila">

                            <div>

                                <h3>
                                    Pedido #<?= (int) $reparto['id_pedido'] ?>
                                </h3>

                                <p>
                                    Asignado: <?= e($reparto['fecha_asignacion']) ?>
                                </p>

                                <span class="rep-estado <?= $reparto['estado'] === 'en_reparto' ? 'rep-azul' : 'rep-ambar' ?>">

                                    <?= $reparto['estado'] === 'en_reparto'
                                        ? 'En reparto'
                                        : 'Por iniciar' ?>

                                </span>

                            </div>

                            <a
                                class="panel-button"
                                href="repartos/detalle_reparto.php?id=<?= (int) $reparto['id_reparto'] ?>"
                            >
                                Ver detalle
                            </a>

                        </article>

                    <?php endforeach; ?>

                </section>

                <!-- Historial reciente de entregas -->
                <section class="rep-card rep-seccion">

                    <h2>Últimas entregas realizadas</h2>

                    <?php if (!$recientes): ?>

                        <p>
                            Todavía no tienes entregas completadas.
                        </p>

                    <?php endif; ?>

                    <?php foreach ($recientes as $reparto): ?>

                        <article class="rep-fila">

                            <div>

                                <h3>
                                    Pedido #<?= (int) $reparto['id_pedido'] ?>
                                </h3>

                                <p>
                                    Entregado: <?= e($reparto['fecha_entrega']) ?>
                                </p>

                                <span class="rep-estado rep-verde">
                                    Entregado
                                </span>

                            </div>

                            <a
                                class="panel-button"
                                href="repartos/detalle_reparto.php?id=<?= (int) $reparto['id_reparto'] ?>"
                            >
                                Ver detalle
                            </a>

                        </article>

                    <?php endforeach; ?>

                </section>

            <?php endif; ?>

            <footer class="panel-footer">
                MiniAppKet © 2026 · Compra libre, seguro y desde casa.
            </footer>

        </main>

    </div>

</body>

</html>