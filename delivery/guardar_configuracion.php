<?php

require_once __DIR__ . '/seguridad.php';

// Validar el método de solicitud
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Método no permitido.');
}

// Validar el token de seguridad CSRF
if (
    !is_string($_POST['csrf'] ?? null) ||
    !hash_equals($_SESSION['csrf_delivery'], $_POST['csrf'])
) {
    http_response_code(403);
    exit('Solicitud no válida.');
}

// Obtener los valores de configuración del delivery
$activo = $_POST['delivery_disponible'] ?? '0';

$costo = filter_input(
    INPUT_POST,
    'costo_delivery',
    FILTER_VALIDATE_INT,
    [
        'options' => [
            'min_range' => 0,
            'max_range' => 2147483647
        ]
    ]
);

$minimo = filter_input(
    INPUT_POST,
    'monto_minimo_delivery',
    FILTER_VALIDATE_INT,
    [
        'options' => [
            'min_range' => 0,
            'max_range' => 2147483647
        ]
    ]
);

$tiempo = filter_input(
    INPUT_POST,
    'tiempo_preparacion',
    FILTER_VALIDATE_INT,
    [
        'options' => [
            'min_range' => 1,
            'max_range' => 2147483647
        ]
    ]
);

$radio = $_POST['radio_delivery'] ?? null;

// Validar las condiciones del servicio de delivery
if (
    !in_array($activo, ['0', '1'], true) ||
    !is_int($costo) ||
    !is_int($minimo) ||
    !is_int($tiempo) ||
    !is_string($radio) ||
    !preg_match('/^\d{1,3}(?:\.\d{1,2})?$/D', $radio) ||
    ($activo === '1' && (float) $radio <= 0)
) {
    mensaje_delivery(
        'error',
        'Revisa los valores. Para habilitar el reparto, indica un radio mayor que cero.'
    );
}

// Convertir los valores a sus tipos correspondientes
$activo = (int) $activo;
$radio = (float) $radio;

try {

    // Actualizar la configuración del minimarket autorizado
    $stmt = $conexion->prepare(
        "UPDATE minimarkets m
         JOIN usuarios u
             ON u.id_minimarket = m.id_minimarket
         SET
            m.delivery_disponible = ?,
            m.costo_delivery = ?,
            m.monto_minimo_delivery = ?,
            m.radio_delivery = ?,
            m.tiempo_preparacion = ?
         WHERE m.id_minimarket = ?
         AND m.actividad = 1
         AND u.id_usuario = ?
         AND u.activo = 1
         AND u.rol = 'dueno'"
    );

    $stmt->bind_param(
        'iiidiii',
        $activo,
        $costo,
        $minimo,
        $radio,
        $tiempo,
        $id_minimarket,
        $id_usuario
    );

    $stmt->execute();
    $stmt->close();

    mensaje_delivery(
        'exito',
        'Configuración guardada correctamente.'
    );

} catch (mysqli_sql_exception $ex) {

    // Registrar el error sin exponer información interna
    error_log($ex->getMessage());

    mensaje_delivery(
        'error',
        'No se pudo guardar la configuración. Inténtalo nuevamente.'
    );
}