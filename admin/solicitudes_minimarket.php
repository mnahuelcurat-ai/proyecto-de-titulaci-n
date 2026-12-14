<?php

require_once __DIR__ . '/revision_seguridad.php';

// Estados disponibles para las solicitudes
$estados = [
    'pendiente' => 'Pendientes',
    'aceptada' => 'Aceptadas',
    'rechazada' => 'Rechazadas'
];

// Obtener y validar el estado seleccionado
$estado = $_GET['estado'] ?? 'pendiente';

if (!is_string($estado) || !isset($estados[$estado])) {
    $estado = 'pendiente';
}

// Obtener la cantidad de solicitudes por estado
$totales = array_fill_keys(array_keys($estados), 0);

foreach ($conexion->query(
    'SELECT estado, COUNT(*) AS total
     FROM solicitudes_minimarket
     GROUP BY estado'
) as $f) {

    $totales[$f['estado']] = (int) $f['total'];
}

// Consultar las solicitudes según el estado seleccionado
$stmt = $conexion->prepare(
    'SELECT
        s.*,
        z.nombre AS zona,
        u.nombre AS revisor
     FROM solicitudes_minimarket s
     JOIN zona z ON z.id = s.id_zona
     LEFT JOIN usuarios u ON u.id_usuario = s.id_revisor
     WHERE s.estado = ?
     ORDER BY s.fecha_solicitud DESC, s.id_solicitud DESC'
);

$stmt->bind_param('s', $estado);
$stmt->execute();

$filas = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

$stmt->close();

// Recuperar el mensaje de la revisión anterior
$mensaje = $_SESSION['revision_mensaje'] ?? null;

unset($_SESSION['revision_mensaje']);

// Escapar los valores mostrados en HTML
function e($v) {
    return solicitud_e($v);
}

?>

<!DOCTYPE html>
<html lang="es">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <title>Solicitudes | MiniAppKet</title>

    <link rel="stylesheet" href="../css/variables.css">
    <link rel="stylesheet" href="../css/paneles.css">
    <link rel="stylesheet" href="../css/revision-solicitudes.css">

</head>

<body>

    <div class="panel-layout">

        <!-- Barra lateral del administrador -->

        <aside class="panel-sidebar">

            <a class="panel-brand" href="../index.php">
                <img src="../assets/img/identidad/favicon.svg" alt="">
                <span>MiniApp<b>Ket</b></span>
            </a>

            <p class="panel-side-label">Administrador</p>

            <nav class="panel-nav">

                <a href="admin.php">Vista general</a>

                <a href="solicitudes_minimarket.php" aria-current="page">
                    Solicitudes
                </a>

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

            <section class="panel-hero">

                <p class="panel-kicker">ADMINISTRACIÓN GENERAL</p>

                <h1>Solicitudes de minimarkets</h1>

                <p>Revisa la documentación y autoriza nuevos comercios.</p>

            </section>

            <!-- Mensajes de revisión -->

            <?php if ($mensaje): ?>

                <p role="status" class="rev-flash <?= e($mensaje[0]) ?>">
                    <?= e($mensaje[1]) ?>
                </p>

            <?php endif; ?>

            <!-- Navegación por estado de las solicitudes -->

            <nav class="rev-tabs" aria-label="Estado de solicitudes">

                <?php foreach ($estados as $k => $titulo): ?>

                    <a
                        href="?estado=<?= e($k) ?>"
                        <?= $estado === $k ? 'aria-current="page"' : '' ?>
                    >
                        <span><?= e($titulo) ?></span>
                        <strong><?= $totales[$k] ?></strong>
                    </a>

                <?php endforeach; ?>

            </nav>

            <?php if (!$filas): ?>

                <p class="rev-card">No hay solicitudes en este estado.</p>

            <?php endif; ?>

            <!-- Listado de solicitudes -->

            <?php foreach ($filas as $s): ?>

                <article class="rev-card">

                    <header class="rev-heading">

                        <?php if (
                            !empty($s['imagen']) &&
                            preg_match('~\Aimg/minimarkets/[a-zA-Z0-9_.-]+\z~', $s['imagen'])
                        ): ?>

                            <img
                                src="../<?= e($s['imagen']) ?>"
                                alt="Fotografía del comercio"
                            >

                        <?php endif; ?>

                        <div>

                            <small>
                                Solicitud #<?= (int) $s['id_solicitud'] ?>
                                · <?= e($s['fecha_solicitud']) ?>
                            </small>

                            <h2><?= e($s['nombre_minimarket']) ?></h2>

                            <p>
                                <?= e($s['zona']) ?>
                                · <?= e($s['nombre_dueno']) ?>
                            </p>

                        </div>

                    </header>

                    <!-- Información del solicitante y del comercio -->

                    <dl class="rev-data">

                        <?php foreach ([
                            'rut_dueno' => 'RUT',
                            'gmail' => 'Correo',
                            'telefono' => 'Teléfono',
                            'direccion' => 'Dirección',
                            'descripcion' => 'Descripción'
                        ] as $k => $label): ?>

                            <div>

                                <dt><?= e($label) ?></dt>

                                <dd><?= e($s[$k] ?: 'Sin información') ?></dd>

                            </div>

                        <?php endforeach; ?>

                    </dl>

                    <?php

                    // Comprobar la disponibilidad del documento comercial
                    $ruta = null;

                    try {

                        $ruta = documento_revision($s['documento_comercial']);

                    } catch (Throwable $e) {

                        error_log($e->getMessage());

                    }

                    ?>

                    <!-- Documento comercial privado -->

                    <div class="rev-doc">

                        <strong>Patente comercial</strong>

                        <?php if ($ruta): ?>

                            <a
                                class="rev-btn"
                                href="ver_documento.php?id=<?= (int) $s['id_solicitud'] ?>"
                            >
                                Descargar documento privado
                            </a>

                        <?php else: ?>

                            <span>Documento no disponible</span>

                        <?php endif; ?>

                    </div>

                    <!-- Acciones disponibles para solicitudes pendientes -->

                    <?php if ($estado === 'pendiente'): ?>

                        <?php if (
                            $ruta &&
                            $s['id_usuario'] &&
                            !$s['id_minimarket']
                        ): ?>

                            <!-- Formulario de aprobación -->

                            <form
                                method="post"
                                action="procesar_solicitud.php"
                                class="rev-form"
                            >

                                <input
                                    type="hidden"
                                    name="csrf"
                                    value="<?= e($_SESSION['csrf_revision_solicitud']) ?>"
                                >

                                <input
                                    type="hidden"
                                    name="id_solicitud"
                                    value="<?= (int) $s['id_solicitud'] ?>"
                                >

                                <fieldset>

                                    <legend>Comprobación documental</legend>

                                    <?php foreach ([
                                        'titular' => 'El titular coincide',
                                        'direccion' => 'La dirección coincide',
                                        'vigencia' => 'El documento está vigente',
                                        'validez' => 'La documentación es válida para la revisión'
                                    ] as $k => $label): ?>

                                        <label>

                                            <input
                                                type="checkbox"
                                                name="<?= e($k) ?>"
                                                value="1"
                                                required
                                            >

                                            <?= e($label) ?>

                                        </label>

                                    <?php endforeach; ?>

                                </fieldset>

                                <button
                                    class="rev-btn approve"
                                    name="accion"
                                    value="aceptar"
                                >
                                    Aprobar y vincular propietario
                                </button>

                            </form>

                        <?php else: ?>

                            <p>
                                Esta solicitud no reúne los requisitos del nuevo sistema.
                                Puede rechazarse para que el interesado vuelva a solicitar.
                            </p>

                        <?php endif; ?>

                        <!-- Formulario de rechazo -->

                        <details>

                            <summary>Rechazar solicitud</summary>

                            <form
                                method="post"
                                action="procesar_solicitud.php"
                                class="rev-form"
                            >

                                <input
                                    type="hidden"
                                    name="csrf"
                                    value="<?= e($_SESSION['csrf_revision_solicitud']) ?>"
                                >

                                <input
                                    type="hidden"
                                    name="id_solicitud"
                                    value="<?= (int) $s['id_solicitud'] ?>"
                                >

                                <label>
                                    Motivo del rechazo

                                    <textarea
                                        name="motivo_rechazo"
                                        maxlength="2000"
                                        required
                                        rows="3"
                                    ></textarea>
                                </label>

                                <button
                                    class="rev-btn reject"
                                    name="accion"
                                    value="rechazar"
                                >
                                    Confirmar rechazo
                                </button>

                            </form>

                        </details>

                    <?php else: ?>

                        <!-- Información histórica de la revisión -->

                        <p>
                            Revisión: <?= e($s['fecha_revision'] ?? 'Sin registro histórico') ?>
                            · <?= e($s['revisor'] ?? 'Sin revisor registrado') ?>
                        </p>

                        <?php if ($s['id_minimarket']): ?>

                            <p>Minimarket #<?= (int) $s['id_minimarket'] ?></p>

                        <?php endif; ?>

                        <?php if ($s['motivo_rechazo']): ?>

                            <p>Motivo: <?= e($s['motivo_rechazo']) ?></p>

                        <?php endif; ?>

                    <?php endif; ?>

                </article>

            <?php endforeach; ?>

        </main>

    </div>

</body>

</html>