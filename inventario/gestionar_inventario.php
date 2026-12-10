<?php
require_once __DIR__ . '/seguridad.php';

$stmt = $conexion->prepare(
    'SELECT id_producto, 
    nombre, 
    categoria, 
    stock, 
    actividad 
    FROM productos 
    WHERE id_minimarket = ? 
    ORDER BY nombre');

$stmt->bind_param(
    'i', $id_minimarket); 
    
$stmt->execute(); 
$productos = $stmt->get_result();
$mensaje = $_SESSION['mensaje_inventario'] ?? null; 
unset($_SESSION['mensaje_inventario']);
?>

<!DOCTYPE html>
<html lang="es">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>Inventario | MiniAppKet</title>
        <link rel="stylesheet" href="../css/inventario.css">
    </head>
    <body>
        <main>
            <nav>
                <a href="../panel_trabajador.php">
                    ← Volver al panel
                </a>
                <a href="historial_inventario.php">
                    Ver historial
                </a>
            </nav>
            <h1>Gestionar inventario</h1>
            <p>Registra entradas y salidas de tus productos.</p>

            <?php if ($mensaje): ?>
                <p role="status" class="mensaje 
                    <?= $mensaje['ok'] ? 'exito' : 'error' ?>">
                    <?= e($mensaje['texto']) ?>
                </p>
            <?php endif; ?>

            <?php if (!$productos->num_rows): ?>
                <p>No hay productos registrados.</p>
            <?php endif; ?>

            <div class="productos">
                <?php while ($p = $productos->fetch_assoc()): ?>
                    <article>
                        <h2>
                            <?= e($p['nombre']) ?>
                        </h2>
                        <p>
                            <?= e($p['categoria']) ?> · <?= $p['actividad'] ? 'Activo' : 'Desactivado' ?>
                        </p>
                        <p class="stock">
                            <?= e($p['stock']) ?>unidades
                        </p>
                        <form method="post" action="registrar_movimiento.php">
                            <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf_inventario']) ?>">
                            <input type="hidden" name="id_producto" value="<?= e($p['id_producto']) ?>">
                            <label>Movimiento
                                <select name="tipo">
                                    <option value="entrada">Entrada</option>
                                    <option value="salida">Salida</option>
                                </select>
                            </label>
                            <label>Cantidad
                                <input type="number" name="cantidad" min="1" max="2147483647" step="1" required>
                            </label>
                            <label>Motivo
                                <input name="motivo" maxlength="255" required placeholder=
                                    "Ej.: Reposición de mercadería">
                            </label>
                            <button type="submit">Registrar movimiento</button>
                        </form>
                    </article>
                <?php endwhile; ?>
            </div>
        </main>
    </body>
</html>
