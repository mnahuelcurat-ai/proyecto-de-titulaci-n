<?php

// Parámetros iniciales de la estimación
const MK_STOCK_BAJO = 5;
const MK_DIAS_HISTORIAL = 30;
const MK_DIAS_COBERTURA = 7;


// Calcular la estimación de reposición de un producto
function mkPredecirReposicion(
    int $stock,
    int $ventas,
    int $diasConVentas,
    int $antiguedad
): array {

    // Evitar recomendaciones con un historial insuficiente
    if (
        $antiguedad < MK_DIAS_HISTORIAL ||
        $diasConVentas < 3 ||
        $ventas <= 0
    ) {
        return [
            'promedio' => null,
            'dias' => null,
            'cantidad' => null
        ];
    }

    // Calcular el promedio diario de ventas
    $promedio = $ventas / MK_DIAS_HISTORIAL;

    // Estimar los días de disponibilidad y la reposición necesaria
    return [
        'promedio' => $promedio,
        'dias' => $stock / $promedio,
        'cantidad' => max(
            0,
            (int) ceil($promedio * MK_DIAS_COBERTURA - $stock)
        )
    ];
}


// Consultar los productos y su historial de ventas
function mkConsultarReposicion(
    mysqli $conexion,
    int $idMinimarket
): array {

    $sql = "SELECT
                p.id_producto,
                p.nombre,
                p.stock,
                DATEDIFF(CURDATE(), p.fecha_creacion) AS antiguedad,
                COALESCE(v.ventas, 0) AS ventas,
                COALESCE(v.dias_con_ventas, 0) AS dias_con_ventas

            FROM productos p

            LEFT JOIN (
                SELECT
                    d.id_producto,
                    SUM(d.cantidad) AS ventas,
                    COUNT(DISTINCT DATE(c.fecha_compra)) AS dias_con_ventas

                FROM pedido_detalle d

                JOIN pedidos pe
                    ON pe.id_pedido = d.id_pedido

                JOIN compras c
                    ON c.id_compra = pe.id_compra

                WHERE pe.id_minimarket = ?
                    AND pe.estado <> 'cancelado'
                    AND c.estado_pago = 'aprobado'
                    AND c.fecha_compra >= CURDATE() - INTERVAL 30 DAY
                    AND c.fecha_compra < CURDATE()

                GROUP BY d.id_producto

            ) v ON v.id_producto = p.id_producto

            WHERE p.id_minimarket = ?
                AND p.actividad = 1

            ORDER BY p.stock ASC, p.nombre ASC";

    // Ejecutar la consulta preparada
    $stmt = $conexion->prepare($sql);

    $stmt->bind_param('ii', $idMinimarket, $idMinimarket);
    $stmt->execute();

    $productos = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

    $stmt->close();

    // Incorporar la estimación de reposición a cada producto
    foreach ($productos as &$producto) {

        $producto += mkPredecirReposicion(
            (int) $producto['stock'],
            (int) $producto['ventas'],
            (int) $producto['dias_con_ventas'],
            (int) $producto['antiguedad']
        );
    }

    unset($producto);

    return $productos;
}