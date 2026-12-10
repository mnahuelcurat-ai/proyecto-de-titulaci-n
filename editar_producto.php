<?php
session_start();
if (!isset($_SESSION['id_usuario'], $_SESSION['id_minimarket']) ||
    ($_SESSION['rol'] ?? '') !== 'trabajador') {
    header('Location: login.php');
    exit;
}
require_once __DIR__ . '/conexion.php';

$id_minimarket = (int) $_SESSION['id_minimarket'];

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

function e($valor) {
     return htmlspecialchars((string)$valor, ENT_QUOTES, 'UTF-8');
}

$mensaje = '';
$producto = null;
$categorias = ['', 'Bebidas', 'Lácteos', 'Verduras', 'Snacks', 'Abarrotes', 'Limpieza', 'Otros'];

if ($id && $id_minimarket > 0) {
    $stmt = $conexion->prepare('SELECT nombre, descripcion, precio, stock, categoria, imagen FROM productos WHERE id_producto = ? AND id_minimarket = ?');
    $stmt->bind_param('ii', $id, $id_minimarket);
    $stmt->execute();
    $producto = $stmt->get_result()->fetch_assoc();
    $stmt->close();
}

if (!$producto) {
    http_response_code(404);
    $mensaje = 'Producto no encontrado o no autorizado.';
} else {
    $producto['categoria'] = $producto['categoria'] ?? '';

    if (!in_array($producto['categoria'], $categorias, true)) $categorias[] = $producto['categoria'];
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $token = $_POST['csrf_token'] ?? '';

        if (!is_string($token) || !hash_equals($_SESSION['csrf_token'], $token)) {
            http_response_code(403);
            $mensaje = 'Solicitud no válida. Vuelve a intentarlo.';
        } else {
            $nombre = trim((string)($_POST['nombre'] ?? ''));
            $descripcion = trim((string)($_POST['descripcion'] ?? ''));
            $precio = filter_var($_POST['precio'] ?? '',
             FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 2147483647]]);
            $categoria = (string)($_POST['categoria'] ?? '');
            $nuevaImagen = null;

            if ($nombre === '' ||
             mb_strlen($nombre) > 150 ||
              $precio === false ||

               !in_array($categoria, $categorias, true)) {
                $mensaje = 'Revisa el nombre, precio y categoría.';
                } elseif (isset($_FILES['imagen']) && $_FILES['imagen']['error'] !== UPLOAD_ERR_NO_FILE) {
                $archivo = $_FILES['imagen'];
                if ($archivo['error'] !== UPLOAD_ERR_OK || $archivo['size'] > 3 * 1024 * 1024) {
                    $mensaje = 'No se pudo subir la imagen. El límite es de 3 MB.';
                } else {
                    $tipos = ['image/jpeg'=>'jpg', 'image/png'=>'png', 'image/webp'=>'webp'];
                    $tipo = mime_content_type($archivo['tmp_name']);
                    if (!isset($tipos[$tipo]) || @getimagesize($archivo['tmp_name']) === false) {
                        $mensaje = 'Utiliza una imagen JPG, PNG o WEBP válida.';
                    } else {
                        $ruta = 'img/productos/' . bin2hex(random_bytes(16)) . '.' . $tipos[$tipo];
                        if (move_uploaded_file($archivo['tmp_name'], __DIR__ . '/' . $ruta)) $nuevaImagen = $ruta;
                        else $mensaje = 'No se pudo guardar la imagen.';
                    }
                }
            }
            if ($mensaje === '') {
                try {
                    $stmt = $conexion->prepare(
                        'UPDATE productos
                         SET nombre = ?, descripcion = 
                         ?, precio = ?, categoria = ?, imagen = 
                         COALESCE(?, imagen) WHERE id_producto =
                          ? AND id_minimarket = ?');

                    $stmt->bind_param('ssissii', $nombre, $descripcion, $precio, $categoria, $nuevaImagen, $id, $id_minimarket);
                    if (!$stmt->execute()) throw new RuntimeException('Error al actualizar');
                    $stmt->close();
                    header('Location: editar_producto.php?id=' . $id . '&guardado=1');
                    exit;

                } catch (Throwable $ex) {

                    if ($nuevaImagen !== null) @unlink(__DIR__ . '/' . $nuevaImagen);
                    error_log($ex->getMessage());

                    $mensaje = 'No se pudo actualizar el producto.';
                }
            }
        }
    } elseif (($_GET['guardado'] ?? '') === '1') {
        $mensaje = '¡Producto actualizado correctamente!';
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Editar producto | MiniAppKet</title>
<link rel="stylesheet" href="css/gestionar_productos.css">
    <style>
        .contenedor.edicion {max-width:600px;grid-template-columns:1fr}

        .imagen-actual{
        width:100%;
        height:180px;
        object-fit:contain;
        background:#f8fbfd;
        border-radius:7px}
    </style>
</head>
<body>
<header class="encabezado">
    <a href="gestionar_productos.php">← Volver a productos</a>
    <h1>Editar producto</h1>
    <a href="cerrar_sesion.php">Cerrar sesión</a>
</header>
<main class="contenedor edicion">
    <section class="formulario-producto">
        <?php if ($mensaje !== ''): ?>
            <p class="mensaje" role="status">
                <?= e($mensaje) ?>
            </p>
        <?php endif; ?>
        <?php if ($producto): ?>

        <h2>
            <?= e($producto['nombre']) ?>
        </h2>
        <form method="POST" enctype="multipart/form-data" 
            action="editar_producto.php?id=<?= (int)$id ?>">

            <input type="hidden" name="csrf_token" 
            value="<?= e($_SESSION['csrf_token']) ?>">

            <label for="nombre">
                Nombre del producto
            </label>
            
            <input id="nombre" name="nombre" maxlength="150" 
            required value="<?= e($producto['nombre']) ?>">

            <label for="descripcion">
                Descripción
            </label>
            
            <textarea id="descripcion" name="descripcion">
                <?= e($producto['descripcion']) ?>
            </textarea>

            <label for="precio">
                Precio (CLP)
            </label>
            
            <input type="number" id="precio" name="precio" min="0" 
            step="1" required value="<?= e($producto['precio']) ?>">

            <label for="stock">
                Stock disponible (solo lectura)
            </label>
            
            <input id="stock" value="<?= (int)$producto['stock'] ?>" readonly>

            <label for="categoria">
                Categoría
            </label>
            
            <select id="categoria" name="categoria">
                <?php foreach ($categorias as $cat): ?>
                    <option value="<?= e($cat) ?>" 
                        <?= $cat === $producto['categoria'] ? 'selected' : '' ?>>
                        <?= e($cat === '' ? 'Selecciona una categoría' : $cat) ?>
                    </option><?php endforeach; ?>
            </select>

            <?php if (!empty($producto['imagen'])): ?>
            <label>
                Imagen actual
            </label>
            
            <img class="imagen-actual" src="<?= e($producto['imagen']) ?>" 
            alt="Imagen actual del producto"><?php endif; ?>

            <label for="imagen">
                Reemplazar imagen (opcional, máximo 3 MB)
            </label>
            
            <input type="file" id="imagen" name="imagen" 
            accept=".jpg,.jpeg,.png,.webp">

            <button type="submit">Guardar cambios</button>
        </form>

<?php endif; ?>

            </section>
        </main>
    </body>
</html>
