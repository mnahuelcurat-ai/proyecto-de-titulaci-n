<?php

require __DIR__ . '/includes/productos_trabajador.php';

// Obtener y validar el identificador del producto
$id = filter_input(
    INPUT_GET,
    'id',
    FILTER_VALIDATE_INT,
    ['options' => ['min_range' => 1]]
);

// Generar el token de seguridad CSRF
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$mensaje = '';
$producto = null;

$categorias = [
    '',
    'Bebidas',
    'Lácteos',
    'Verduras',
    'Snacks',
    'Abarrotes',
    'Limpieza',
    'Otros'
];

// Consultar el producto perteneciente al minimarket
if ($id && $id_minimarket > 0) {

    $stmt = $conexion->prepare(
        'SELECT
            nombre,
            descripcion,
            precio,
            stock,
            categoria,
            imagen
        FROM productos
        WHERE id_producto = ?
            AND id_minimarket = ?'
    );

    $stmt->bind_param('ii', $id, $id_minimarket);
    $stmt->execute();

    $producto = $stmt->get_result()->fetch_assoc();

    $stmt->close();
}

// Comprobar que el producto exista
if (!$producto) {

    http_response_code(404);

    $mensaje = 'Producto no encontrado o no autorizado.';

} else {

    $producto['categoria'] = $producto['categoria'] ?? '';

    // Conservar la categoría actual si no está en el listado
    if (!in_array($producto['categoria'], $categorias, true)) {
        $categorias[] = $producto['categoria'];
    }

    // Procesar la edición del producto
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {

        $token = $_POST['csrf_token'] ?? '';

        // Validar el token de seguridad
        if (
            !is_string($token) ||
            !hash_equals($_SESSION['csrf_token'], $token)
        ) {

            http_response_code(403);

            $mensaje = 'Solicitud no válida. Vuelve a intentarlo.';

        } else {

            // Obtener los datos del formulario
            $nombre = trim((string) ($_POST['nombre'] ?? ''));
            $descripcion = trim((string) ($_POST['descripcion'] ?? ''));

            $precio = filter_var(
                $_POST['precio'] ?? '',
                FILTER_VALIDATE_INT,
                [
                    'options' => [
                        'min_range' => 0,
                        'max_range' => 2147483647
                    ]
                ]
            );

            $categoria = (string) ($_POST['categoria'] ?? '');
            $nuevaImagen = null;

            // Validar los datos del producto
            if (
                $nombre === '' ||
                mb_strlen($nombre) > 150 ||
                $precio === false ||
                !in_array($categoria, $categorias, true)
            ) {

                $mensaje = 'Revisa el nombre, precio y categoría.';

            // Procesar una nueva imagen si fue seleccionada
            } elseif (
                isset($_FILES['imagen']) &&
                $_FILES['imagen']['error'] !== UPLOAD_ERR_NO_FILE
            ) {

                $archivo = $_FILES['imagen'];

                // Validar el estado y tamaño del archivo
                if (
                    $archivo['error'] !== UPLOAD_ERR_OK ||
                    $archivo['size'] > 3 * 1024 * 1024
                ) {

                    $mensaje = 'No se pudo subir la imagen. El límite es de 3 MB.';

                } else {

                    // Formatos de imagen permitidos
                    $tipos = [
                        'image/jpeg' => 'jpg',
                        'image/png' => 'png',
                        'image/webp' => 'webp'
                    ];

                    $tipo = mime_content_type($archivo['tmp_name']);

                    // Comprobar el formato real de la imagen
                    if (
                        !isset($tipos[$tipo]) ||
                        @getimagesize($archivo['tmp_name']) === false
                    ) {

                        $mensaje = 'Utiliza una imagen JPG, PNG o WEBP válida.';

                    } else {

                        // Generar un nombre aleatorio para la imagen
                        $ruta = 'img/productos/'
                            . bin2hex(random_bytes(16))
                            . '.'
                            . $tipos[$tipo];

                        // Guardar la imagen en el servidor
                        if (
                            move_uploaded_file(
                                $archivo['tmp_name'],
                                __DIR__ . '/' . $ruta
                            )
                        ) {
                            $nuevaImagen = $ruta;
                        } else {
                            $mensaje = 'No se pudo guardar la imagen.';
                        }
                    }
                }
            }

            // Actualizar el producto si no existen errores
            if ($mensaje === '') {

                try {

                    $stmt = $conexion->prepare(
                        'UPDATE productos
                        SET nombre = ?,
                            descripcion = ?,
                            precio = ?,
                            categoria = ?,
                            imagen = COALESCE(?, imagen)
                        WHERE id_producto = ?
                            AND id_minimarket = ?'
                    );

                    $stmt->bind_param(
                        'ssissii',
                        $nombre,
                        $descripcion,
                        $precio,
                        $categoria,
                        $nuevaImagen,
                        $id,
                        $id_minimarket
                    );

                    if (!$stmt->execute()) {
                        throw new RuntimeException('Error al actualizar');
                    }

                    $stmt->close();

                    notificar(
                        'exito',
                        'Producto actualizado',
                        'Los cambios se guardaron correctamente.'
                    );

                    header('Location: gestionar_productos.php');
                    exit;

                } catch (Throwable $ex) {

                    // Eliminar la imagen nueva si falla la actualización
                    if ($nuevaImagen !== null) {
                        @unlink(__DIR__ . '/' . $nuevaImagen);
                    }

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
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <title>Editar producto | MiniAppKet</title>

    <link rel="icon" href="assets/img/identidad/favicon.svg">

    <link rel="stylesheet" href="css/variables.css">
    <link rel="stylesheet" href="css/paneles.css">
    <link rel="stylesheet" href="css/gestionar_productos.css">
    <link rel="stylesheet" href="css/notificaciones.css">

</head>

<body>

    <div class="panel-layout">

        <?php

        $seccion = 'productos';

        require __DIR__ . '/includes/sidebar_trabajador.php';

        ?>

        <main class="panel-main">

            <!-- Encabezado del panel -->
            <header class="panel-top">

                <span>Mi minimarket / Productos</span>

                <strong><?= e($tienda['nombre']) ?></strong>

            </header>

            <?php mostrarNotificaciones(); ?>

            <h1>Editar producto</h1>

            <p>Para modificar el stock utiliza el módulo de inventario.</p>

            <section class="formulario-producto">

                <!-- Mensaje de la operación -->
                <?php if ($mensaje !== ''): ?>

                    <p class="mensaje" role="status">
                        <?= e($mensaje) ?>
                    </p>

                <?php endif; ?>

                <!-- Formulario de edición -->
                <?php if ($producto): ?>

                    <h2><?= e($producto['nombre']) ?></h2>

                    <form
                        method="POST"
                        enctype="multipart/form-data"
                        action="editar_producto.php?id=<?= (int) $id ?>"
                    >

                        <input
                            type="hidden"
                            name="csrf_token"
                            value="<?= e($_SESSION['csrf_token']) ?>"
                        >

                        <label for="nombre">
                            Nombre del producto
                        </label>

                        <input
                            id="nombre"
                            name="nombre"
                            maxlength="150"
                            required
                            value="<?= e($producto['nombre']) ?>"
                        >

                        <label for="descripcion">
                            Descripción
                        </label>

                        <textarea
                            id="descripcion"
                            name="descripcion"
                        ><?= e($producto['descripcion']) ?></textarea>

                        <label for="precio">
                            Precio (CLP)
                        </label>

                        <input
                            type="number"
                            id="precio"
                            name="precio"
                            min="0"
                            step="1"
                            required
                            value="<?= e($producto['precio']) ?>"
                        >

                        <label for="stock">
                            Stock disponible (solo lectura)
                        </label>

                        <input
                            id="stock"
                            value="<?= (int) $producto['stock'] ?>"
                            readonly
                        >

                        <label for="categoria">
                            Categoría
                        </label>

                        <select id="categoria" name="categoria">

                            <?php foreach ($categorias as $cat): ?>

                                <option
                                    value="<?= e($cat) ?>"
                                    <?= $cat === $producto['categoria']
                                        ? 'selected'
                                        : '' ?>
                                >
                                    <?= e($cat === ''
                                        ? 'Selecciona una categoría'
                                        : $cat) ?>
                                </option>

                            <?php endforeach; ?>

                        </select>

                        <!-- Imagen actual del producto -->
                        <?php if (!empty($producto['imagen'])): ?>

                            <label>Imagen actual</label>

                            <img
                                class="imagen-actual"
                                src="<?= e($producto['imagen']) ?>"
                                alt="Imagen actual del producto"
                            >

                        <?php endif; ?>

                        <label for="imagen">
                            Reemplazar imagen (opcional, máximo 3 MB)
                        </label>

                        <input
                            type="file"
                            id="imagen"
                            name="imagen"
                            accept=".jpg,.jpeg,.png,.webp"
                        >

                        <!-- Acciones del formulario -->
                        <div class="acciones">

                            <a
                                class="btn secundario"
                                href="gestionar_productos.php"
                            >
                                Cancelar
                            </a>

                            <button type="submit">
                                Guardar cambios
                            </button>

                        </div>

                    </form>

                <?php endif; ?>

            </section>

        </main>

    </div>

    <script src="js/notificaciones.js"></script>
    <script src="js/gestion-productos.js"></script>

</body>

</html>