<?php
require_once __DIR__ . '/seguridad.php';

$tipo = $_GET['tipo'] ?? ''; 

if (!in_array($tipo,['entrada','salida'],true)) $tipo = '';

$pagina = filter_var($_GET['pagina'] ?? 1,
FILTER_VALIDATE_INT,
['options'=>['min_range'=>1,'max_range'=>1000000]]) ?: 1;

$offset = ($pagina-1)*30;

$stmt = $conexion->prepare(
    "SELECT m.*, p.nombre 
    AS producto, u.nombre 
    AS trabajador 
    FROM movimientos_inventario m 
    JOIN productos p 
    ON p.id_producto=m.id_producto 
    JOIN usuarios u 
    ON u.id_usuario=m.id_usuario 
    WHERE p.id_minimarket=? 
    AND (?='' 
    OR m.tipo_movimiento=?) 
    ORDER BY m.id_movimiento 
    DESC LIMIT 31 OFFSET ?");

$stmt->bind_param(
    'issi',$id_minimarket,$tipo,$tipo,$offset); 
    
$stmt->execute(); 

$filas=$stmt->get_result()->fetch_all(MYSQLI_ASSOC); 

$hayMas=count($filas)>30; 

$filas=array_slice($filas,0,30);
?>

<!DOCTYPE html>
<html lang="es">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>Historial | MiniAppKet</title>
        <link rel="stylesheet" href="../css/inventario.css">
    </head>
    <body>
        <main>
            <nav>
                <a href="gestionar_inventario.php">
                    ← Volver al inventario
                </a>
            </nav>
                <h1>
                    Historial de inventario
                </h1>
                <form method="get">
                    <label>Tipo de movimiento
                        <select name="tipo">
                            <option value="">
                                Todos
                            </option>
                            <option value="entrada" 
                                <?= $tipo==='entrada'?'selected':'' ?>>
                                Entradas
                            </option>
                            <option value="salida" 
                                <?= $tipo==='salida'?'selected':'' ?>>
                                Salidas</option>
                        </select>
                    </label>

                    <button>Filtrar</button>
                </form>

                <div class="tabla">
                    <table>
                        <thead>
                            <tr>
                                <th>Fecha</th>
                                <th>Producto</th>
                                <th>Movimiento</th>
                                <th>Cantidad</th>
                                <th>Anterior</th>
                                <th>Nuevo</th>
                                <th>Motivo</th>
                                <th>Trabajador</th>
                            </tr>
                        </thead>
                        
                        <tbody>
                            <?php foreach($filas as $f): ?>
                                <tr>
                                    <?php foreach(
                                        ['fecha_movimiento',
                                        'producto',
                                        'tipo_movimiento',
                                        'cantidad',
                                        'stock_anterior',
                                        'stock_nuevo',
                                        'motivo','trabajador'] 
                                        as $campo): ?>
                                            
                                    <td><?= e($f[$campo]) ?></td>
                                                <?php endforeach; ?>
                                </tr>
                                <?php endforeach; ?><?php if (!$filas): ?>
                                    <tr>
                                        <td colspan="8">No hay movimientos registrados.</td>
                                    </tr>
                                    <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            <nav>
                <?php if($pagina>1): ?>
                    <a href="?tipo=<?= e($tipo) ?>&amp;pagina=<?= $pagina-1 ?>">
                        Anterior
                    </a>
                    <?php endif; ?>
                    <span>
                        Página <?= $pagina ?>
                    </span><?php if($hayMas): ?>
                        <a href="?tipo=<?= e($tipo) ?>&amp;pagina=<?= $pagina+1 ?>">
                            Siguiente
                        </a><?php endif; ?>
            </nav>
        </main>
    </body>
    </html>
