
<?php
session_start();

if (!isset($_SESSION["id_usuario"]) || $_SESSION["rol"] !== "admin") {
    header("Location: login.php");
    exit;
}

include('conexion.php');

$filtro = $_GET['rol'] ?? 'todos';

$rolesPermitidos = ['todos', 'cliente', 'trabajador', 'admin'];

if (!in_array($filtro, $rolesPermitidos, true)) {
    $filtro = 'todos';
}

$sql = "SELECT
            u.id_usuario,
            u.nombre,
            u.rut,
            u.gmail,
            u.rol,
            m.nombre AS nombre_minimarket
        FROM usuarios u
        LEFT JOIN minimarkets m
            ON u.id_minimarket = m.id_minimarket";

if ($filtro !== 'todos') {
    $sql .= " WHERE u.rol = ?";
}

$sql .= " ORDER BY u.id_usuario DESC";

if ($filtro !== 'todos') {
    $stmt = mysqli_prepare($conexion, $sql);
    mysqli_stmt_bind_param($stmt, "s", $filtro);
    mysqli_stmt_execute($stmt);
    $resultado = mysqli_stmt_get_result($stmt);
} else {
    $resultado = mysqli_query($conexion, $sql);
}

if (!$resultado) {
    die("Error al consultar los usuarios.");
}
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="css/admin.css">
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
        <a href="cerrar_sesion.php" class="logout-admin">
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

            <a href="usuarios_admin.php?rol=admin"
            class="<?= $filtro === 'admin' ? 'filtro-activo' : '' ?>">
                Administradores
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
                                <?= htmlspecialchars(
                                    $usuario['nombre_minimarket'] ?? 'Sin asignar'
                                ) ?>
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
mysqli_free_result($resultado);
?>
