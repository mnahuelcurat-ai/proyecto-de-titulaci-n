<?php
require_once __DIR__ . '/seguridad.php';

function regresar($ok, $texto) {
    $_SESSION['mensaje_inventario'] = ['ok'=>$ok, 'texto'=>$texto];
    header('Location: gestionar_inventario.php', true, 303); exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST')
     regresar(false, 'Solicitud no permitida.');

if (!is_string($_POST['csrf'] ?? null) || !hash_equals($_SESSION['csrf_inventario'], $_POST['csrf']))
     regresar(false, 'Solicitud inválida.');

$id = filter_var($_POST['id_producto'] 
    ?? null, FILTER_VALIDATE_INT,
     ['options'=>['min_range'=>1,'max_range'=>2147483647]]);

$cantidad = filter_var($_POST['cantidad'] ?? null, 
    FILTER_VALIDATE_INT, 
    ['options'=>['min_range'=>1,'max_range'=>2147483647]]);

$tipo = $_POST['tipo'] ?? '';

$motivo = is_string($_POST['motivo'] ?? null) 
    ? trim($_POST['motivo']) : '';

if (!$id || !$cantidad || !in_array($tipo, ['entrada','salida'], true) || 
    $motivo === '' || mb_strlen($motivo, 'UTF-8') > 255) 
    regresar(false, 'Revisa la cantidad, el tipo y el motivo.');

try {
    $conexion->begin_transaction();

    $stmt = $conexion->prepare(
        'SELECT stock 
        FROM productos 
        WHERE id_producto = ? 
        AND id_minimarket = ? 
        FOR UPDATE');

    $stmt->bind_param('ii', $id, $id_minimarket); 
    $stmt->execute(); 
    $p = $stmt->get_result()->fetch_assoc();
    
    $stmt->close();

    if (!$p) { $conexion->rollback(); 
        regresar(false, 'Producto no disponible para tu minimarket.'); 
    }
    
    $anterior = (int)$p['stock'];
    $nuevo = $anterior + ($tipo === 
    'entrada' ? $cantidad : -$cantidad);

    if ($anterior < 0 || $nuevo < 0 || 
        $nuevo > 2147483647) { 
            $conexion->rollback(); 
            regresar(false, 'Stock insuficiente o fuera del rango permitido.'); 
    }

    $stmt = $conexion->prepare(
        'UPDATE productos 
        SET stock = ? 
        WHERE id_producto = ? 
        AND id_minimarket = ?');

    $stmt->bind_param(
        'iii', $nuevo, $id, $id_minimarket); 
    
    $stmt->execute(); $stmt->close();

    $stmt = $conexion->prepare(
        'INSERT INTO movimientos_inventario (
        id_producto,
        id_usuario,
        tipo_movimiento,
        cantidad,
        stock_anterior,
        stock_nuevo,motivo) 
        VALUES (?,?,?,?,?,?,?)');

    $stmt->bind_param(
        'iisiiis', 
        $id, 
        $id_usuario, 
        $tipo, 
        $cantidad, 
        $anterior, 
        $nuevo, 
        $motivo); 
        
    $stmt->execute(); $stmt->close();

    $conexion->commit();
        regresar(true, 'Movimiento registrado. Nuevo stock: ' . $nuevo . ' unidades.');

        } catch (Throwable $ex) {
    $conexion->rollback();
     
    error_log($ex->getMessage()); 
    regresar(false, 'No se pudo registrar el movimiento. No se aplicaron los cambios.');
}
