
<?php
session_start();

if (!isset($_SESSION["id_usuario"]) || $_SESSION["rol"] !== "admin") {
    header("Location: login.php");
    exit;
}

// Generar token de seguridad CSRF
if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

require_once __DIR__ . "/../conexion.php";

$filtro = $_GET['rol'] ?? 'todos';
$estado = $_GET['estado'] ?? 'todos';
$estadosPermitidos = ['todos', 'activos', 'inactivos'];

if (!in_array($estado, $estadosPermitidos, true)) {
    $estado = 'todos';
}

$rolesPermitidos = ['todos', 'cliente', 'trabajador', 'repartidor', 'admin'];

if (!in_array($filtro, $rolesPermitidos, true)) {
    $filtro = 'todos';
}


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

// Preparar filtros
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

// Agregar condiciones
if (!empty($condiciones)) {
    $sql .= " WHERE " . implode(" AND ", $condiciones);
}

$sql .= " ORDER BY u.id_usuario DESC";

// Ejecutar consulta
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

$resultado = $stmt->get_result();
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="../css/admin.css">
    <title>Usuarios registrados - MiniAppKet</title>
</head>

<body>
<div class="panel-admin">

    <nav class="navbar-admin">
        <h2>MiniAppKet Admin</h2>

        <a href="admin.php">Inicio</a>
        <a href="solicitudes_minimarket.php">Solicitudes</a>
        <a href="minimarkets_admin.php">Minimarkets registrados</a>
        <a href="usuarios_admin.php">Usuarios</a>
        <a href="../cerrar_sesion.php" class="logout-admin">
            Cerrar sesión
        </a>
    </nav>

    <main class="contenido-admin">
        <div class="filtros-usuarios">
            <a href="usuarios_admin.php?rol=todos"
            class="<?= $filtro === 'todos' ? 'filtro-activo' : '' ?>">
                Todos
            </a>

            <a href="usuarios_admin.php?rol=cliente"
            class="<?= $filtro === 'cliente' ? 'filtro-activo' : '' ?>">
                Clientes
            </a>

            <a href="usuarios_admin.php?rol=trabajador"
            class="<?= $filtro === 'trabajador' ? 'filtro-activo' : '' ?>">
                Trabajadores
            </a>

            <a href="usuarios_admin.php?rol=repartidor" class="<?= $filtro === 'repartidor' ? 'filtro-activo' : '' ?>">Repartidores</a>
            <a href="usuarios_admin.php?rol=admin"
            class="<?= $filtro === 'admin' ? 'filtro-activo' : '' ?>">
                Administradores
            </a>
        </div>
        <div class="filtros-usuarios">

            <a href="usuarios_admin.php?rol=<?= urlencode($filtro) ?>&estado=todos"
            class="<?= $estado === 'todos' ? 'filtro-activo' : '' ?>">
                Todos
            </a>

            <a href="usuarios_admin.php?rol=<?= urlencode($filtro) ?>&estado=activos"
            class="<?= $estado === 'activos' ? 'filtro-activo' : '' ?>">
                Activos
            </a>

            <a href="usuarios_admin.php?rol=<?= urlencode($filtro) ?>&estado=inactivos"
            class="<?= $estado === 'inactivos' ? 'filtro-activo' : '' ?>">
                Inactivos
            </a>

        </div>

<div class="tabla-usuarios">
    <table>
        <thead>
            <tr>
                <th>ID</th>
                <th>Nombre</th>
                <th>RUT</th>
                <th>Correo electrónico</th>
                <th>Rol</th>
                <th>Minimarket</th>
                <th>Estado</th>
                <th>Acciones</th>
            </tr>
        </thead>

        <tbody>
            <?php while ($usuario = mysqli_fetch_assoc($resultado)) { ?>
                <tr>
                    <td><?= htmlspecialchars($usuario['id_usuario']) ?></td>

                    <td><?= htmlspecialchars($usuario['nombre']) ?></td>

                    <td><?= htmlspecialchars($usuario['rut']) ?></td>

                    <td><?= htmlspecialchars($usuario['gmail']) ?></td>

                    <td><?= htmlspecialchars($usuario['rol']) ?></td>

                    <td>
                        <?= htmlspecialchars($usuario['nombre_minimarket'] ?? '—') ?>
                    </td>

                    <td>
                        <?php if ($usuario['activo'] == 1) { ?>
                            <span class="estado activo">Activo</span>
                        <?php } else { ?>
                            <span class="estado inactivo">Inactivo</span>
                        <?php } ?>
                    </td>

                    <td class="acciones-usuario">

                        <a href="editar_usuario.php?id=<?= (int)$usuario['id_usuario'] ?>"
                           class="btn-editar">
                            Editar
                        </a>

                        <form action="eliminar_usuario.php"
                              method="POST"
                              onsubmit="return confirm('¿Estás seguro de que deseas <?= $usuario['activo'] == 1 ? 'desactivar' : 'reactivar' ?> esta cuenta?');">

                            <input type="hidden"
                                   name="id"
                                   value="<?= (int)$usuario['id_usuario'] ?>">

                            <input type="hidden"
                                   name="csrf_token"
                                   value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">

                            <button
                                type="submit"
                                class="<?= $usuario['activo'] == 1 ? 'btn-desactivar' : 'btn-activar' ?>">
                                <?= $usuario['activo'] == 1 ? 'Desactivar' : 'Reactivar' ?>
                            </button>

                        </form>

                    </td>
                </tr>
            <?php } ?>
        </tbody>
    </table>
</div>


    </main>
</div>
</body>
</html>

<?php
$resultado->free();
$stmt->close();
?>