<?php

require __DIR__ . "/usuarios_seguridad.php";

// Obtener y validar los filtros seleccionados
$filtro = $_GET['rol'] ?? 'todos';
$estado = $_GET['estado'] ?? 'todos';

$estadosPermitidos = [
    'todos',
    'activos',
    'inactivos'
];

if (!in_array($estado, $estadosPermitidos, true)) {
    $estado = 'todos';
}

$rolesPermitidos = [
    'todos',
    'cliente',
    'trabajador',
    'repartidor',
    'dueno',
    'admin'
];

if (!in_array($filtro, $rolesPermitidos, true)) {
    $filtro = 'todos';
}

// Consulta base de usuarios y minimarkets asociados
$sql = "SELECT
            u.id_usuario,
            u.nombre,
            u.rut,
            u.gmail,
            u.rol,
            u.activo,
            u.id_minimarket,
            m.nombre AS nombre_minimarket
        FROM usuarios u
        LEFT JOIN minimarkets m
            ON u.id_minimarket = m.id_minimarket";

// Preparar los filtros de búsqueda
$condiciones = [];
$parametros = [];
$tipos = "";

// Filtrar por rol
if ($filtro !== 'todos') {
    $condiciones[] = "u.rol = ?";
    $parametros[] = $filtro;
    $tipos .= "s";
}

// Filtrar por estado
if ($estado === 'activos') {

    $condiciones[] = "u.activo = 1";

} elseif ($estado === 'inactivos') {

    $condiciones[] = "u.activo = 0";
}

// Buscar por nombre, correo, RUT o minimarket
$buscar = is_string($_GET['buscar'] ?? null)
    ? trim($_GET['buscar'])
    : '';

if ($buscar !== '') {

    $condiciones[] = "(
        u.nombre LIKE ?
        OR u.gmail LIKE ?
        OR u.rut LIKE ?
        OR m.nombre LIKE ?
    )";

    $patron = '%' . $buscar . '%';

    array_push($parametros, $patron, $patron, $patron, $patron);

    $tipos .= 'ssss';
}

// Agregar las condiciones a la consulta
if (!empty($condiciones)) {
    $sql .= " WHERE " . implode(" AND ", $condiciones);
}

$sql .= " ORDER BY u.id_usuario DESC";

// Preparar y ejecutar la consulta
$stmt = $conexion->prepare($sql);

if (!$stmt) {
    die("Error al preparar la consulta: " . $conexion->error);
}

if (!empty($parametros)) {
    $stmt->bind_param($tipos, ...$parametros);
}

if (!$stmt->execute()) {
    die("Error al ejecutar la consulta: " . $stmt->error);
}

$filas = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

// Configurar la paginación
$paginas = max(1, (int) ceil(count($filas) / 15));

$pagina = min(
    $paginas,
    max(1, (int) ($_GET['pagina'] ?? 1))
);

// Nombres de los roles para su presentación
$roles = [
    'todos' => 'Todos',
    'cliente' => 'Cliente',
    'trabajador' => 'Trabajador',
    'repartidor' => 'Repartidor',
    'dueno' => 'Dueño',
    'admin' => 'Administrador'
];

// Recuperar el mensaje de la operación anterior
$mensaje = $_SESSION['usuarios_mensaje'] ?? null;

unset($_SESSION['usuarios_mensaje']);

// Obtener las estadísticas generales de usuarios
$totales = $conexion->query(
    "SELECT
        COUNT(*) total,
        COALESCE(SUM(activo = 1), 0) activos,
        COALESCE(SUM(rol = 'dueno'), 0) duenos
     FROM usuarios"
)->fetch_assoc();

?>

<!DOCTYPE html>
<html lang="es">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <title>Usuarios | MiniAppKet</title>

    <link rel="stylesheet" href="../css/variables.css">
    <link rel="stylesheet" href="../css/paneles.css">
    <link rel="stylesheet" href="../css/usuarios-admin.css">

</head>

<body>

    <div class="panel-layout">

        <?php require __DIR__ . '/usuarios_sidebar.php'; ?>

        <main class="panel-main">

            <section class="panel-hero">

                <p class="panel-kicker">ADMINISTRACIÓN GENERAL</p>

                <h1>Usuarios registrados</h1>

                <p>Supervisa las cuentas de MiniAppKet.</p>

            </section>

            <!-- Mensajes de las operaciones -->

            <?php if ($mensaje): ?>

                <p
                    role="status"
                    class="ua-msg <?= $mensaje[1] ? 'ua-error' : '' ?>"
                >
                    <?= e($mensaje[0]) ?>
                </p>

            <?php endif; ?>

            <!-- Estadísticas generales -->

            <div class="ua-stats">

                <?php foreach ([
                    'total' => 'Usuarios',
                    'activos' => 'Activos',
                    'duenos' => 'Dueños'
                ] as $k => $v): ?>

                    <div>

                        <span><?= e($v) ?></span>

                        <strong><?= e($totales[$k]) ?></strong>

                    </div>

                <?php endforeach; ?>

            </div>

            <!-- Filtros de búsqueda -->

            <form class="ua-filtros" method="get">

                <label>
                    Buscar

                    <input
                        name="buscar"
                        value="<?= e($buscar) ?>"
                        placeholder="Nombre, RUT, correo o comercio"
                    >
                </label>

                <label>
                    Rol

                    <select name="rol">

                        <?php foreach ($roles as $k => $v): ?>

                            <option
                                value="<?= e($k) ?>"
                                <?= $filtro === $k ? 'selected' : '' ?>
                            >
                                <?= e($v) ?>
                            </option>

                        <?php endforeach; ?>

                    </select>
                </label>

                <label>
                    Estado

                    <select name="estado">

                        <?php foreach ($estadosPermitidos as $v): ?>

                            <option <?= $estado === $v ? 'selected' : '' ?>><?= e($v) ?></option>

                        <?php endforeach; ?>

                    </select>
                </label>

                <button>Filtrar</button>

                <a href="usuarios_admin.php">Limpiar</a>

            </form>

            <!-- Listado de usuarios registrados -->

            <div class="ua-tabla">

                <table>

                    <thead>

                        <tr>
                            <th>Usuario</th>
                            <th>RUT</th>
                            <th>Rol</th>
                            <th>Minimarket</th>
                            <th>Estado</th>
                            <th>Acciones</th>
                        </tr>

                    </thead>

                    <tbody>

                        <?php foreach (array_slice($filas, ($pagina - 1) * 15, 15) as $u): ?>

                            <tr>

                                <td>

                                    <strong><?= e($u['nombre']) ?></strong>

                                    <small><?= e($u['gmail']) ?></small>

                                </td>

                                <td><?= e($u['rut']) ?></td>

                                <td><?= e($roles[$u['rol']] ?? $u['rol']) ?></td>

                                <td><?= e($u['nombre_minimarket'] ?? '—') ?></td>

                                <td><?= $u['activo'] ? 'Activo' : 'Inactivo' ?></td>

                                <td>

                                    <a
                                        class="ua-btn"
                                        href="editar_usuario.php?id=<?= (int) $u['id_usuario'] ?>"
                                    >
                                        Editar
                                    </a>

                                    <!-- Cambio de estado de la cuenta -->

                                    <?php if (
                                        (int) $u['id_usuario'] !== $id_admin &&
                                        $u['rol'] !== 'dueno'
                                    ): ?>

                                        <form
                                            method="post"
                                            action="eliminar_usuario.php"
                                            onsubmit="return confirm('¿Confirmar cambio de estado?')"
                                        >

                                            <input
                                                type="hidden"
                                                name="id"
                                                value="<?= (int) $u['id_usuario'] ?>"
                                            >

                                            <input
                                                type="hidden"
                                                name="csrf_token"
                                                value="<?= e($_SESSION['csrf_token']) ?>"
                                            >

                                            <button class="ua-sec">
                                                <?= $u['activo'] ? 'Desactivar' : 'Reactivar' ?>
                                            </button>

                                        </form>

                                    <?php endif; ?>

                                </td>

                            </tr>

                        <?php endforeach; ?>

                        <?php if (!$filas): ?>

                            <tr>
                                <td colspan="6">No se encontraron usuarios.</td>
                            </tr>

                        <?php endif; ?>

                    </tbody>

                </table>

            </div>

            <!-- Cantidad de resultados y página actual -->

            <p>
                <?= count($filas) ?> resultados
                · Página <?= $pagina ?> de <?= $paginas ?>
            </p>

            <!-- Paginación del listado -->

            <div class="ua-pages">

                <?php foreach ([
                    $pagina - 1 => 'Anterior',
                    $pagina + 1 => 'Siguiente'
                ] as $n => $texto): ?>

                    <?php if ($n >= 1 && $n <= $paginas): ?>

                        <a
                            class="ua-btn"
                            href="?<?= e(http_build_query([
                                'rol' => $filtro,
                                'estado' => $estado,
                                'buscar' => $buscar,
                                'pagina' => $n
                            ])) ?>"
                        >
                            <?= e($texto) ?>
                        </a>

                    <?php endif; ?>

                <?php endforeach; ?>

            </div>

        </main>

    </div>

</body>

</html>