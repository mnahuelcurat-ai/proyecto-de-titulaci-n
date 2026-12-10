<?php
session_start();

if (
    !isset($_SESSION["id_usuario"]) ||
    !isset($_SESSION["rol"]) ||
    $_SESSION["rol"] !== "admin"
) {
    header("Location: login.php");
    exit;
}

require_once __DIR__ . "/../conexion.php";

$sql = "SELECT
            m.id_minimarket,
            m.nombre,
            m.direccion,
            m.telefono,
            m.imagen,
            m.actividad,
            z.nombre AS nombre_zona
        FROM minimarkets m
        LEFT JOIN zona z ON m.id_zona = z.id
        ORDER BY m.id_minimarket DESC";

$resultado = $conexion->query($sql);

if (!$resultado) {
    die("Error al consultar los minimarkets.");
}
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Minimarkets registrados | MiniAppKet</title>

    <link rel="stylesheet" href="../css/admin.css">
</head>

<body>

<header class="encabezado-admin">
    <a href="admin.php" class="volver-admin">
        ← Volver al panel
    </a>

    <h1>Minimarkets registrados</h1>

    <a href="cerrar_sesion.php" class="cerrar-sesion">
        Cerrar sesión
    </a>
</header>

<div class="panel-admin">
    <nav class="navbar-admin">
        <h2>MiniAppKet Admin</h2>

        <a href="admin.php">Inicio</a>
        <a href="solicitudes_minimarket.php">Solicitudes</a>
        <a href="minimarkets_admin.php">Minimarkets registrados</a>
        <a href="usuarios_admin.php">Usuarios</a>
        <a href="../cerrar_sesion.php" class="logout-admin">Cerrar sesión</a>
    </nav>

<main class="contenedor-admin">

    <section class="introduccion-admin">
        <h2>Gestión de minimarkets</h2>

        <p>
            Consulta los negocios registrados en MiniAppKet
            y administra su información.
        </p>

        <div class="contador-minimarkets">
            <span>Total de minimarkets registrados</span>

            <strong><?php echo $resultado->num_rows; ?></strong>
        </div>
    </section>

    <section class="tabla-contenedor">

        <?php if ($resultado->num_rows > 0): ?>

            <div class="tabla-scroll">
                <table>
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Minimarket</th>
                            <th>Dirección</th>
                            <th>Zona</th>
                            <th>Teléfono</th>
                            <th>Estado</th>
                            <th>Acciones</th>
                            <th>Acciones</th>
                        </tr>
                    </thead>

                    <tbody>
                        <?php while ($minimarket = $resultado->fetch_assoc()): ?>

                            <tr>
                                <td>
                                    <?php echo (int)$minimarket["id_minimarket"]; ?>
                                </td>

                                <td class="nombre-minimarket">
                                    <div class="datos-minimarket">

                                        <?php if (!empty($minimarket["imagen"])): ?>
                                            <img
                                                src="../<?php echo htmlspecialchars($minimarket["imagen"]); ?>"
                                                alt=""
                                                class="imagen-minimarket"
                                            >
                                        <?php endif; ?>

                                        <span>
                                            <?php echo htmlspecialchars($minimarket["nombre"]); ?>
                                        </span>

                                    </div>
                                </td>

                                <td>
                                    <?php echo htmlspecialchars($minimarket["direccion"]); ?>
                                </td>

                                <td>
                                    <?php echo htmlspecialchars($minimarket["nombre_zona"] ?? "Sin zona"); ?>
                                </td>

                                <td>
                                    <?php echo htmlspecialchars($minimarket["telefono"] ?? "No registrado"); ?>
                                </td>

                                <td>
                                    <?php if ((int)$minimarket["actividad"] === 1): ?>
                                        <span class="estado activo">Activo</span>
                                    <?php else: ?>
                                        <span class="estado inactivo">Inactivo</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <a
                                        href="editar_minimarket.php?id=<?php echo (int)$minimarket['id_minimarket']; ?>"
                                        class="btn-editar"
                                    >
                                        Editar
                                    </a>
                                </td>
                                <td>
                                    <form action="cambiar_estado_minimarket.php" method="POST">
                                        <input
                                            type="hidden"
                                            name="id_minimarket"
                                            value="<?php echo (int)$minimarket['id_minimarket']; ?>"
                                        >

                                        <button
                                            type="submit"
                                            name="accion"
                                            value="<?php echo $minimarket['actividad'] == 1 ? 'desactivar' : 'activar'; ?>"
                                            class="<?php echo $minimarket['actividad'] == 1 ? 'btn-desactivar' : 'btn-activar'; ?>"
                                            onclick="return confirm('¿Estás seguro de cambiar el estado de este minimarket?');"
                                        >
                                            <?php echo $minimarket['actividad'] == 1 ? 'Desactivar' : 'Activar'; ?>
                                        </button>
                                    </form>
                                </td>
                            </tr>

                        <?php endwhile; ?>
                    </tbody>
                </table>
            </div>

        <?php else: ?>

            <div class="sin-minimarkets">
                <h3>No hay minimarkets registrados</h3>
                <p>Los negocios aprobados aparecerán aquí.</p>
            </div>

        <?php endif; ?>

    </section>

</main>

</body>
</html>