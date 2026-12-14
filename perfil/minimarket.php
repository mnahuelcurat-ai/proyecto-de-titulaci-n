<?php

require_once __DIR__ . '/../inventario/seguridad.php';

// Verificar que el usuario sea propietario
if (($_SESSION['rol'] ?? '') !== 'dueno') {
    http_response_code(403);
    exit('Acceso no permitido.');
}

// Consultar exclusivamente el comercio vinculado a la cuenta activa
$stmt = $conexion->prepare(
    'SELECT
        m.*,
        z.nombre AS zona
    FROM minimarkets m
    JOIN zona z
        ON z.id = m.id_zona
    WHERE m.id_minimarket = ?'
);

$stmt->bind_param('i', $id_minimarket);
$stmt->execute();

$local = $stmt->get_result()->fetch_assoc();

$stmt->close();

if (!$local) {
    http_response_code(404);
    exit('Comercio no encontrado.');
}

// Generar el token de seguridad CSRF
if (empty($_SESSION['csrf_perfil'])) {
    $_SESSION['csrf_perfil'] = bin2hex(random_bytes(32));
}

// Procesar la actualización del perfil comercial
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $archivoNuevo = null;

    try {

        // Validar el token de seguridad
        $token = $_POST['csrf'] ?? '';

        if (
            !is_string($token) ||
            !hash_equals($_SESSION['csrf_perfil'], $token)
        ) {
            throw new DomainException(
                'Solicitud inválida. Recarga la página.'
            );
        }

        // Validar los datos comerciales
        $datos = [];

        foreach ([
            'nombre' => 255,
            'descripcion' => 500,
            'telefono' => 15
        ] as $campo => $limite) {

            $valor = $_POST[$campo] ?? null;

            if (
                !is_string($valor) ||
                mb_strlen(trim($valor), 'UTF-8') > $limite ||
                ($campo === 'nombre' && trim($valor) === '')
            ) {
                throw new DomainException(
                    'Revisa los campos y sus longitudes permitidas.'
                );
            }

            $datos[$campo] = trim($valor);
        }

        // Procesar la fotografía del minimarket
        $imagen = null;
        $foto = $_FILES['imagen'] ?? null;

        if ($foto && ($foto['error'] ?? null) !== UPLOAD_ERR_NO_FILE) {

            // Comprobar que el archivo se haya recibido correctamente
            if (
                ($foto['error'] ?? null) !== UPLOAD_ERR_OK ||
                !is_string($foto['tmp_name'] ?? null) ||
                !is_uploaded_file($foto['tmp_name'])
            ) {
                throw new DomainException(
                    'No se pudo recibir la fotografía.'
                );
            }

            $tmp = $foto['tmp_name'];
            $tamano = filesize($tmp);
            $mime = (new finfo(FILEINFO_MIME_TYPE))->file($tmp);

            // Formatos de imagen permitidos
            $tipos = [
                'image/jpeg' => 'jpg',
                'image/png' => 'png',
                'image/webp' => 'webp'
            ];

            // Validar el tamaño y formato real de la imagen
            if (
                !$tamano ||
                $tamano > 2 * 1024 * 1024 ||
                !isset($tipos[$mime]) ||
                (getimagesize($tmp)['mime'] ?? '') !== $mime
            ) {
                throw new DomainException(
                    'Selecciona una imagen JPG, PNG o WEBP válida de hasta 2 MB.'
                );
            }

            // Generar un nombre aleatorio para la fotografía
            $imagen = 'img/minimarkets/'
                . bin2hex(random_bytes(24))
                . '.'
                . $tipos[$mime];

            $destino = __DIR__ . '/../' . $imagen;

            // Guardar la fotografía en el servidor
            if (!move_uploaded_file($tmp, $destino)) {
                throw new RuntimeException(
                    'No se pudo guardar la foto.'
                );
            }

            $archivoNuevo = $destino;
        }

        // Iniciar la transacción
        $conexion->begin_transaction();

        // Revalidar el rol, la vinculación y la actividad del comercio
        $stmt = $conexion->prepare(
            "SELECT m.id_minimarket
            FROM minimarkets m
            JOIN usuarios u
                ON u.id_minimarket = m.id_minimarket
            WHERE m.id_minimarket = ?
                AND m.actividad = 1
                AND u.id_usuario = ?
                AND u.activo = 1
                AND u.rol = 'dueno'
            FOR UPDATE"
        );

        $stmt->bind_param('ii', $id_minimarket, $id_usuario);
        $stmt->execute();

        $permitido = $stmt->get_result()->num_rows === 1;

        $stmt->close();

        if (!$permitido) {
            throw new DomainException(
                'El comercio o la cuenta ya no están habilitados.'
            );
        }

        // Actualizar la información comercial
        $stmt = $conexion->prepare(
            'UPDATE minimarkets
            SET nombre = ?,
                descripcion = ?,
                telefono = ?,
                imagen = COALESCE(?, imagen)
            WHERE id_minimarket = ?'
        );

        $stmt->bind_param(
            'ssssi',
            $datos['nombre'],
            $datos['descripcion'],
            $datos['telefono'],
            $imagen,
            $id_minimarket
        );

        $stmt->execute();
        $stmt->close();

        // Confirmar los cambios
        $conexion->commit();

        $archivoNuevo = null;

        $_SESSION['mensaje_perfil'] = [
            'exito',
            'Información comercial actualizada.'
        ];

    } catch (Throwable $ex) {

        // Revertir los cambios pendientes
        $conexion->rollback();

        // Eliminar la fotografía nueva si la operación falla
        if ($archivoNuevo) {
            unlink($archivoNuevo);
        }

        // Registrar los errores técnicos
        if (!$ex instanceof DomainException) {
            error_log($ex->getMessage());
        }

        $_SESSION['mensaje_perfil'] = [
            'error',
            $ex instanceof DomainException
                ? $ex->getMessage()
                : 'No se pudieron guardar los cambios.'
        ];
    }

    // Regresar al perfil comercial
    header('Location: minimarket.php', true, 303);
    exit;
}

// Recuperar el mensaje de la última operación
$mensaje = $_SESSION['mensaje_perfil'] ?? null;

unset($_SESSION['mensaje_perfil']);

?>

<!DOCTYPE html>
<html lang="es">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <title>Mi minimarket | MiniAppKet</title>

    <link rel="icon" href="../assets/img/identidad/favicon.svg">

    <link rel="stylesheet" href="../css/variables.css">
    <link rel="stylesheet" href="../css/paneles.css">
    <link rel="stylesheet" href="../css/perfil-minimarket.css">

    <script src="../js/perfil-minimarket.js" defer></script>

</head>

<body>

    <div class="panel-layout">

        <?php

        $prefijo = '../';
        $seccion = 'perfil';

        require __DIR__ . '/../includes/sidebar_trabajador.php';

        ?>

        <main class="panel-main">

            <!-- Encabezado del panel -->
            <header class="panel-top">

                <span>Propietario / Mi minimarket</span>

                <strong><?= e($local['nombre']) ?></strong>

            </header>

            <section class="panel-hero">

                <p class="panel-kicker">IDENTIDAD COMERCIAL</p>

                <h1>Mi minimarket</h1>

                <p>Personaliza la información que ven tus clientes.</p>

            </section>

            <!-- Mensaje de la última operación -->
            <?php if ($mensaje): ?>

                <p
                    class="perfil-mensaje <?= e($mensaje[0]) ?>"
                    role="status"
                >
                    <?= e($mensaje[1]) ?>
                </p>

            <?php endif; ?>

            <div class="perfil-grid">

                <!-- Formulario de información comercial -->
                <form
                    class="perfil-card"
                    method="post"
                    enctype="multipart/form-data"
                >

                    <h2>Información pública</h2>

                    <input
                        type="hidden"
                        name="csrf"
                        value="<?= e($_SESSION['csrf_perfil']) ?>"
                    >

                    <label for="nombre">Nombre comercial</label>

                    <input
                        id="nombre"
                        name="nombre"
                        maxlength="255"
                        required
                        value="<?= e($local['nombre']) ?>"
                    >

                    <label for="descripcion">Descripción</label>

                    <textarea
                        id="descripcion"
                        name="descripcion"
                        maxlength="500"
                        rows="5"
                    ><?= e($local['descripcion']) ?></textarea>

                    <label for="telefono">Teléfono de contacto</label>

                    <input
                        id="telefono"
                        name="telefono"
                        type="tel"
                        maxlength="15"
                        value="<?= e($local['telefono']) ?>"
                    >

                    <label for="imagen">Cambiar fotografía</label>

                    <input
                        id="imagen"
                        name="imagen"
                        type="file"
                        accept="image/jpeg,image/png,image/webp"
                    >

                    <small>
                        JPG, PNG o WEBP · Máximo 2 MB.
                        Si no eliges una imagen, se conserva la actual.
                    </small>

                    <button class="panel-button" type="submit">
                        Guardar cambios
                    </button>

                </form>

                <div class="perfil-col">

                    <!-- Vista previa del comercio -->
                    <section class="perfil-card">

                        <h2>Vista previa</h2>

                        <p class="perfil-muted">
                            Así podría verse tu comercio en el catálogo.
                        </p>

                        <div class="perfil-foto">

                            <img
                                id="preview-foto"
                                alt="Fotografía del comercio"
                                <?php if ($local['imagen']): ?>
                                    src="../<?= e($local['imagen']) ?>"
                                <?php else: ?>
                                    hidden
                                <?php endif; ?>
                            >

                            <span
                                id="preview-vacio"
                                <?= $local['imagen'] ? 'hidden' : '' ?>
                            >
                                Sin fotografía
                            </span>

                        </div>

                        <h3 id="preview-nombre">
                            <?= e($local['nombre']) ?>
                        </h3>

                        <p id="preview-descripcion">
                            <?= e($local['descripcion'] ?: 'Sin descripción') ?>
                        </p>

                        <p id="preview-telefono">
                            <?= e($local['telefono'] ?: 'Sin teléfono') ?>
                        </p>

                        <p class="perfil-muted">
                            <?= e($local['zona']) ?> ·
                            <?= $local['delivery_disponible']
                                ? 'Delivery disponible'
                                : 'Sin delivery' ?>
                        </p>

                    </section>

                    <!-- Información comercial verificada -->
                    <section class="perfil-card">

                        <h2>Datos verificados</h2>

                        <dl>

                            <dt>Dirección</dt>
                            <dd><?= e($local['direccion']) ?></dd>

                            <dt>Zona</dt>
                            <dd><?= e($local['zona']) ?></dd>

                            <dt>Estado</dt>
                            <dd>Activo</dd>

                        </dl>

                        <p class="perfil-muted">
                            La dirección y zona requieren revisión administrativa.
                            La documentación comercial no se modifica aquí.
                        </p>

                        <a
                            class="perfil-link"
                            href="../delivery/configuracion.php"
                        >
                            Configurar delivery
                        </a>

                    </section>

                </div>

            </div>

        </main>

    </div>

</body>

</html>