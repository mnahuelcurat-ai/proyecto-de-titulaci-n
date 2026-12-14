<?php

require __DIR__ . '/seguridad.php';

post_r();

// Obtener los datos del reparto
$id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
$actual = $_POST['actual'] ?? '';

// Validar el identificador y el estado actual
if (
    !$id ||
    !in_array($actual, ['asignado', 'en_reparto'], true)
) {
    http_response_code(400);
    exit;
}

try {

    $conexion->begin_transaction();

    // Consultar el pedido asociado al reparto
    $ref = filas_r(
        'SELECT id_pedido
        FROM repartos
        WHERE id_reparto = ?
            AND id_repartidor = ?',
        'ii',
        $id,
        $uid
    )[0] ?? null;

    if (!$ref) {
        throw new DomainException('Reparto no disponible.');
    }

    // Consultar y bloquear el pedido
    $p = filas_r(
        "SELECT
            p.estado,
            p.modalidad_entrega,
            c.estado_pago
        FROM pedidos p
        JOIN compras c
            ON c.id_compra = p.id_compra
        WHERE p.id_pedido = ?
            AND p.id_minimarket = ?
        FOR UPDATE",
        'ii',
        $ref['id_pedido'],
        $local
    )[0] ?? null;

    // Consultar y bloquear el reparto
    $r = filas_r(
        'SELECT estado
        FROM repartos
        WHERE id_reparto = ?
            AND id_repartidor = ?
        FOR UPDATE',
        'ii',
        $id,
        $uid
    )[0] ?? null;

    // Determinar el estado esperado del pedido y el siguiente estado
    $esperado = $actual === 'asignado'
        ? 'listo'
        : 'en_reparto';

    $nuevo = $actual === 'asignado'
        ? 'en_reparto'
        : 'entregado';

    // Comprobar que ambos registros permitan la transición
    if (
        !$p ||
        !$r ||
        $r['estado'] !== $actual ||
        $p['estado'] !== $esperado ||
        $p['modalidad_entrega'] !== 'delivery' ||
        $p['estado_pago'] !== 'aprobado'
    ) {
        throw new DomainException(
            'El estado del reparto cambió o no está disponible.'
        );
    }

    // Determinar la fecha que debe registrarse
    $fecha = $actual === 'asignado'
        ? 'fecha_inicio'
        : 'fecha_entrega';

    // Actualizar el estado y la fecha del reparto
    consulta_r(
        "UPDATE repartos
        SET estado = ?,
            $fecha = NOW()
        WHERE id_reparto = ?",
        'si',
        $nuevo,
        $id
    )->close();

    // Sincronizar el estado del pedido
    consulta_r(
        'UPDATE pedidos
        SET estado = ?
        WHERE id_pedido = ?',
        'si',
        $nuevo,
        $ref['id_pedido']
    )->close();

    // Confirmar ambas actualizaciones
    $conexion->commit();

    $_SESSION['mensaje_reparto'] = 'Estado actualizado.';

} catch (Throwable $ex) {

    // Revertir los cambios si ocurre un error
    $conexion->rollback();

    error_log($ex->getMessage());

    $_SESSION['mensaje_reparto'] = $ex instanceof DomainException
        ? $ex->getMessage()
        : 'No se pudo actualizar.';
}

// Regresar al detalle del reparto
header('Location: detalle_reparto.php?id=' . $id);
exit;