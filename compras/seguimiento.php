<?php

// Consulta de solo lectura, restringida a clientes activos
require_once __DIR__ . '/historial_ui.php';

// Configurar las cabeceras de la respuesta JSON
header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store');

// Validar el método de solicitud
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    exit('{}');
}

// Obtener y validar el identificador de la compra
$id = filter_input(
    INPUT_GET,
    'id',
    FILTER_VALIDATE_INT,
    ['options' => ['min_range' => 1]]
);

// Liberar la sesión antes de consultar el seguimiento
session_write_close();

try {

    // Comprobar que la compra pertenezca al cliente autenticado
    if (
        !$id ||
        !filas_compra(
            'SELECT id_compra
             FROM compras
             WHERE id_compra = ?
             AND id_usuario = ?',
            'ii',
            $id,
            $id_usuario
        )
    ) {
        http_response_code(404);
        exit('{}');
    }

    // Obtener el estado actualizado de los pedidos
    $datos = [];

    foreach (pedidos_historial($id, $id_usuario) as $p) {

        $datos[] = [
            'id' => (int) $p['id_pedido'],
            'estado' => $p['estado'],
            'texto' => etiqueta_estado(
                $p['estado'],
                $p['modalidad_entrega']
            ),
            'pasos' => progreso_pedido($p)
        ];
    }

    // Enviar los datos actualizados en formato JSON
    echo json_encode(
        ['pedidos' => $datos],
        JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE
    );

} catch (Throwable $ex) {

    // Registrar el error sin exponer información interna
    error_log($ex->getMessage());

    http_response_code(500);

    echo '{}';
}