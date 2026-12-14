
<?php

require_once __DIR__ . '/seguridad.php';

// Redirigir al inventario mostrando un mensaje
function regresar($ok, $texto) {

    $_SESSION['mensaje_inventario'] = [
        'ok' => $ok,
        'texto' => $texto
    ];

    // Recuperar los filtros de la página anterior
    $filtros = [];
    $retorno = $_POST['retorno'] ?? '';

    if (is_string($retorno) && str_starts_with($retorno, '?')) {

        parse_str(substr($retorno, 1), $filtros);

        $filtros = array_filter(
            array_intersect_key(
                $filtros,
                array_flip(['buscar', 'categoria', 'nivel', 'pagina'])
            ),
            'is_string'
        );
    }

    header(
        'Location: gestionar_inventario.php' .
        ($filtros ? '?' . http_build_query($filtros) : ''),
        true,
        303
    );

    exit;
}

// Comprobar que la solicitud se haya enviado mediante POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    regresar(false, 'Solicitud no permitida.');
}

// Validar el token CSRF
if (
    !is_string($_POST['csrf'] ?? null) ||
    !hash_equals($_SESSION['csrf_inventario'], $_POST['csrf'])
) {
    regresar(false, 'Solicitud inválida.');
}

// Validar el identificador del producto
$id = filter_var(
    $_POST['id_producto'] ?? null,
    FILTER_VALIDATE_INT,
    ['options' => [
        'min_range' => 1,
        'max_range' => 2147483647
    ]]
);

// Validar la cantidad del movimiento
$cantidad = filter_var(
    $_POST['cantidad'] ?? null,
    FILTER_VALIDATE_INT,
    ['options' => [
        'min_range' => 1,
        'max_range' => 2147483647
    ]]
);

// Recuperar el tipo de movimiento
$tipo = $_POST['tipo'] ?? '';

// Recuperar y validar el motivo
$motivo = is_string($_POST['motivo'] ?? null)
    ? trim($_POST['motivo'])
    : '';

// Comprobar que todos los datos sean válidos
if (
    !$id ||
    !$cantidad ||
    !in_array($tipo, ['entrada', 'salida'], true) ||
    $motivo === '' ||
    mb_strlen($motivo, 'UTF-8') > 255
) {
    regresar(false, 'Revisa la cantidad, el tipo y el motivo.');
}

try {

    // Iniciar una transacción
    $conexion->begin_transaction();

    // Consultar el stock y bloquear el registro
    $stmt = $conexion->prepare(
        'SELECT stock
         FROM productos
         WHERE id_producto = ?
         AND id_minimarket = ?
         FOR UPDATE'
    );

    $stmt->bind_param('ii', $id, $id_minimarket);
    $stmt->execute();

    $p = $stmt->get_result()->fetch_assoc();

    $stmt->close();

    // Comprobar que el producto pertenezca al minimarket
    if (!$p) {

        $conexion->rollback();

        regresar(false, 'Producto no disponible para tu minimarket.');
    }

    // Calcular el stock anterior y el nuevo
    $anterior = (int) $p['stock'];

    $nuevo = $anterior + (
        $tipo === 'entrada'
            ? $cantidad
            : -$cantidad
    );

    // Comprobar que el stock esté dentro del rango permitido
    if (
        $anterior < 0 ||
        $nuevo < 0 ||
        $nuevo > 2147483647
    ) {

        $conexion->rollback();

        regresar(false, 'Stock insuficiente o fuera del rango permitido.');
    }

    // Actualizar las existencias del producto
    $stmt = $conexion->prepare(
        'UPDATE productos
         SET stock = ?
         WHERE id_producto = ?
         AND id_minimarket = ?'
    );

    $stmt->bind_param(
        'iii',
        $nuevo,
        $id,
        $id_minimarket
    );

    $stmt->execute();
    $stmt->close();

    // Registrar el movimiento en el historial
    $stmt = $conexion->prepare(
        'INSERT INTO movimientos_inventario (
            id_producto,
            id_usuario,
            tipo_movimiento,
            cantidad,
            stock_anterior,
            stock_nuevo,
            motivo
        )
        VALUES (?, ?, ?, ?, ?, ?, ?)'
    );

    $stmt->bind_param(
        'iisiiis',
        $id,
        $id_usuario,
        $tipo,
        $cantidad,
        $anterior,
        $nuevo,
        $motivo
    );

    $stmt->execute();
    $stmt->close();

    // Confirmar los cambios
    $conexion->commit();

    regresar(
        true,
        'Movimiento registrado. Nuevo stock: ' . $nuevo . ' unidades.'
    );

} catch (Throwable $ex) {

    // Revertir los cambios ante cualquier error
    $conexion->rollback();

    error_log($ex->getMessage());

    regresar(
        false,
        'No se pudo registrar el movimiento. No se aplicaron los cambios.'
    );
}
