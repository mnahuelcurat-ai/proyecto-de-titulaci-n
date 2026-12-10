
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

include("conexion.php");
include("includes/verificar_rut.php");

if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

$mensaje = "";
$tipo_mensaje = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    if (
        !isset($_POST["csrf_token"]) ||
        !hash_equals($_SESSION["csrf_token"], $_POST["csrf_token"])
    ) {
        exit("Solicitud no válida.");
    }

    $nombre = trim($_POST["nombre"] ?? "");
    $rut_ingresado = trim($_POST["rut"] ?? "");
    $gmail = trim($_POST["gmail"] ?? "");
    $contrasena = $_POST["contrasena"] ?? "";
    $confirmar = $_POST["confirmar_contrasena"] ?? "";

    $rut = normalizarRutValido($rut_ingresado);

    if (
        $nombre === "" ||
        $gmail === "" ||
        $contrasena === "" ||
        $confirmar === ""
    ) {
        $mensaje = "Completa todos los campos.";
    } elseif ($rut === false) {
        $mensaje = "El RUT ingresado no es válido.";
    } elseif (!filter_var($gmail, FILTER_VALIDATE_EMAIL)) {
        $mensaje = "Ingresa un correo electrónico válido.";
    } elseif (strlen($contrasena) < 8) {
        $mensaje = "La contraseña debe tener al menos 8 caracteres.";
    } elseif ($contrasena !== $confirmar) {
        $mensaje = "Las contraseñas no coinciden.";
    } else {

        // Comprobar que el minimarket 1 exista y esté activo
        $consulta_minimarket = $conexion->prepare(
            "SELECT id_minimarket FROM minimarkets
             WHERE id_minimarket = 1 AND actividad = 1"
        );

        $consulta_minimarket->execute();
        $existe_minimarket = $consulta_minimarket->get_result()->num_rows > 0;
        $consulta_minimarket->close();

        if (!$existe_minimarket) {
            $mensaje = "El minimarket 1 no existe o está desactivado.";
        } else {

            // Comprobar si el RUT o correo ya están registrados
            $consulta = $conexion->prepare(
                "SELECT id_usuario FROM usuarios
                 WHERE rut = ? OR gmail = ?"
            );

            $consulta->bind_param("ss", $rut, $gmail);
            $consulta->execute();

            $duplicado = $consulta->get_result()->num_rows > 0;
            $consulta->close();

            if ($duplicado) {
                $mensaje = "El RUT o correo ya están registrados.";
            } else {

                $hash = password_hash($contrasena, PASSWORD_DEFAULT);

                $sql = "INSERT INTO usuarios
                        (nombre, rut, gmail, contrasena, rol,
                         id_minimarket, activo)
                        VALUES (?, ?, ?, ?, 'trabajador', 1, 1)";

                $stmt = $conexion->prepare($sql);
                $stmt->bind_param(
                    "ssss",
                    $nombre,
                    $rut,
                    $gmail,
                    $hash
                );

                if ($stmt->execute()) {
                    $mensaje = "¡Trabajador creado correctamente para el minimarket 1!";
                    $tipo_mensaje = "exito";
                } else {
                    $mensaje = "No se pudo crear el trabajador: " . $stmt->error;
                }

                $stmt->close();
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
    <title>Crear trabajador | MiniAppKet</title>
</head>
<body>

    <h1>Crear credencial de trabajador</h1>

    <p>Minimarket asignado: <strong>ID 1</strong></p>

    <?php if ($mensaje !== ""): ?>
        <p><?php echo htmlspecialchars($mensaje); ?></p>
    <?php endif; ?>

    <form method="POST">

        <input
            type="hidden"
            name="csrf_token"
            value="<?php echo htmlspecialchars($_SESSION["csrf_token"]); ?>"
        >

        <label for="nombre">Nombre completo</label>
        <input type="text" id="nombre" name="nombre" maxlength="150" required>

        <br><br>

        <label for="rut">RUT</label>
        <input type="text" id="rut" name="rut" placeholder="12345678-9" required>

        <br><br>

        <label for="gmail">Correo electrónico</label>
        <input type="email" id="gmail" name="gmail" required>

        <br><br>

        <label for="contrasena">Contraseña</label>
        <input type="password" id="contrasena" name="contrasena" minlength="8" required>

        <br><br>

        <label for="confirmar_contrasena">Confirmar contraseña</label>
        <input type="password" id="confirmar_contrasena"
               name="confirmar_contrasena" minlength="8" required>

        <br><br>

        <button type="submit">Crear trabajador</button>

    </form>

    <br>

    <a href="admin/admin.php">Volver al panel de administración</a>

</body>
</html>
