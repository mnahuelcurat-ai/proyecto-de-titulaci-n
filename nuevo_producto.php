<?php

require __DIR__ . '/includes/productos_trabajador.php';

$mensaje = '';

// Procesar el formulario de registro
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // Validar el token de seguridad CSRF
    if (
        !is_string($_POST['csrf_token'] ?? null) ||
        !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])
    ) {
        http_response_code(403);
        exit('Solicitud no válida.');
    }

    // Obtener los datos del formulario
    $nombre = trim($_POST['nombre'] ?? '');
    $descripcion = trim($_POST['descripcion'] ?? '');
    $precio = $_POST['precio'] ?? '';
    $stock = $_POST['stock'] ?? '';
    $categoria = trim($_POST['categoria'] ?? '');
    $imagen = '';

    // Validar los datos del producto
    if (
        $nombre === '' ||
        mb_strlen($nombre) > 150 ||
        mb_strlen($categoria) > 100 ||
        (float) $precio > 2147483647 ||
        (float) $stock > 2147483647 ||
        $precio === '' ||
        $stock === '' ||
        !is_numeric($precio) ||
        !ctype_digit((string) $stock) ||
        (float) $precio < 0 ||
        (float) $precio != (int) $precio ||
        (int) $stock < 0
    ) {

        $mensaje = 'Revisa los datos: el nombre, el precio y el stock son obligatorios.';

    } else {

        // Procesar la imagen si fue seleccionada
        if (
            isset($_FILES['imagen']) &&
            $_FILES['imagen']['error'] !== UPLOAD_ERR_NO_FILE
        ) {

            // Validar el estado y tamaño del archivo
            if ($_FILES['imagen']['error'] !== UPLOAD_ERR_OK) {

                $mensaje = 'No se pudo subir la imagen.';

            } elseif ($_FILES['imagen']['size'] > 3 * 1024 * 1024) {

                $mensaje = 'La imagen no puede superar los 3 MB.';

            } else {

                // Obtener el tipo MIME del archivo
                $tipo = mime_content_type(
                    $_FILES['imagen']['tmp_name']
                );

                $tipos_permitidos = [
                    'image/jpeg' => 'jpg',
                    'image/png' => 'png',
                    'image/webp' => 'webp'
                ];

                // Comprobar que la imagen sea válida
                if (
                    !isset($tipos_permitidos[$tipo]) ||
                    getimagesize($_FILES['imagen']['tmp_name']) === false
                ) {

                    $mensaje = 'Utiliza una imagen JPG, PNG o WEBP válida.';

                } else {

                    $carpeta = __DIR__ . '/img/productos/';

                    // Comprobar que exista la carpeta de destino
                    if (!is_dir($carpeta)) {

                        $mensaje = 'No se encontró la carpeta img/productos/.';

                    } else {

                        // Generar un nombre aleatorio para la imagen
                        $nombre_archivo = bin2hex(random_bytes(16))
                            . '.'
                            . $tipos_permitidos[$tipo];

                        // Guardar la imagen en el servidor
                        if (
                            move_uploaded_file(
                                $_FILES['imagen']['tmp_name'],
                                $carpeta . $nombre_archivo
                            )
                        ) {

                            $imagen = 'img/productos/' . $nombre_archivo;

                        } else {

                            $mensaje = 'No se pudo guardar la imagen.';
                        }
                    }
                }
            }
        }

        // Registrar el producto si no existen errores
        if ($mensaje === '') {

            $sql = "INSERT INTO productos (
                        id_minimarket,
                        nombre,
                        descripcion,
                        precio,
                        stock,
                        categoria,
                        imagen
                    ) VALUES (?, ?, ?, ?, ?, ?, ?)";

            $stmt = $conexion->prepare($sql);

            $precio_entero = (int) $precio;
            $stock_entero = (int) $stock;

            $stmt->bind_param(
                'issiiss',
                $id_minimarket,
                $nombre,
                $descripcion,
                $precio_entero,
                $stock_entero,
                $categoria,
                $imagen
            );

            // Ejecutar el registro del producto
            if ($stmt->execute()) {

                notificar(
                    'exito',
                    'Producto registrado',
                    'El producto se agregó correctamente.'
                );

                header('Location: gestionar_productos.php');
                exit;

            } else {

                $mensaje = 'No se pudo registrar el producto.';
            }

            $stmt->close();
        }
    }
}

?>

<!DOCTYPE html>
<html lang="es">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <title>Nuevo producto | MiniAppKet</title>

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

            <h1>Registrar producto</h1>

            <p>Agrega un producto al catálogo de tu minimarket.</p>

            <section class="formulario-producto">

                <!-- Mostrar errores del formulario -->
                <?php if ($mensaje): ?>

                    <p class="mensaje" role="alert">
                        <?= e($mensaje) ?>
                    </p>

                <?php endif; ?>

                <!-- Formulario de registro -->
                <form method="POST" enctype="multipart/form-data">

                    <input
                        type="hidden"
                        name="csrf_token"
                        value="<?= e($_SESSION['csrf_token']) ?>"
                    >

                    <label for="nombre">
                        Nombre del producto
                    </label>

                    <input
                        type="text"
                        id="nombre"
                        name="nombre"
                        maxlength="150"
                        required
                    >

                    <label for="descripcion">
                        Descripción
                    </label>

                    <textarea
                        id="descripcion"
                        name="descripcion"
                    ></textarea>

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
                    >

                    <label for="stock">
                        Stock inicial
                    </label>

                    <input
                        type="number"
                        id="stock"
                        name="stock"
                        min="0"
                        step="1"
                        required
                    >

                    <label for="categoria">
                        Categoría
                    </label>

                    <select id="categoria" name="categoria">

                        <option value="">
                            Selecciona una categoría
                        </option>

                        <option value="Bebidas">Bebidas</option>
                        <option value="Lácteos">Lácteos</option>
                        <option value="Verduras">Verduras</option>
                        <option value="Snacks">Snacks</option>
                        <option value="Abarrotes">Abarrotes</option>
                        <option value="Limpieza">Limpieza</option>
                        <option value="Otros">Otros</option>

                    </select>

                    <label for="imagen">
                        Imagen del producto (opcional)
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
                            Registrar producto
                        </button>

                    </div>

                </form>

            </section>

        </main>

    </div>

    <script src="js/notificaciones.js"></script>
    <script src="js/gestion-productos.js"></script>

</body>

</html>