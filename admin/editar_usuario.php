<?php
session_start();

if (!isset($_SESSION["id_usuario"]) || $_SESSION["rol"] !== "admin") {
    header("Location: ../login.php");
    exit;
}

require_once __DIR__ . "/../conexion.php";

$id = filter_input(INPUT_GET, "id", FILTER_VALIDATE_INT);

if (!$id || $id <= 0) {
    die("ID de usuario no válido.");
}

// Obtener información del usuario
$sql = "SELECT * FROM usuarios WHERE id_usuario = ?";
$stmt = $conexion->prepare($sql);
$stmt->bind_param("i", $id);
$stmt->execute();

$resultado = $stmt->get_result();
$usuario = $resultado->fetch_assoc();
$stmt->close();

if (!$usuario) {
    die("El usuario no existe.");
}

// Obtener minimarkets activos
$sql = "SELECT id_minimarket, nombre
        FROM minimarkets
        WHERE actividad = 1
        ORDER BY nombre ASC";

$minimarkets = $conexion->query($sql);

$mensaje = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $nombre = trim($_POST["nombre"] ?? "");
    $rut = $usuario["rut"];
    $gmail = trim($_POST["gmail"] ?? "");
    $rol = $_POST["rol"] ?? "";
    $nueva_clave = $_POST["contrasena"] ?? "";
    $id_minimarket = $_POST["id_minimarket"] ?? "";

    $rolesPermitidos = ["cliente", "trabajador", "repartidor", "admin"];

    if ($nombre === "" || $rut === "" || $gmail === "") {
        $mensaje = "Completa todos los campos obligatorios.";

    } elseif (!filter_var($gmail, FILTER_VALIDATE_EMAIL)) {
        $mensaje = "El correo electrónico no es válido.";

    } elseif (!in_array($rol, $rolesPermitidos, true)) {
        $mensaje = "El rol seleccionado no es válido.";

    } elseif ($nueva_clave !== "" && strlen($nueva_clave) < 8) {
        $mensaje = "La contraseña debe tener al menos 8 caracteres.";

    } else {

        // Comprobar si el correo o RUT pertenecen a otro usuario
        $sql = "SELECT id_usuario FROM usuarios
                WHERE gmail = ?
                AND id_usuario != ?";

        $stmt = $conexion->prepare($sql);
        $stmt->bind_param("si", $gmail, $id);
        $stmt->execute();

        $duplicado = $stmt->get_result()->num_rows > 0;
        $stmt->close();

        if ($duplicado) {
            $mensaje = "El correo o RUT ya pertenece a otro usuario.";

        } else {

            // Los trabajadores necesitan un minimarket
            if (in_array($rol, ["trabajador", "repartidor"], true)) {

                $id_minimarket = filter_var(
                    $id_minimarket,
                    FILTER_VALIDATE_INT
                );

                if (!$id_minimarket) {
                    $mensaje = "Debes seleccionar un minimarket.";
                } else {
                    $sql = "SELECT id_minimarket FROM minimarkets
                            WHERE id_minimarket = ? AND actividad = 1";

                    $stmt = $conexion->prepare($sql);
                    $stmt->bind_param("i", $id_minimarket);
                    $stmt->execute();

                    $existe = $stmt->get_result()->num_rows > 0;
                    $stmt->close();

                    if (!$existe) {
                        $mensaje = "El minimarket seleccionado no está disponible.";
                    }
                }

            } else {
                $id_minimarket = null;
            }

            // Evitar dejar el sistema sin administradores activos
            if ($mensaje === "" &&
                $usuario["rol"] === "admin" &&
                $rol !== "admin" &&
                $usuario["activo"] == 1) {

                $sql = "SELECT COUNT(*) AS total
                        FROM usuarios
                        WHERE rol = 'admin' AND activo = 1";

                $resultadoAdmin = $conexion->query($sql);
                $totalAdmin = $resultadoAdmin->fetch_assoc()["total"];

                if ($totalAdmin <= 1) {
                    $mensaje = "No puedes quitar el rol al último administrador activo.";
                }
            }

            if ($mensaje === "") {

                if ($nueva_clave !== "") {

                    $hash = password_hash(
                        $nueva_clave,
                        PASSWORD_DEFAULT
                    );

                    $sql = "UPDATE usuarios
                            SET nombre = ?, rut = ?, gmail = ?,
                                contrasena = ?, rol = ?, id_minimarket = ?
                            WHERE id_usuario = ?";

                    $stmt = $conexion->prepare($sql);
                    $stmt->bind_param(
                        "sssssii",
                        $nombre,
                        $rut,
                        $gmail,
                        $hash,
                        $rol,
                        $id_minimarket,
                        $id
                    );

                } else {

                    $sql = "UPDATE usuarios
                            SET nombre = ?, gmail = ?,
                                rol = ?, id_minimarket = ?
                            WHERE id_usuario = ?";

                    $stmt = $conexion->prepare($sql);

                    $stmt->bind_param(
                        "sssii",
                        $nombre,
                        $gmail,
                        $rol,
                        $id_minimarket,
                        $id
                    );
                }

                if ($stmt->execute()) {
                    $stmt->close();

                    header("Location: usuarios_admin.php?actualizado=1");
                    exit;

                } else {
                    $mensaje = "Error al actualizar el usuario.";
                    $stmt->close();
                }
            }
        }
    }
}
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Editar usuario - MiniAppKet</title>
    <link rel="stylesheet" href="../css/admin.css">
</head>

<body>

<main class="contenido-admin">

    <h1>Editar usuario</h1>

    <?php if ($mensaje !== ""): ?>
        <p><?= htmlspecialchars($mensaje) ?></p>
    <?php endif; ?>

    <form method="POST">

        <label>Nombre</label>
        <input type="text" name="nombre"
               value="<?= htmlspecialchars($_POST["nombre"] ?? $usuario["nombre"]) ?>"
               required>

        <label>RUT</label>
        <input type="text"
            value="<?= htmlspecialchars($usuario["rut"]) ?>"
            readonly>

        <label>Correo electrónico</label>
        <input type="email" name="gmail"
               value="<?= htmlspecialchars($_POST["gmail"] ?? $usuario["gmail"]) ?>"
               required>

        <label>Rol</label>
        <select name="rol" id="rol" required>
            <?php
            $rolActual = $_POST["rol"] ?? $usuario["rol"];
            ?>
            <option value="cliente" <?= $rolActual === "cliente" ? "selected" : "" ?>>
                Cliente
            </option>

            <option value="trabajador" <?= $rolActual === "trabajador" ? "selected" : "" ?>>
                Trabajador
            </option>

            <option value="repartidor" <?= $rolActual === "repartidor" ? "selected" : "" ?>>Repartidor</option>
            <option value="admin" <?= $rolActual === "admin" ? "selected" : "" ?>>
                Administrador
            </option>
        </select>

        <label>Minimarket asociado</label>
        <select name="id_minimarket" id="id_minimarket">
            <option value="">Sin asignar</option>

            <?php while ($m = $minimarkets->fetch_assoc()): ?>
                <?php
                $seleccionado = $_POST["id_minimarket"]
                    ?? $usuario["id_minimarket"];
                ?>
                <option value="<?= $m["id_minimarket"] ?>"
                    <?= (string)$seleccionado === (string)$m["id_minimarket"]
                        ? "selected" : "" ?>>
                    <?= htmlspecialchars($m["nombre"]) ?>
                </option>
            <?php endwhile; ?>
        </select>

        <label>Nueva contraseña</label>
        <input type="password" name="contrasena"
               placeholder="Dejar vacío para conservar la actual">

        <button type="submit">Guardar cambios</button>

        <a href="usuarios_admin.php">Volver</a>

    </form>

</main>

</body>
</html>
