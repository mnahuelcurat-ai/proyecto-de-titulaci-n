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

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    header("Location: minimarkets_admin.php");
    exit;
}

require_once __DIR__ . "/../conexion.php";

$id_minimarket = filter_input(
    INPUT_POST,
    "id_minimarket",
    FILTER_VALIDATE_INT
);

$accion = $_POST["accion"] ?? "";

if (
    !$id_minimarket ||
    $id_minimarket < 1 ||
    !in_array($accion, ["activar", "desactivar"], true)
) {
    header("Location: minimarkets_admin.php");
    exit;
}

$actividad = ($accion === "activar") ? 1 : 0;

$sql = "UPDATE minimarkets
        SET actividad = ?
        WHERE id_minimarket = ?";

$stmt = $conexion->prepare($sql);
$stmt->bind_param("ii", $actividad, $id_minimarket);

if ($stmt->execute()) {
    $stmt->close();

    header("Location: minimarkets_admin.php?estado_actualizado=1");
    exit;
}

$stmt->close();

header("Location: minimarkets_admin.php?error_estado=1");
exit;
?>