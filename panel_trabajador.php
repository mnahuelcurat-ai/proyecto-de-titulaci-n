<?php

session_start();

// Validar la sesión y el rol del trabajador
if (
    !isset($_SESSION['id_usuario']) ||
    !isset($_SESSION['rol']) ||
    $_SESSION['rol'] !== 'trabajador'
) {
    header('Location: login.php');
    exit;
}

require_once __DIR__ . '/conexion.php';
require_once __DIR__ . '/includes/reposicion.php';

// Verificar la asignación vigente, no solamente la sesión
$idUsuario = (int) $_SESSION['id_usuario'];

$stmt = $conexion->prepare(
    "SELECT
        m.id_minimarket,
        m.nombre
    FROM usuarios u
    JOIN minimarkets m
        ON m.id_minimarket = u.id_minimarket
    WHERE u.id_usuario = ?
        AND u.activo = 1
        AND u.rol = 'trabajador'"
);

$stmt->bind_param('i', $idUsuario);
$stmt->execute();

$minimarket = $stmt->get_result()->fetch_assoc();

$stmt->close();

// Comprobar que el trabajador tenga un minimarket asignado
if (!$minimarket) {
    http_response_code(403);
    exit('No tienes un minimarket asignado o tu cuenta no está activa.');
}

// Inicializar los datos del panel
$panelNombre = $minimarket['nombre'];
$id_minimarket = (int) $minimarket['id_minimarket'];

$errorReposicion = false;
$productos = [];


// Consultar las recomendaciones de reposición
try {

    $productos = mkConsultarReposicion(
        $conexion,
        $id_minimarket
    );

} catch (Throwable $error) {

    error_log($error->getMessage());

    $errorReposicion = true;
}

// Obtener los productos con stock bajo
$bajos = array_filter(
    $productos,
    fn($p) => $p['stock'] <= MK_STOCK_BAJO
);

// Obtener los productos agotados
$agotados = array_filter(
    $productos,
    fn($p) => $p['stock'] == 0
);

// Obtener los productos con reposición sugerida
$reponer = array_filter(
    $productos,
    fn($p) => $p['cantidad'] > 0
);

?>

<!DOCTYPE html>
<html lang="es">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Panel del trabajador | MiniAppKet</title>

    <link rel="icon" href="assets/img/identidad/favicon.svg">

    <link rel="stylesheet" href="css/variables.css">
    <link rel="stylesheet" href="css/paneles.css">
    <link rel="stylesheet" href="css/reposicion.css">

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

                <span>Espacio de trabajo / Trabajador</span>

                <strong>
                    <?= htmlspecialchars(
                        (string) ($_SESSION['nombre'] ?? 'Trabajador'),
                        ENT_QUOTES,
                        'UTF-8'
                    ) ?>
                </strong>

            </header>

            <!-- Presentación del espacio de trabajo -->
            <section class="panel-hero">

                <p class="panel-kicker">
                    PANEL DEL TRABAJADOR
                </p>

                <h1>
                    <?= htmlspecialchars(
                        (string) $panelNombre,
                        ENT_QUOTES,
                        'UTF-8'
                    ) ?>
                </h1>

                <p>Gestiona tus tareas desde un solo lugar.</p>

            </section>

            <!-- Comprobar la disponibilidad del inventario -->
            <?php if ($errorReposicion): ?>

                <p role="alert">
                    No fue posible consultar el inventario. Intenta nuevamente.
                </p>

            <?php else: ?>

                <!-- Indicadores generales del inventario -->
                <section
                    class="repo-indicadores"
                    aria-label="Resumen de inventario"
                >

                    <?php foreach ([
                        'Productos activos' => count($productos),
                        'Stock bajo (0 a 5)' => count($bajos),
                        'Agotados' => count($agotados),
                        'Reposición sugerida' => count($reponer)
                    ] as $titulo => $valor): ?>

                        <article class="repo-card">

                            <p><?= htmlspecialchars($titulo) ?></p>

                            <strong><?= $valor ?></strong>

                        </article>

                    <?php endforeach; ?>

                </section>

                <!-- Alertas de stock bajo y productos agotados -->
                <section
                    class="repo-card"
                    aria-labelledby="alertas"
                >

                    <h2 id="alertas">Alertas de inventario</h2>

                    <?php if (!$bajos): ?>

                        <p>No hay productos activos con stock bajo.</p>

                    <?php else: ?>

                        <ul class="repo-alertas">

                            <?php foreach ($bajos as $p): ?>

                                <li>

                                    <span>
                                        <?= htmlspecialchars($p['nombre']) ?>
                                    </span>

                                    <strong class="<?= $p['stock'] == 0
                                        ? 'repo-rojo'
                                        : 'repo-ambar' ?>">

                                        <?= $p['stock'] == 0
                                            ? 'Agotado'
                                            : (int) $p['stock'] . ' unidades' ?>

                                    </strong>

                                </li>

                            <?php endforeach; ?>

                        </ul>

                    <?php endif; ?>

                    <a
                        class="panel-button"
                        href="inventario/gestionar_inventario.php"
                    >
                        Revisar inventario
                    </a>

                </section>

                <!-- Recomendaciones de reposición inteligente -->
                <section class="repo-card" id="reposicion">

                    <h2>Reposición inteligente</h2>

                    <p>
                        Estimación para siete días de cobertura según los
                        últimos 30 días completos de ventas. Se requieren
                        30 días de antigüedad y ventas en al menos tres
                        días distintos.
                    </p>

                    <p>
                        Las ventas de prueba también se contabilizan.
                        Las sugerencias son orientativas y no modifican
                        el stock.
                    </p>

                    <div class="repo-tabla">

                        <table>

                            <thead>

                                <tr>
                                    <th>Producto</th>
                                    <th>Stock</th>
                                    <th>Ventas (30 días)</th>
                                    <th>Días restantes</th>
                                    <th>Reponer</th>
                                </tr>

                            </thead>

                            <tbody>

                                <?php foreach ($productos as $p): ?>

                                    <tr>

                                        <td>
                                            <?= htmlspecialchars($p['nombre']) ?>
                                        </td>

                                        <td><?= (int) $p['stock'] ?></td>

                                        <td><?= (int) $p['ventas'] ?></td>

                                        <td>
                                            <?= $p['dias'] === null
                                                ? 'Sin estimación'
                                                : number_format(
                                                    $p['dias'],
                                                    1,
                                                    ',',
                                                    '.'
                                                ) ?>
                                        </td>

                                        <td>
                                            <?= $p['cantidad'] === null
                                                ? 'Historial insuficiente'
                                                : (int) $p['cantidad'] . ' unidades' ?>
                                        </td>

                                    </tr>

                                <?php endforeach; ?>

                                <?php if (!$productos): ?>

                                    <tr>
                                        <td colspan="5">
                                            No hay productos activos.
                                        </td>
                                    </tr>

                                <?php endif; ?>

                            </tbody>

                        </table>

                    </div>

                </section>

            <?php endif; ?>

            <footer class="panel-footer">
                MiniAppKet © 2026 · Compra libre, seguro y desde casa.
            </footer>

        </main>

    </div>

</body>

</html>