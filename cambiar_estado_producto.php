<?php
require __DIR__ . "/includes/productos_trabajador.php";
// Comprobar que la solicitud sea POST
if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    header("Location: gestionar_productos.php");
    exit;
}

// Verificar token CSRF
if (
    !is_string($_POST["csrf_token"] ?? null) ||
    !hash_equals($_SESSION["csrf_token"] ?? "", $_POST["csrf_token"])
) {
    exit("Solicitud no válida. Recarga la página e inténtalo nuevamente.");
}



$id_producto = filter_input(INPUT_POST, "id_producto", FILTER_VALIDATE_INT);
$actividad = filter_input(INPUT_POST, "actividad", FILTER_VALIDATE_INT);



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

$cambiado = $stmt->affected_rows > 0;
$stmt->close();
notificar($cambiado ? 'exito' : 'info', 'Estado del producto', $cambiado ? 'Estado actualizado correctamente.' : 'No se realizaron cambios.');

header("Location: gestionar_productos.php");
exit;
