<?php

require_once __DIR__ . '/comun.php';

// VALIDAR MÉTODO DE SOLICITUD

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {

    http_response_code(405);

    exit;

}

// OBTENER DATOS DEL FORMULARIO

$csrf = $_POST['csrf'] ?? null;
$token = $_POST['token'] ?? null;
$checkout = $_SESSION['checkout'] ?? [];
$metodo = $_POST['metodo_pago'] ?? null;

// VALIDAR SEGURIDAD Y MÉTODO DE PAGO

if (
    !is_string($csrf) ||
    !hash_equals($_SESSION['csrf_carrito'], $csrf) ||
    !is_string($token) ||
    !hash_equals($checkout['token'] ?? '', $token) ||
    !in_array($metodo, ['debito', 'credito', 'transferencia'], true)
) {

    http_response_code(403);

    exit('Solicitud no válida. Vuelve al carrito.');

}

try {

    // INICIAR TRANSACCIÓN

    $conexion->begin_transaction();

    // Consultar y bloquear el carrito del usuario
    $c = filas_compra(
        'SELECT id_carrito
        FROM carritos
        WHERE id_usuario = ?
        FOR UPDATE',
        'i',
        $id_usuario
    );

    if (!$c) {

        throw new DomainException('Carrito vacío.');

    }

    $id_carrito = (int)$c[0]['id_carrito'];

    $items = items_compra($id_carrito, true);

    // Verificar que el carrito contenga productos
    if (!$items) {

        throw new DomainException('Carrito vacío.');

    }

    // Comprobar que el carrito y los precios no hayan cambiado
    if (!hash_equals($checkout['firma'], firma_compra($items))) {

        throw new DomainException(
            'El carrito o los precios cambiaron. Revisa el total nuevamente.'
        );

    }

    // Obtener productos agrupados y total de compra
    [$grupos, $total] = resumen_compra($items);

    // OBTENER INFORMACIÓN DE ENTREGA

    $modos = $_POST['modalidad'] ?? null;
    $direccion = $_POST['direccion'] ?? '';

    $envios = 0;
    $costos = [];
    $hayDelivery = false;

    // Validar las modalidades de entrega
    if (
        !is_array($modos) ||
        count($modos) !== count($grupos) ||
        !is_string($direccion)
    ) {

        throw new DomainException(
            'Selecciona una modalidad válida para cada comercio.'
        );

    }

    // VALIDAR DELIVERY POR MINIMARKET

    foreach ($grupos as $local => $g) {

        $modo = $modos[$local] ?? null;

        // Verificar que la modalidad sea válida
        if (!in_array($modo, ['retiro', 'delivery'], true)) {

            throw new DomainException('Modalidad inválida.');

        }

        // El retiro presencial no tiene costo
        $costos[$local] = 0;

        if ($modo === 'delivery') {

            // Comprobar las condiciones de delivery del comercio
            if (
                !$g['delivery'] ||
                $g['subtotal'] < $g['minimo'] ||
                $g['radio'] <= 0 ||
                $g['costo'] < 0
            ) {

                throw new DomainException(
                    'Delivery no disponible para ' . $g['nombre']
                );

            }

            $hayDelivery = true;

            $costos[$local] = $g['costo'];

            $envios += $g['costo'];

        }

    }

    // VALIDAR DIRECCIÓN DE ENTREGA

    $direccion = trim($direccion);

    if (
        $hayDelivery &&
        (
            $direccion === '' ||
            mb_strlen($direccion, 'UTF-8') > 255
        )
    ) {

        throw new DomainException('Ingresa una dirección válida.');

    }

    // No almacenar dirección si todos los pedidos son de retiro
    if (!$hayDelivery) {

        $direccion = null;

    }

    // CALCULAR TOTAL FINAL DE LA COMPRA

    if ($envios > PHP_INT_MAX - $total) {

        throw new DomainException('Total fuera de rango.');

    }

    $final = $total + $envios;

    // REGISTRAR COMPRA

    consulta(
        "INSERT INTO compras (
            id_usuario,
            subtotal_productos,
            total_delivery,
            total,
            metodo_pago,
            direccion_entrega,
            estado_pago
        ) VALUES (?, ?, ?, ?, ?, ?, 'aprobado')",
        'iiiiss',
        $id_usuario,
        $total,
        $envios,
        $final,
        $metodo,
        $direccion
    )->close();

    $compra = $conexion->insert_id;

    // GENERAR PEDIDOS POR MINIMARKET

    foreach ($grupos as $local => $g) {

        // Registrar pedido correspondiente al comercio
        consulta(
            'INSERT INTO pedidos (
                id_compra,
                id_minimarket,
                subtotal,
                modalidad_entrega,
                costo_delivery
            ) VALUES (?, ?, ?, ?, ?)',
            'iiisi',
            $compra,
            $local,
            $g['subtotal'],
            $modos[$local],
            $costos[$local]
        )->close();

        $pedido = $conexion->insert_id;

        // Procesar los productos del pedido
        foreach ($g['items'] as $p) {

            $id = (int)$p['id_producto'];
            $q = (int)$p['cantidad'];
            $precio = (int)$p['precio'];

            // Calcular el nuevo stock
            $anterior = (int)$p['stock'];
            $nuevo = $anterior - $q;

            // Calcular subtotal del producto
            $importe = $precio * $q;

            // REGISTRAR DETALLE DEL PEDIDO

            consulta(
                'INSERT INTO pedido_detalle (
                    id_pedido,
                    id_producto,
                    nombre_producto,
                    cantidad,
                    precio_unitario,
                    subtotal
                ) VALUES (?, ?, ?, ?, ?, ?)',
                'iisiii',
                $pedido,
                $id,
                $p['nombre'],
                $q,
                $precio,
                $importe
            )->close();

            // ACTUALIZAR STOCK DEL PRODUCTO

            consulta(
                'UPDATE productos
                SET stock = ?
                WHERE id_producto = ?',
                'ii',
                $nuevo,
                $id
            )->close();

            // REGISTRAR MOVIMIENTO DE INVENTARIO

            consulta(
                "INSERT INTO movimientos_inventario (
                    id_producto,
                    id_usuario,
                    tipo_movimiento,
                    cantidad,
                    stock_anterior,
                    stock_nuevo,
                    motivo
                ) VALUES (?, ?, 'salida', ?, ?, ?, ?)",
                'iiiiis',
                $id,
                $id_usuario,
                $q,
                $anterior,
                $nuevo,
                'Venta simulada - pedido #' . $pedido
            )->close();

        }

    }

    // VACIAR CARRITO DE COMPRAS

    consulta(
        'DELETE FROM carrito_detalle
        WHERE id_carrito = ?',
        'i',
        $id_carrito
    )->close();

    // CONFIRMAR TRANSACCIÓN

    $conexion->commit();

    // Eliminar los datos temporales del checkout
    unset($_SESSION['checkout']);

    // Redirigir al comprobante de compra
    header('Location: detalle_compra.php?id=' . $compra);

    exit;

} catch (Throwable $ex) {

    // REVERTIR TRANSACCIÓN EN CASO DE ERROR

    $conexion->rollback();

    // Registrar errores internos
    if (!($ex instanceof DomainException)) {

        error_log($ex->getMessage());

    }

    // Preparar mensaje de error para el usuario
    $_SESSION['mensaje_carrito'] = [
        'ok' => false,
        'texto' => $ex instanceof DomainException
            ? $ex->getMessage()
            : 'No se pudo confirmar la compra. No se aplicaron cambios.'
    ];

    // Redirigir al carrito de compras
    header('Location: ../carrito/ver_carrito.php');

    exit;

}