<?php

require __DIR__ . '/usuarios_seguridad.php';

// Validar el método de solicitud
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit;
}

usuarios_csrf();

// Obtener y validar los datos recibidos
$id = filter_input(INPUT_POST, 'id_minimarket', FILTER_VALIDATE_INT);
$accion = $_POST['accion'] ?? '';

if (!$id || !in_array($accion, ['activar', 'desactivar'], true)) {
    http_response_code(400);
    exit('Solicitud inválida.');
}

try {

    usuarios_bloquear($conexion);

    // Comprobar la existencia del minimarket
    $stmt = $conexion->prepare(
        'SELECT actividad
         FROM minimarkets
         WHERE id_minimarket = ?
         FOR UPDATE'
    );

    $stmt->bind_param('i', $id);
    $stmt->execute();

    $m = $stmt->get_result()->fetch_assoc();

    $stmt->close();

    if (!$m) {
        throw new DomainException('Comercio no encontrado.');
    }

    // Verificar operaciones pendientes antes de desactivar
    if ($accion === 'desactivar') {

        // Comprobar si existen pedidos abiertos
        $stmt = $conexion->prepare(
            "SELECT id_pedido
             FROM pedidos
             WHERE id_minimarket = ?
             AND estado NOT IN ('entregado', 'cancelado')
             FOR UPDATE"
        );

        $stmt->bind_param('i', $id);
        $stmt->execute();

        $pendientes = $stmt->get_result()->num_rows;

        $stmt->close();

        if ($pendientes) {
            throw new DomainException('El comercio tiene pedidos abiertos.');
        }

        // Comprobar si existen repartos abiertos
        $stmt = $conexion->prepare(
            "SELECT r.id_reparto
             FROM repartos r
             JOIN pedidos p ON p.id_pedido = r.id_pedido
             WHERE p.id_minimarket = ?
             AND r.estado IN ('asignado', 'en_reparto')
             FOR UPDATE"
        );

        $stmt->bind_param('i', $id);
        $stmt->execute();

        $pendientes = $stmt->get_result()->num_rows;

        $stmt->close();

        if ($pendientes) {
            throw new DomainException('El comercio tiene repartos abiertos.');
        }
    }

    // Actualizar el estado del minimarket
    $actividad = $accion === 'activar' ? 1 : 0;

    $stmt = $conexion->prepare(
        'UPDATE minimarkets
         SET actividad = ?
         WHERE id_minimarket = ?'
    );

    $stmt->bind_param('ii', $actividad, $id);
    $stmt->execute();
    $stmt->close();

    // Confirmar los cambios
    $conexion->commit();

    $_SESSION['minimarket_mensaje'] = [
        'Estado actualizado correctamente.',
        false
    ];

} catch (Throwable $ex) {

    // Revertir los cambios en caso de error
    $conexion->rollback();

    if (!$ex instanceof DomainException) {
        error_log($ex->getMessage());
    }

    $_SESSION['minimarket_mensaje'] = [
        $ex instanceof DomainException
            ? $ex->getMessage()
            : 'No se pudo actualizar el estado.',
        true
    ];
}

// Regresar al panel de administración de minimarkets
header('Location: minimarkets_admin.php', true, 303);
exit;