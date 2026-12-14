<?php
session_start();
if (!isset($_SESSION["id_usuario"]) || ($_SESSION["rol"] ?? "") !== "admin") {
    header("Location: ../login.php");
    exit;
}

require_once __DIR__ . "/../conexion.php";

// Consultar indicadores reales de la plataforma.
function dashboardEsc($valor) {
    return htmlspecialchars((string)$valor, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

$indicadores = [];
$actividad = [];
$solicitudes = [];
$error = false;

try {
    $indicadores = $conexion->query("SELECT
        (SELECT COUNT(*) FROM minimarkets WHERE actividad = 1) AS activos,
        (SELECT COUNT(*) FROM minimarkets WHERE actividad = 0) AS inactivos,
        (SELECT COUNT(*) FROM usuarios) AS usuarios,
        (SELECT COUNT(*) FROM solicitudes_minimarket WHERE estado = 'pendiente') AS pendientes,
        (SELECT COUNT(*) FROM compras WHERE estado_pago = 'aprobado') AS compras
    ")->fetch_assoc();

    // Incluir los últimos siete días calendario, incluso sin compras.
    $hoy = $conexion->query('SELECT CURDATE() AS hoy')->fetch_assoc()['hoy'];
    $fecha = new DateTimeImmutable($hoy);
    for ($i = 6; $i >= 0; $i--) {
        $dia = $fecha->modify("-$i days")->format('Y-m-d');
        $actividad[$dia] = 0;
    }
    $resultado = $conexion->query("SELECT DATE(fecha_compra) AS dia, COUNT(*) AS total
        FROM compras
        WHERE estado_pago = 'aprobado'
            AND fecha_compra >= CURDATE() - INTERVAL 6 DAY
            AND fecha_compra < CURDATE() + INTERVAL 1 DAY
        GROUP BY DATE(fecha_compra)");
    while ($fila = $resultado->fetch_assoc()) {
        $actividad[$fila['dia']] = (int)$fila['total'];
    }

    $solicitudes = $conexion->query("SELECT nombre_minimarket, fecha_solicitud
        FROM solicitudes_minimarket
        WHERE estado = 'pendiente'
        ORDER BY fecha_solicitud DESC, id_solicitud DESC
        LIMIT 5")->fetch_all(MYSQLI_ASSOC);
} catch (Throwable $e) {
    error_log('Dashboard admin: ' . $e->getMessage());
    $error = true;
}

$maximo = max(array_merge([1], array_values($actividad)));
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Panel del administrador | MiniAppKet</title>
    <link rel="icon" href="../assets/img/identidad/favicon.svg">
    <link rel="stylesheet" href="../css/variables.css">
    <link rel="stylesheet" href="../css/paneles.css">
    <link rel="stylesheet" href="../css/dashboard-admin.css">
</head>
<body>
    <div class="panel-layout">
        <aside class="panel-sidebar">
            <a class="panel-brand" href="../index.php">
                <img src="../assets/img/identidad/favicon.svg" alt="">
                <span>MiniApp<b>Ket</b></span>
            </a>
            <p class="panel-side-label">Administrador</p>
            <nav class="panel-nav" aria-label="Administración">
                <a href="admin.php" aria-current="page">Vista general</a>
                <a href="solicitudes_minimarket.php">Solicitudes</a>
                <a href="minimarkets_admin.php">Minimarkets registrados</a>
                <a href="usuarios_admin.php">Usuarios</a>
            <a href="operaciones.php">Compras y pedidos</a>
    </nav>
            <div class="panel-side-bottom">
                <a href="../index.php">Ir a la tienda</a>
                <a href="../mi_cuenta.php">Mi cuenta</a>
                <a href="../cerrar_sesion.php">Cerrar sesión</a>
            </div>
        </aside>

        <main class="panel-main">
            <header class="panel-top">
                <span>Espacio de trabajo / Administrador</span>
                <strong><?= htmlspecialchars((string)($_SESSION['nombre'] ?? 'Administrador'), ENT_QUOTES, 'UTF-8') ?></strong>
            </header>
            <section class="panel-hero">
                <p class="panel-kicker">PANEL DEL ADMINISTRADOR</p>
                <h1>Administración general</h1>
                <p>Conoce el estado general de MiniAppKet.</p>
            </section>
            <?php if ($error): ?>
                <p class="dash-error" role="alert">No pudimos cargar los indicadores. Intenta nuevamente.</p>
            <?php else: ?>
                <section aria-labelledby="resumen">
                    <div class="panel-section-heading">
                        <h2 id="resumen">Vista general</h2>
                        <p>Indicadores actuales de la plataforma.</p>
                    </div>
                    <div class="dash-metrics">
                        <?php foreach ([
                            ['Minimarkets activos', 'activos', $indicadores['inactivos'] . ' inactivos'],
                            ['Usuarios registrados', 'usuarios', 'Todos los roles'],
                            ['Solicitudes pendientes', 'pendientes', 'Por revisar'],
                            ['Compras aprobadas', 'compras', 'Pagos simulados']
                        ] as [$titulo, $clave, $detalle]): ?>
                            <article class="dash-card">
                                <h3><?= dashboardEsc($titulo) ?></h3>
                                <strong class="dash-value <?= $clave === 'pendientes' && $indicadores[$clave] > 0 ? 'dash-attention' : '' ?>"><?= number_format((int)$indicadores[$clave], 0, ',', '.') ?></strong>
                                <p><?= dashboardEsc($detalle) ?></p>
                            </article>
                        <?php endforeach; ?>
                    </div>
                </section>
                <div class="dash-columns">
                    <section class="dash-card" aria-labelledby="actividad">
                        <h2 id="actividad">Actividad de la plataforma</h2>
                        <p>Compras aprobadas durante los últimos 7 días.</p>
                        <div class="dash-chart">
                            <?php foreach ($actividad as $dia => $total): ?>
                                <div class="dash-day">
                                    <strong><?= $total ?></strong>
                                    <div class="dash-track">
                                        <div class="dash-bar" style="height: <?= 100 * $total / $maximo ?>%"></div>
                                    </div>
                                    <span><?= dashboardEsc(date('d/m', strtotime($dia))) ?></span>
                                </div>
                            <?php endforeach; ?>
                        </div>
                        <p>Total del período: <strong><?= array_sum($actividad) ?></strong> compras.</p>
                    </section>
                    <section class="dash-card" aria-labelledby="solicitudes">
                        <h2 id="solicitudes">Solicitudes recientes</h2>
                        <p>Últimas solicitudes pendientes de revisión.</p>
                        <?php if (!$solicitudes): ?>
                            <p>No hay solicitudes pendientes.</p>
                        <?php else: ?>
                            <ul class="dash-list">
                                <?php foreach ($solicitudes as $solicitud): ?>
                                    <li>
                                        <strong><?= dashboardEsc($solicitud['nombre_minimarket']) ?></strong>
                                        <span><?= dashboardEsc($solicitud['fecha_solicitud']) ?></span>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        <?php endif; ?>
                    </section>
                </div>
            <?php endif; ?>
            <footer class="panel-footer">MiniAppKet © 2026 · Compra libre, seguro y desde casa.</footer>
        </main>
    </div>
</body>
</html>
