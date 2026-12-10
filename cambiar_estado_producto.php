
<?php
session_start();

if (
    !isset($_SESSION["id_usuario"]) ||
    !isset($_SESSION["rol"]) ||
    $_SESSION["rol"] !== "trabajador" ||
    !isset($_SESSION["id_minimarket"])
) {
    header("Location: login.php");
    exit;
}

// Comprobar que la solicitud sea POST
if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    header("Location: gestionar_productos.php");
    exit;
}

// Verificar token CSRF
if (
    !isset($_POST["csrf_token"]) ||
    !hash_equals($_SESSION["csrf_token"] ?? "", $_POST["csrf_token"])
) {
    exit("Solicitud no válida. Recarga la página e inténtalo nuevamente.");
}

include("conexion.php");

$id_producto = filter_input(INPUT_POST, "id_producto", FILTER_VALIDATE_INT);
$actividad = filter_input(INPUT_POST, "actividad", FILTER_VALIDATE_INT);

$id_minimarket = (int) $_SESSION["id_minimarket"];

if (
    !$id_producto ||
    !in_array($actividad, [0, 1], true)
) {
    exit("Datos inválidos.");
}

// Actualizar únicamente productos del minimarket del trabajador
$sql = "UPDATE productos
        SET actividad = ?
        WHERE id_producto = ?
        AND id_minimarket = ?";

$stmt = $conexion->prepare($sql);

$stmt->bind_param(
    "iii",
    $actividad,
    $id_producto,
    $id_minimarket
);

if (!$stmt->execute()) {
    exit("No se pudo actualizar el estado del producto.");
}

$stmt->close();

header("Location: gestionar_productos.php");
exit;
