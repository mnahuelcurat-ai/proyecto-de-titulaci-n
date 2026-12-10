<?php
if (session_status() !== PHP_SESSION_ACTIVE) session_start();
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

require_once __DIR__ . '/../conexion.php';

function carritoAjax() {
    return ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'XMLHttpRequest'
        && in_array(basename($_SERVER['SCRIPT_FILENAME']), ['agregar_producto.php','actualizar_cantidad.php','eliminar_producto.php'], true);
}
function carritoJson($estado, $datos) {
    http_response_code($estado);
    header('Content-Type: application/json; charset=UTF-8');
    header('Cache-Control: no-store');
    echo json_encode($datos, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}
function e($v) { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
function consulta($sql, $tipos, ...$args) {
    global $conexion;
    $s = $conexion->prepare($sql);
    $s->bind_param($tipos, ...$args);
    $s->execute();
    return $s;
}

$id_usuario = (int)($_SESSION['id_usuario'] ?? 0);

if (!$id_usuario) { 
    if (carritoAjax()) carritoJson(401, ['ok'=>false,'texto'=>'Tu sesión expiró. Inicia sesión nuevamente.']);
    header('Location: ../login.php'); exit; 
}

$s = consulta(
    "SELECT id_usuario 
    FROM usuarios 
    WHERE id_usuario=? 
    AND activo=1 
    AND rol='cliente'", 'i', $id_usuario);

if (!$s->get_result()->fetch_assoc()) { 
    if (carritoAjax()) carritoJson(403, ['ok'=>false,'texto'=>'Acceso exclusivo para clientes activos.']);
    http_response_code(403); exit('Acceso exclusivo para clientes activos.'); 
}

$s->close();

if (empty($_SESSION['csrf_carrito'])) $_SESSION['csrf_carrito'] = bin2hex(random_bytes(32));

function procesar($accion) {
    global $conexion, $id_usuario;
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') { 
        if (carritoAjax()) carritoJson(405, ['ok'=>false,'texto'=>'Método no permitido.']);
        http_response_code(405); 
        exit; 
    }
    
    if (!is_string($_POST['csrf'] ?? null) || 
        !hash_equals($_SESSION['csrf_carrito'], $_POST['csrf'])) { 
            if (carritoAjax()) carritoJson(403, ['ok'=>false,'texto'=>'Solicitud no válida. Recarga la página.']);
            http_response_code(403); exit('Solicitud no válida.'); 
    }

    $id = filter_input(
        INPUT_POST, 
        'id_producto', 
        FILTER_VALIDATE_INT, 
        ['options'=>['min_range'=>1]]);

    $cantidad = filter_input(
        INPUT_POST, 'cantidad', 
        FILTER_VALIDATE_INT, 
        ['options'=>['min_range'=>1,'max_range'=>2147483647]]);

    $destino = 'ver_carrito.php';

    $local = filter_input(
        INPUT_POST, 'volver_minimarket', 
        FILTER_VALIDATE_INT, 
        ['options'=>['min_range'=>1]]);
        
    if ($accion === 'agregar' && $local) $destino = '../productos.php?id='.$local;
    if ($accion === 'agregar' && ($_POST['volver_catalogo'] ?? '') === '1') {
        $filtros = [];
        if ($local) $filtros['id'] = $local;
        foreach (['buscar','categoria'] as $campo) {
            $valor = $_POST['volver_'.$campo] ?? '';
            if (is_string($valor) && $valor !== '') $filtros[$campo] = substr($valor,0,600);
        }
        $destino = '../productos.php'.($filtros ? '?'.http_build_query($filtros) : '');
    }

    
    $enTransaccion = false;
    try {
        if (!$id || ($accion !== 'eliminar' && !$cantidad)) throw new DomainException('Datos no válidos.');

        $conexion->begin_transaction();
        $enTransaccion = true;
        consulta(
            'INSERT INTO carritos (id_usuario) 
            VALUES (?) 
            ON DUPLICATE 
            KEY UPDATE id_usuario=id_usuario','i',$id_usuario)->close();

        $s=consulta(
            'SELECT id_carrito 
            FROM carritos 
            WHERE id_usuario=? 
            FOR UPDATE','i',$id_usuario);

        $carrito=(int)$s->get_result()->fetch_assoc()['id_carrito']; $s->close();
        
        if ($accion === 'eliminar') {
            consulta(
                'DELETE FROM carrito_detalle 
                WHERE id_carrito=? 
                AND id_producto=?','ii',$carrito,$id)->close();
                
        } else {
            $s=consulta(
                'SELECT p.stock 
                FROM productos p 
                JOIN minimarkets m 
                ON m.id_minimarket=p.id_minimarket 
                WHERE p.id_producto=? 
                AND p.actividad=1 
                AND m.actividad=1 
                FOR UPDATE','i',$id);

            $p=$s->get_result()->fetch_assoc(); $s->close();
            
            if (!$p) throw new DomainException('Producto no disponible.');
            
            $s=consulta(
                'SELECT cantidad 
                FROM carrito_detalle 
                WHERE id_carrito=? 
                AND id_producto=?','ii',$carrito,$id);

            $actual=$s->get_result()->fetch_assoc(); $s->close();

            if ($accion==='actualizar' && !$actual) 
                throw new DomainException('Producto no encontrado en tu carrito.');

            $n=$cantidad+($accion==='agregar'?(int)($actual['cantidad']??0):0);

            if ($n>(int)$p['stock']) 
                throw new DomainException('Stock insuficiente para esa cantidad.');

            consulta(
                'INSERT INTO carrito_detalle (id_carrito,id_producto,cantidad) 
                VALUES (?,?,?) 
                ON DUPLICATE 
                KEY UPDATE cantidad=
                VALUES(cantidad)','iii',$carrito,$id,$n)->close();
        }

        if (carritoAjax()) {
            $s = consulta(
                'SELECT COALESCE(SUM(cantidad),0) 
                AS total 
                FROM carrito_detalle 
                WHERE id_carrito=?','i',$carrito);

            $total = (int)$s->get_result()->fetch_assoc()['total'];
            $s->close();
        }

        if (carritoAjax() && $accion !== 'agregar') {
            $estado = estadoCarrito();
        }
        
        $conexion->commit();
        $enTransaccion = false;
        
        if (carritoAjax()) 
            carritoJson(200, ['ok'=>true,'texto'=>$accion==='agregar'?'Producto añadido al carrito.':
                ($accion==='eliminar'?'Producto eliminado.':'Cantidad actualizada.'),
                    'total'=>$total,'estado'=>$estado??null]);

        $_SESSION['mensaje_carrito']=['ok'=>true,'texto'=>'Carrito actualizado correctamente.'];
    } catch (Throwable $ex) {
        if ($enTransaccion) $conexion->rollback();

        if (!($ex instanceof DomainException)) error_log($ex->getMessage());

        if (carritoAjax()) 
            carritoJson($ex instanceof DomainException ? 422 : 500, 
                ['ok'=>false,'texto'=>$ex instanceof DomainException ? $ex->getMessage() : 
                    'No se pudo actualizar el carrito.']);

        $_SESSION['mensaje_carrito']=['ok'=>false,'texto'=>$ex 
            instanceof DomainException?$ex->getMessage():'No se pudo actualizar el carrito.'];
    }

    header('Location: '.$destino); exit;

}


function estadoCarrito() {
    global $id_usuario;
    $s=consulta(
        'SELECT p.id_producto,p.nombre,p.precio,p.stock,p.imagen,p.actividad,m.actividad 
        AS local_activo,m.id_minimarket,m.nombre 
        AS local_nombre,d.cantidad 
        FROM carritos c 
        JOIN carrito_detalle d 
        ON d.id_carrito=c.id_carrito 
        JOIN productos p 
        ON p.id_producto=d.id_producto 
        JOIN minimarkets m 
        ON m.id_minimarket=p.id_minimarket 
        WHERE c.id_usuario=? 
        ORDER BY m.nombre,m.id_minimarket,p.nombre,p.id_producto','i',$id_usuario);

    $items=$s->get_result()->fetch_all(MYSQLI_ASSOC); $s->close();

    $total=0; $unidades=0; $valido=true;
    
    foreach($items as $p){
        $total+=(int)$p['precio']*(int)$p['cantidad'];
        
        $unidades+=(int)$p['cantidad'];
        if(!$p['actividad']||!$p['local_activo']||$p['cantidad']>$p['stock'])$valido=false;
    }
    return ['items'=>$items,'importe'=>$total,'unidades'=>$unidades,'valido'=>$valido];
}
