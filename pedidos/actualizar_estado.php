<?php

require_once __DIR__ . '/seguridad.php';

// Comprobar el método de solicitud
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit;
}

// Validar el token de seguridad CSRF
if (
    !is_string($_POST['csrf'] ?? null) ||
    !hash_equals($_SESSION['csrf_pedidos'], $_POST['csrf'])
) {
    http_response_code(403);
    exit('Solicitud inválida.');
}

// Obtener los datos del pedido
$id = filter_input(
    INPUT_POST,
    'id',
    FILTER_VALIDATE_INT,
    ['options' => ['min_range' => 1]]
);

$actual = $_POST['estado_actual'] ?? '';

// Validar el identificador y el estado actual
if (
    !$id ||
    !is_string($actual) ||
    !isset($siguientes[$actual])
) {
    http_response_code(400);
    exit('Estado inválido.');
}

// Obtener el siguiente estado permitido
$nuevo = $siguientes[$actual];

try {

    // Actualizar el estado del pedido según su modalidad de entrega
    $s = $conexion->prepare(
        "UPDATE pedidos p
        JOIN compras c
            ON c.id_compra = p.id_compra

        SET p.estado = CASE
            WHEN p.estado = 'listo'
                AND p.modalidad_entrega = 'retiro'
            THEN 'entregado'
            ELSE ?
        END

        WHERE p.id_pedido = ?
            AND p.id_minimarket = ?
            AND p.estado = ?
            AND c.estado_pago = 'aprobado'
            AND NOT (
                COALESCE(p.modalidad_entrega, '') = 'delivery'
                AND p.estado IN ('listo', 'en_reparto')
            )"
    );

    $s->bind_param(
        'siis',
        $nuevo,
        $id,
        $id_minimarket,
        $actual
    );

    $s->execute();

    // Comprobar si el pedido fue actualizado
    $_SESSION['mensaje_pedido'] = $s->affected_rows === 1
        ? 'Estado actualizado correctamente.'
        : 'No se pudo actualizar: pedido no disponible o estado modificado.';

    $s->close();

} catch (Throwable $e) {

    error_log($e->getMessage());

    $_SESSION['mensaje_pedido'] = 'No se pudo actualizar el pedido.';
}

// Regresar al panel de gestión de pedidos
header('Location: gestionar_pedidos.php');
exit;