<?php

require_once __DIR__ . '/comun.php';

// Validar el método de solicitud
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit;
}

// Validar el token de seguridad CSRF
if (
    !is_string($_POST['csrf'] ?? null) ||
    !hash_equals($_SESSION['csrf_carrito'], $_POST['csrf'])
) {
    http_response_code(403);
    exit('Solicitud inválida.');
}

// Obtener y validar los identificadores del pedido y la compra
$id = filter_input(
    INPUT_POST,
    'id_pedido',
    FILTER_VALIDATE_INT,
    ['options' => ['min_range' => 1]]
);

$compra = filter_input(
    INPUT_POST,
    'id_compra',
    FILTER_VALIDATE_INT,
    ['options' => ['min_range' => 1]]
);

if (!$id || !$compra) {
    http_response_code(400);
    exit('Datos inválidos.');
}

try {

    $conexion->begin_transaction();

    // Bloquear la compra y verificar que pertenezca al cliente
    $c = filas_compra(
        'SELECT estado_pago
         FROM compras
         WHERE id_compra = ?
         AND id_usuario = ?
         FOR UPDATE',
        'ii',
        $compra,
        $id_usuario
    )[0] ?? null;

    if (!$c || $c['estado_pago'] !== 'aprobado') {
        throw new DomainException(
            'La compra no admite cancelaciones.'
        );
    }

    // Obtener y bloquear el pedido que se desea cancelar
    $p = filas_compra(
        'SELECT estado, id_minimarket
         FROM pedidos
         WHERE id_pedido = ?
         AND id_compra = ?
         FOR UPDATE',
        'ii',
        $id,
        $compra
    )[0] ?? null;

    // Comprobar que el pedido todavía pueda ser cancelado
    if (
        !$p ||
        !in_array($p['estado'], ['pendiente', 'aceptado'], true)
    ) {
        throw new DomainException(
            'El pedido ya no admite cancelaciones.'
        );
    }

    // Obtener las cantidades originales de los productos
    $items = filas_compra(
        'SELECT id_producto, cantidad
         FROM pedido_detalle
         WHERE id_pedido = ?
         ORDER BY id_producto',
        'i',
        $id
    );

    if (!$items) {
        throw new DomainException(
            'El pedido no contiene productos.'
        );
    }

    // Restituir el inventario, incluso si el producto está inactivo
    foreach ($items as $item) {

        $producto = (int) $item['id_producto'];
        $cantidad = (int) $item['cantidad'];

        // Obtener y bloquear el producto del minimarket
        $fila = filas_compra(
            'SELECT stock
             FROM productos
             WHERE id_producto = ?
             AND id_minimarket = ?
             FOR UPDATE',
            'ii',
            $producto,
            (int) $p['id_minimarket']
        )[0] ?? null;

        // Validar la restitución y evitar superar el límite del stock
        if (
            !$fila ||
            $cantidad < 1 ||
            (int) $fila['stock'] > 2147483647 - $cantidad
        ) {
            throw new DomainException(
                'No se pudo restituir el inventario.'
            );
        }

        $anterior = (int) $fila['stock'];
        $nuevo = $anterior + $cantidad;

        // Actualizar el stock del producto
        consulta(
            'UPDATE productos
             SET stock = ?
             WHERE id_producto = ?',
            'ii',
            $nuevo,
            $producto
        )->close();

        // Registrar la entrada en el historial de inventario
        consulta(
            "INSERT INTO movimientos_inventario (
                id_producto,
                id_usuario,
                tipo_movimiento,
                cantidad,
                stock_anterior,
                stock_nuevo,
                motivo
             ) VALUES (?, ?, 'entrada', ?, ?, ?, ?)",
            'iiiiis',
            $producto,
            $id_usuario,
            $cantidad,
            $anterior,
            $nuevo,
            'Cancelación de pedido #' . $id
        )->close();
    }

    // Actualizar el estado del pedido
    consulta(
        "UPDATE pedidos
         SET estado = 'cancelado'
         WHERE id_pedido = ?",
        'i',
        $id
    )->close();

    // Comprobar si quedan pedidos sin cancelar en la compra
    $restantes = filas_compra(
        "SELECT id_pedido
         FROM pedidos
         WHERE id_compra = ?
         AND estado <> 'cancelado'
         FOR UPDATE",
        'i',
        $compra
    );

    // Marcar la compra como reembolsada si todos sus pedidos fueron cancelados
    if (!$restantes) {

        consulta(
            "UPDATE compras
             SET estado_pago = 'reembolsado'
             WHERE id_compra = ?",
            'i',
            $compra
        )->close();
    }

    // Confirmar la cancelación y la restitución del inventario
    $conexion->commit();

    $_SESSION['mensaje_cancelacion'] = [
        'ok' => true,
        'texto' => 'Pedido cancelado. Se restituyó el stock y se registró el reembolso simulado.'
    ];

} catch (Throwable $ex) {

    // Revertir los cambios en caso de error
    $conexion->rollback();

    if (!($ex instanceof DomainException)) {
        error_log($ex->getMessage());
    }

    $_SESSION['mensaje_cancelacion'] = [
        'ok' => false,
        'texto' => $ex instanceof DomainException
            ? $ex->getMessage()
            : 'No se pudo cancelar el pedido. No se aplicaron cambios.'
    ];
}

// Regresar al detalle de la compra
header('Location: detalle_compra.php?id=' . $compra, true, 303);
exit;