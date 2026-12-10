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

$id_minimarket = filter_input(INPUT_GET, "id", FILTER_VALIDATE_INT);

if (!$id_minimarket || $id_minimarket < 1) {
    header("Location: minimarkets_admin.php");
    exit;
}

$mensaje = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $nombre = trim($_POST["nombre"] ?? "");
    $direccion = trim($_POST["direccion"] ?? "");
    $id_zona = filter_input(INPUT_POST, "id_zona", FILTER_VALIDATE_INT);
    $telefono = trim($_POST["telefono"] ?? "");
    $radio_delivery = $_POST["radio_delivery"] ?? "";
    $tiempo_preparacion = $_POST["tiempo_preparacion"] ?? "";
    $monto_minimo_delivery = $_POST["monto_minimo_delivery"] ?? "";

    if (
        $nombre === "" ||
        $direccion === "" ||
        !$id_zona ||
        $radio_delivery === "" ||
        !is_numeric($radio_delivery) ||
        (float)$radio_delivery < 0 ||
        (float)$radio_delivery > 999.99 ||
        $tiempo_preparacion === "" ||
        !ctype_digit((string)$tiempo_preparacion) ||
        (int)$tiempo_preparacion < 0 ||
        $monto_minimo_delivery === "" ||
        !ctype_digit((string)$monto_minimo_delivery)
    ) {
        $mensaje = "Revisa los datos ingresados. Algunos valores no son válidos.";
    } else {
        
        $stmt = $conexion->prepare(
            "SELECT id FROM zona WHERE id = ?"
        );
        $stmt->bind_param("i", $id_zona);
        $stmt->execute();
        $zona_valida = $stmt->get_result()->num_rows > 0;
        $stmt->close();

        if (!$zona_valida) {
            $mensaje = "La zona seleccionada no existe.";
        } else {
            $sql = "UPDATE minimarkets
                    SET nombre = ?,
                        direccion = ?,
                        id_zona = ?,
                        telefono = ?,
                        radio_delivery = ?,
                        tiempo_preparacion = ?,
                        monto_minimo_delivery = ?
                    WHERE id_minimarket = ?";

            $stmt = $conexion->prepare($sql);
            $radio = (float)$radio_delivery;
            $tiempo = (int)$tiempo_preparacion;
            $monto = (int)$monto_minimo_delivery;

            $stmt->bind_param(
                "ssisiiii",
                $nombre,
                $direccion,
                $id_zona,
                $telefono,
                $radio,
                $tiempo,
                $monto,
                $id_minimarket
            );

            if ($stmt->execute()) {
                $stmt->close();
                header("Location: minimarkets_admin.php?actualizado=1");
                exit;
            } else {
                $mensaje = "No se pudieron guardar los cambios.";
                $stmt->close();
            }
        }
    }
}

$sql = "SELECT * FROM minimarkets WHERE id_minimarket = ?";
$stmt = $conexion->prepare($sql);
$stmt->bind_param("i", $id_minimarket);
$stmt->execute();
$resultado = $stmt->get_result();
$minimarket = $resultado->fetch_assoc();
$stmt->close();

if (!$minimarket) {
    header("Location: minimarkets_admin.php");
    exit;
}

$zonas = $conexion->query(
    "SELECT id, nombre FROM zona ORDER BY nombre ASC"
);
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Editar minimarket | MiniAppKet</title>
    <link rel="stylesheet" href="../css/admin.css">
</head>
<body>

<header class="encabezado-edicion">
    <a href="minimarkets_admin.php">← Volver a los minimarkets</a>
    <h1>Editar minimarket</h1>
    <a href="cerrar_sesion.php">Cerrar sesión</a>
</header>

<main class="contenedor-edicion">
    <section class="formulario-edicion">
        <h2>
            <?php echo htmlspecialchars($minimarket["nombre"]); ?>
        </h2>

        <p class="descripcion-formulario">
            Modifica la información del negocio y guarda los cambios.
        </p>

        <?php if ($mensaje !== ""): ?>
            <p class="mensaje-error">
                <?php echo htmlspecialchars($mensaje); ?>
            </p>
        <?php endif; ?>

        <form method="POST">
            <label for="nombre">Nombre del minimarket</label>
            <input
                type="text"
                id="nombre"
                name="nombre"
                maxlength="255"
                value="<?php echo htmlspecialchars($minimarket["nombre"]); ?>"
                required
            >

            <label for="direccion">Dirección</label>
            <input
                type="text"
                id="direccion"
                name="direccion"
                maxlength="255"
                value="<?php echo htmlspecialchars($minimarket["direccion"]); ?>"
                required
            >

            <label for="id_zona">Zona o comuna</label>
            <select id="id_zona" name="id_zona" required>
                <option value="">Selecciona una zona</option>

                <?php while ($zona = $zonas->fetch_assoc()): ?>
                    <option
                        value="<?php echo (int)$zona["id"]; ?>"
                        <?php echo ((int)$zona["id"] === (int)$minimarket["id_zona"]) ? "selected" : ""; ?>
                    >
                        <?php echo htmlspecialchars($zona["nombre"]); ?>
                    </option>
                <?php endwhile; ?>
            </select>

            <label for="telefono">Teléfono</label>
            <input
                type="text"
                id="telefono"
                name="telefono"
                maxlength="15"
                value="<?php echo htmlspecialchars($minimarket["telefono"] ?? ""); ?>"
            >

            <label for="radio_delivery">Radio de delivery (km)</label>
            <input
                type="number"
                id="radio_delivery"
                name="radio_delivery"
                min="0"
                max="999.99"
                step="0.01"
                value="<?php echo htmlspecialchars((string)$minimarket["radio_delivery"]); ?>"
                required
            >

            <label for="tiempo_preparacion">Tiempo de preparación (minutos)</label>
            <input
                type="number"
                id="tiempo_preparacion"
                name="tiempo_preparacion"
                min="0"
                step="1"
                value="<?php echo (int)$minimarket["tiempo_preparacion"]; ?>"
                required
            >

            <label for="monto_minimo_delivery">Monto mínimo de delivery (CLP)</label>
            <input
                type="number"
                id="monto_minimo_delivery"
                name="monto_minimo_delivery"
                min="0"
                step="1"
                value="<?php echo (int)$minimarket["monto_minimo_delivery"]; ?>"
                required
            >

            <div class="acciones-formulario">
                <a href="minimarkets_admin.php" class="btn-cancelar">
                    Cancelar
                </a>

                <button type="submit" class="btn-guardar">
                    Guardar cambios
                </button>
            </div>
        </form>
    </section>
</main>

</body>
</html>