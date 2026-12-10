
<?php
session_start();

if (!isset($_SESSION["id_usuario"]) || $_SESSION["rol"] !== "admin") {
    header("Location: ../login.php");
    exit;
}

require_once __DIR__ . "/../conexion.php";

// Solo aceptar solicitudes POST
if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    die("Solicitud no permitida.");
}

// Comprobar token CSRF
if (
    !isset($_POST["csrf_token"], $_SESSION["csrf_token"]) ||
    !hash_equals($_SESSION["csrf_token"], $_POST["csrf_token"])
) {
    die("Solicitud inválida. Actualiza la página e inténtalo nuevamente.");
}

// Obtener ID
$id = filter_input(INPUT_POST, "id", FILTER_VALIDATE_INT);

if (!$id || $id <= 0) {
    die("ID de usuario no válido.");
}

// Evitar modificar la propia cuenta
if ($id == $_SESSION["id_usuario"]) {
    die("No puedes desactivar tu propia cuenta.");
}

// Obtener usuario
$sql = "SELECT id_usuario, rol, activo
        FROM usuarios
        WHERE id_usuario = ?";

$stmt = $conexion->prepare($sql);
$stmt->bind_param("i", $id);
$stmt->execute();

$usuario = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$usuario) {
    die("El usuario no existe.");
}

// Determinar nuevo estado
if ($usuario["activo"] == 1) {

    // Proteger al último administrador
    if ($usuario["rol"] === "admin") {

        $sql = "SELECT COUNT(*) AS total
                FROM usuarios
                WHERE rol = 'admin' AND activo = 1";

        $resultado = $conexion->query($sql);
        $totalAdmin = $resultado->fetch_assoc()["total"];

        if ($totalAdmin <= 1) {
            die("No puedes desactivar al último administrador activo.");
        }
    }

    $nuevoEstado = 0;

} else {
    $nuevoEstado = 1;
}

// Actualizar cuenta
$sql = "UPDATE usuarios SET activo = ?
        WHERE id_usuario = ?";

$stmt = $conexion->prepare($sql);
$stmt->bind_param("ii", $nuevoEstado, $id);

if ($stmt->execute()) {
    $stmt->close();

    header("Location: usuarios_admin.php?actualizado=1");
    exit;
}

$stmt->close();
die("Error al actualizar el estado del usuario.");
?>
