<?php

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

require_once __DIR__ . '/../conexion.php';

// Identificar las solicitudes AJAX del carrito
function carritoAjax() {

    return ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'XMLHttpRequest'
        && in_array(
            basename($_SERVER['SCRIPT_FILENAME']),
            [
                'agregar_producto.php',
                'actualizar_cantidad.php',
                'eliminar_producto.php'
            ],
            true
        );
}

// Enviar una respuesta JSON
function carritoJson($estado, $datos) {

    http_response_code($estado);

    header('Content-Type: application/json; charset=UTF-8');
    header('Cache-Control: no-store');

    echo json_encode(
        $datos,
        JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE
    );

    exit;
}

// Escapar los valores mostrados en HTML
function e($v) {
    return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
}

// Ejecutar consultas mediante sentencias preparadas
function consulta($sql, $tipos, ...$args) {

    global $conexion;

    $s = $conexion->prepare($sql);

    $s->bind_param($tipos, ...$args);
    $s->execute();

    return $s;
}

// Comprobar que el usuario haya iniciado sesión
$id_usuario = (int) ($_SESSION['id_usuario'] ?? 0);

if (!$id_usuario) {

    if (carritoAjax()) {
        carritoJson(401, [
            'ok' => false,
            'texto' => 'Tu sesión expiró. Inicia sesión nuevamente.'
        ]);
    }

    header('Location: ../login.php');
    exit;
}

// Verificar que la cuenta corresponda a un cliente activo
$s = consulta(
    "SELECT id_usuario
     FROM usuarios
     WHERE id_usuario = ?
     AND activo = 1
     AND rol = 'cliente'",
    'i',
    $id_usuario
);

if (!$s->get_result()->fetch_assoc()) {

    if (carritoAjax()) {
        carritoJson(403, [
            'ok' => false,
            'texto' => 'Acceso exclusivo para clientes activos.'
        ]);
    }

    http_response_code(403);
    exit('Acceso exclusivo para clientes activos.');
}

$s->close();

// Generar el token de seguridad CSRF
if (empty($_SESSION['csrf_carrito'])) {
    $_SESSION['csrf_carrito'] = bin2hex(random_bytes(32));
}

// Procesar las operaciones del carrito
function procesar($accion) {

    global $conexion, $id_usuario;

    // Validar el método de solicitud
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {

        if (carritoAjax()) {
            carritoJson(405, [
                'ok' => false,
                'texto' => 'Método no permitido.'
            ]);
        }

        http_response_code(405);
        exit;
    }

    // Validar el token CSRF
    if (
        !is_string($_POST['csrf'] ?? null) ||
        !hash_equals($_SESSION['csrf_carrito'], $_POST['csrf'])
    ) {
        if (carritoAjax()) {
            carritoJson(403, [
                'ok' => false,
                'texto' => 'Solicitud no válida. Recarga la página.'
            ]);
        }

        http_response_code(403);
        exit('Solicitud no válida.');
    }

    // Obtener y validar los datos del producto
    $id = filter_input(
        INPUT_POST,
        'id_producto',
        FILTER_VALIDATE_INT,
        ['options' => ['min_range' => 1]]
    );

    $cantidad = filter_input(
        INPUT_POST,
        'cantidad',
        FILTER_VALIDATE_INT,
        [
            'options' => [
                'min_range' => 1,
                'max_range' => 2147483647
            ]
        ]
    );

    // Determinar la página de retorno
    $destino = 'ver_carrito.php';

    $local = filter_input(
        INPUT_POST,
        'volver_minimarket',
        FILTER_VALIDATE_INT,
        ['options' => ['min_range' => 1]]
    );

    if ($accion === 'agregar' && $local) {
        $destino = '../productos.php?id=' . $local;
    }

    // Conservar los filtros del catálogo
    if (
        $accion === 'agregar' &&
        ($_POST['volver_catalogo'] ?? '') === '1'
    ) {
        $filtros = [];

        if ($local) {
            $filtros['id'] = $local;
        }

        foreach (['buscar', 'categoria'] as $campo) {

            $valor = $_POST['volver_' . $campo] ?? '';

            if (is_string($valor) && $valor !== '') {
                $filtros[$campo] = substr($valor, 0, 600);
            }
        }

        $destino = '../productos.php'
            . ($filtros ? '?' . http_build_query($filtros) : '');
    }

    $enTransaccion = false;

    try {

        if (!$id || ($accion !== 'eliminar' && !$cantidad)) {
            throw new DomainException('Datos no válidos.');
        }

        $conexion->begin_transaction();

        $enTransaccion = true;

        // Crear el carrito si el cliente todavía no tiene uno
        consulta(
            'INSERT INTO carritos (id_usuario)
             VALUES (?)
             ON DUPLICATE KEY UPDATE id_usuario = id_usuario',
            'i',
            $id_usuario
        )->close();

        // Obtener y bloquear el carrito del cliente
        $s = consulta(
            'SELECT id_carrito
             FROM carritos
             WHERE id_usuario = ?
             FOR UPDATE',
            'i',
            $id_usuario
        );

        $carrito = (int) $s->get_result()->fetch_assoc()['id_carrito'];

        $s->close();

        // Eliminar un producto del carrito
        if ($accion === 'eliminar') {

            consulta(
                'DELETE FROM carrito_detalle
                 WHERE id_carrito = ?
                 AND id_producto = ?',
                'ii',
                $carrito,
                $id
            )->close();

        } else {

            // Comprobar la disponibilidad del producto y del minimarket
            $s = consulta(
                'SELECT p.stock
                 FROM productos p
                 JOIN minimarkets m
                     ON m.id_minimarket = p.id_minimarket
                 WHERE p.id_producto = ?
                 AND p.actividad = 1
                 AND m.actividad = 1
                 FOR UPDATE',
                'i',
                $id
            );

            $p = $s->get_result()->fetch_assoc();

            $s->close();

            if (!$p) {
                throw new DomainException('Producto no disponible.');
            }

            // Obtener la cantidad actual del producto en el carrito
            $s = consulta(
                'SELECT cantidad
                 FROM carrito_detalle
                 WHERE id_carrito = ?
                 AND id_producto = ?',
                'ii',
                $carrito,
                $id
            );

            $actual = $s->get_result()->fetch_assoc();

            $s->close();

            if ($accion === 'actualizar' && !$actual) {
                throw new DomainException(
                    'Producto no encontrado en tu carrito.'
                );
            }

            // Calcular la nueva cantidad del producto
            $n = $cantidad + (
                $accion === 'agregar'
                    ? (int) ($actual['cantidad'] ?? 0)
                    : 0
            );

            // Verificar que la cantidad no supere el stock disponible
            if ($n > (int) $p['stock']) {
                throw new DomainException(
                    'Stock insuficiente para esa cantidad.'
                );
            }

            // Agregar el producto o actualizar su cantidad
            consulta(
                'INSERT INTO carrito_detalle (
                    id_carrito,
                    id_producto,
                    cantidad
                 ) VALUES (?, ?, ?)
                 ON DUPLICATE KEY UPDATE cantidad = VALUES(cantidad)',
                'iii',
                $carrito,
                $id,
                $n
            )->close();
        }

        // Obtener la cantidad total de unidades para la respuesta AJAX
        if (carritoAjax()) {

            $s = consulta(
                'SELECT COALESCE(SUM(cantidad), 0) AS total
                 FROM carrito_detalle
                 WHERE id_carrito = ?',
                'i',
                $carrito
            );

            $total = (int) $s->get_result()->fetch_assoc()['total'];

            $s->close();
        }

        // Obtener el estado actualizado del carrito
        if (carritoAjax() && $accion !== 'agregar') {
            $estado = estadoCarrito();
        }

        // Confirmar los cambios realizados
        $conexion->commit();

        $enTransaccion = false;

        // Responder sin recargar la página
        if (carritoAjax()) {

            carritoJson(200, [
                'ok' => true,
                'texto' => $accion === 'agregar'
                    ? 'Producto añadido al carrito.'
                    : (
                        $accion === 'eliminar'
                            ? 'Producto eliminado.'
                            : 'Cantidad actualizada.'
                    ),
                'total' => $total,
                'estado' => $estado ?? null
            ]);
        }

        $_SESSION['mensaje_carrito'] = [
            'ok' => true,
            'texto' => 'Carrito actualizado correctamente.'
        ];

    } catch (Throwable $ex) {

        // Revertir los cambios en caso de error
        if ($enTransaccion) {
            $conexion->rollback();
        }

        if (!($ex instanceof DomainException)) {
            error_log($ex->getMessage());
        }

        // Enviar el mensaje de error mediante AJAX
        if (carritoAjax()) {

            carritoJson(
                $ex instanceof DomainException ? 422 : 500,
                [
                    'ok' => false,
                    'texto' => $ex instanceof DomainException
                        ? $ex->getMessage()
                        : 'No se pudo actualizar el carrito.'
                ]
            );
        }

        $_SESSION['mensaje_carrito'] = [
            'ok' => false,
            'texto' => $ex instanceof DomainException
                ? $ex->getMessage()
                : 'No se pudo actualizar el carrito.'
        ];
    }

    header('Location: ' . $destino);
    exit;
}

// Obtener los productos y el estado general del carrito
function estadoCarrito() {

    global $id_usuario;

    $s = consulta(
        'SELECT
            p.id_producto,
            p.nombre,
            p.precio,
            p.stock,
            p.imagen,
            p.actividad,
            m.actividad AS local_activo,
            m.id_minimarket,
            m.nombre AS local_nombre,
            d.cantidad
         FROM carritos c
         JOIN carrito_detalle d
             ON d.id_carrito = c.id_carrito
         JOIN productos p
             ON p.id_producto = d.id_producto
         JOIN minimarkets m
             ON m.id_minimarket = p.id_minimarket
         WHERE c.id_usuario = ?
         ORDER BY
            m.nombre,
            m.id_minimarket,
            p.nombre,
            p.id_producto',
        'i',
        $id_usuario
    );

    $items = $s->get_result()->fetch_all(MYSQLI_ASSOC);

    $s->close();

    $total = 0;
    $unidades = 0;
    $valido = true;

    // Calcular los totales y comprobar la disponibilidad
    foreach ($items as $p) {

        $total += (int) $p['precio'] * (int) $p['cantidad'];

        $unidades += (int) $p['cantidad'];

        if (
            !$p['actividad'] ||
            !$p['local_activo'] ||
            $p['cantidad'] > $p['stock']
        ) {
            $valido = false;
        }
    }

    return [
        'items' => $items,
        'importe' => $total,
        'unidades' => $unidades,
        'valido' => $valido
    ];
}