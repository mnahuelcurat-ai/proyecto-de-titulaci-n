<?php

require __DIR__ . '/usuarios_seguridad.php';

// Validar el método de solicitud
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit;
}

usuarios_csrf();

// Obtener y validar el identificador del usuario
$id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);

if (!$id || $id < 1 || $id === $id_admin) {
    usuarios_volver('No puedes cambiar el estado de esta cuenta.', true);
}

try {

    usuarios_bloquear($conexion);

    // Obtener el rol y estado actual del usuario
    $stmt = $conexion->prepare(
        'SELECT rol, activo
         FROM usuarios
         WHERE id_usuario = ?
         FOR UPDATE'
    );

    $stmt->bind_param('i', $id);
    $stmt->execute();

    $u = $stmt->get_result()->fetch_assoc();

    $stmt->close();

    // Comprobar la existencia del usuario y proteger las cuentas de propietarios
    if (!$u || $u['rol'] === 'dueno') {
        throw new DomainException(
            'La cuenta no existe o requiere un procedimiento de propietario.'
        );
    }

    // Determinar el nuevo estado de la cuenta
    $estado = $u['activo'] ? 0 : 1;

    // Impedir la desactivación del último administrador activo
    if (
        !$estado &&
        $u['rol'] === 'admin' &&
        (int) $conexion->query(
            "SELECT COUNT(*) total
             FROM usuarios
             WHERE rol = 'admin'
             AND activo = 1"
        )->fetch_assoc()['total'] <= 1
    ) {
        throw new DomainException(
            'No puedes desactivar al último administrador.'
        );
    }

    // Comprobar si existen repartos pendientes antes de desactivar
    if (!$estado) {

        $stmt = $conexion->prepare(
            "SELECT id_reparto
             FROM repartos
             WHERE id_repartidor = ?
             AND estado IN ('asignado', 'en_reparto')
             FOR UPDATE"
        );

        $stmt->bind_param('i', $id);
        $stmt->execute();

        if ($stmt->get_result()->num_rows) {
            throw new DomainException(
                'La cuenta tiene repartos pendientes.'
            );
        }

        $stmt->close();
    }

    // Actualizar el estado de la cuenta
    $stmt = $conexion->prepare(
        'UPDATE usuarios
         SET activo = ?
         WHERE id_usuario = ?'
    );

    $stmt->bind_param('ii', $estado, $id);
    $stmt->execute();
    $stmt->close();

    // Confirmar los cambios
    $conexion->commit();

    usuarios_volver(
        $estado ? 'Cuenta reactivada.' : 'Cuenta desactivada.'
    );

} catch (Throwable $ex) {

    // Revertir los cambios en caso de error
    $conexion->rollback();

    if (!($ex instanceof DomainException)) {
        error_log($ex->getMessage());
    }

    usuarios_volver(
        $ex instanceof DomainException
            ? $ex->getMessage()
            : 'No se pudo cambiar el estado.',
        true
    );
}