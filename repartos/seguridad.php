<?php

session_start();

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

require_once __DIR__ . '/../conexion.php';


// Escapar contenido antes de mostrarlo en HTML
function e($v) {

    return htmlspecialchars(
        (string) $v,
        ENT_QUOTES,
        'UTF-8'
    );
}


// Preparar y ejecutar una consulta
function consulta_r($sql, $tipos, ...$args) {

    global $conexion;

    $s = $conexion->prepare($sql);

    $s->bind_param($tipos, ...$args);
    $s->execute();

    return $s;
}


// Obtener todas las filas de una consulta
function filas_r($sql, $tipos, ...$args) {

    $s = consulta_r($sql, $tipos, ...$args);

    $r = $s->get_result()->fetch_all(MYSQLI_ASSOC);

    $s->close();

    return $r;
}


// Obtener el identificador del usuario
$uid = (int) ($_SESSION['id_usuario'] ?? 0);

// Consultar los permisos y la vinculación del usuario
$u = filas_r(
    "SELECT
        u.rol,
        u.id_minimarket
    FROM usuarios u
    JOIN minimarkets m
        ON m.id_minimarket = u.id_minimarket
    WHERE u.id_usuario = ?
        AND u.activo = 1
        AND u.rol IN ('trabajador', 'repartidor', 'dueno')
        AND m.actividad = 1",
    'i',
    $uid
)[0] ?? null;

// Comprobar que la cuenta y su rol continúen habilitados
if (
    !$u ||
    $u['rol'] !== ($_SESSION['rol'] ?? '')
) {
    http_response_code(403);
    exit('Acceso no autorizado.');
}

// Obtener el minimarket y el rol del usuario
$local = (int) $u['id_minimarket'];
$rol = $u['rol'];

// Generar el token de seguridad CSRF
if (empty($_SESSION['csrf_repartos'])) {
    $_SESSION['csrf_repartos'] = bin2hex(random_bytes(32));
}


// Validar las solicitudes POST y su token de seguridad
function post_r() {

    if (
        $_SERVER['REQUEST_METHOD'] !== 'POST' ||
        !is_string($_POST['csrf'] ?? null) ||
        !hash_equals($_SESSION['csrf_repartos'], $_POST['csrf'])
    ) {
        http_response_code(403);
        exit('Solicitud inválida.');
    }
}


// Obtener el nombre descriptivo del estado del reparto
function estado_r($estado) {

    return [
        'asignado' => 'Por iniciar',
        'en_reparto' => 'En camino',
        'entregado' => 'Entregado',
        'cancelado' => 'Cancelado'
    ][$estado] ?? $estado;
}


// Generar el encabezado común para los tres roles operativos
function cab_r(
    $titulo,
    $descripcion = 'Organiza y consulta las entregas del minimarket.'
) {

    global $rol;

    $prefijo = '../';
    $seccion = 'repartos';

    ?>

    <!doctype html>
    <html lang="es">

    <head>

        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">

        <title><?= e($titulo) ?> | MiniAppKet</title>

        <link rel="icon" href="../assets/img/identidad/favicon.svg">

        <link rel="stylesheet" href="../css/variables.css">
        <link rel="stylesheet" href="../css/paneles.css">
        <link rel="stylesheet" href="../css/repartos.css">

        <script defer src="../js/repartos.js"></script>

    </head>

    <body>

        <div class="panel-layout">

            <!-- Menú lateral según el rol del usuario -->
            <?php if ($rol !== 'repartidor'): ?>

                <?php require __DIR__ . '/../includes/sidebar_trabajador.php'; ?>

            <?php else: ?>

                <aside class="panel-sidebar">

                    <a class="panel-brand" href="../index.php">

                        <img
                            src="../assets/img/identidad/favicon.svg"
                            alt=""
                        >

                        <span>MiniApp<b>Ket</b></span>

                    </a>

                    <p class="panel-side-label">Repartidor</p>

                    <nav class="panel-nav">

                        <a href="../panel_repartidor.php">
                            Mi panel
                        </a>

                        <a
                            href="mis_repartos.php"
                            aria-current="page"
                        >
                            Mis repartos
                        </a>

                    </nav>

                    <div class="panel-side-bottom">

                        <a href="../index.php">
                            Ir a la tienda
                        </a>

                        <a href="../mi_cuenta.php">
                            Mi cuenta
                        </a>

                        <a href="../cerrar_sesion.php">
                            Cerrar sesión
                        </a>

                    </div>

                </aside>

            <?php endif; ?>

            <main class="panel-main rep-main">

                <!-- Encabezado del espacio de trabajo -->
                <header class="panel-top">

                    <span>Espacio de trabajo / Repartos</span>

                    <strong>
                        <?= e($_SESSION['nombre'] ?? '') ?>
                    </strong>

                </header>

                <section class="panel-hero">

                    <p class="panel-kicker">
                        MINIAPPKET · DELIVERY
                    </p>

                    <h1><?= e($titulo) ?></h1>

                    <p><?= e($descripcion) ?></p>

                </section>

    <?php

    // Mostrar el mensaje de la última operación
    if (isset($_SESSION['mensaje_reparto'])) {

        $mensaje = $_SESSION['mensaje_reparto'];

        $clase = in_array(
            $mensaje,
            [
                'Estado actualizado.',
                'Reparto asignado correctamente.'
            ],
            true
        ) ? 'exito' : 'error';

        echo '<p role="status" class="rep-aviso '
            . $clase . '">'
            . e($mensaje)
            . '</p>';

        unset($_SESSION['mensaje_reparto']);
    }
}


// Generar el pie de página y cerrar la estructura HTML
function fin_r() {

    echo '<footer class="panel-footer">
                MiniAppKet · Compra libre, seguro y desde casa.
            </footer>

        </main>
    </div>
    </body>
    </html>';
}


// Generar el campo oculto de seguridad para los formularios
function token_r() {

    echo '<input type="hidden" name="csrf" value="'
        . e($_SESSION['csrf_repartos'])
        . '">';
}