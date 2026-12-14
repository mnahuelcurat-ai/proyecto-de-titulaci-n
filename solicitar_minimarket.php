<?php

require_once __DIR__ . '/includes/solicitud_seguridad.php';

// Obtener los datos del usuario y comprobar solicitudes pendientes
$usuario = solicitud_usuario($conexion);

$pendiente = $usuario && solicitud_pendiente(
    $conexion,
    (int) $usuario['id_usuario']
);

// Validar los datos de la cuenta
$valido = $usuario
    && trim($usuario['nombre'] ?? '') !== ''
    && normalizarRutValido($usuario['rut'] ?? '') !== false
    && filter_var($usuario['gmail'] ?? '', FILTER_VALIDATE_EMAIL);

// Generar el token CSRF si todavía no existe
$_SESSION['csrf_solicitud'] ??= bin2hex(random_bytes(32));

// Recuperar los mensajes y datos del formulario anterior
$mensaje = $_SESSION['solicitud_mensaje'] ?? null;
$datos = $_SESSION['solicitud_datos'] ?? [];

unset(
    $_SESSION['solicitud_mensaje'],
    $_SESSION['solicitud_datos']
);

// Consultar las zonas disponibles
$zonas = $conexion->query(
    'SELECT id, nombre
    FROM zona
    ORDER BY nombre'
);

?>

<!DOCTYPE html>
<html lang="es">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Incorpora tu minimarket | MiniAppKet</title>

    <link rel="stylesheet" href="css/variables.css">
    <link rel="stylesheet" href="css/navbar.css">
    <link rel="stylesheet" href="css/solicitar_minimarket.css">

</head>

<body>

    <?php require __DIR__ . '/includes/navbar.php'; ?>

    <main class="sol-main">

        <!-- Encabezado de la solicitud -->
        <header class="sol-hero">

            <span>MINIAPPKET · COMERCIOS</span>

            <h1>Incorpora tu minimarket</h1>

            <p>Conecta tu negocio con clientes de tu zona.</p>

        </header>

        <!-- Mostrar el resultado de una solicitud anterior -->
        <?php if ($mensaje): ?>

            <div
                role="status"
                class="sol-msg <?= $mensaje[0] === 'exito'
                    ? 'sol-ok'
                    : 'sol-error' ?>"
            >
                <?= solicitud_e($mensaje[1]) ?>
            </div>

        <?php endif; ?>

        <!-- Comprobar los requisitos para enviar una solicitud -->
        <?php if (!$usuario): ?>

            <section class="sol-section">

                <h2>Comienza con tu cuenta</h2>

                <p>
                    Necesitas una cuenta activa de cliente sin minimarket
                    asignado para solicitar la incorporación.
                </p>

                <a class="sol-btn" href="login.php">
                    Iniciar sesión
                </a>

                <a href="registro.php">Crear cuenta</a>

            </section>

        <?php elseif ($pendiente): ?>

            <section class="sol-section">

                <h2>Solicitud en revisión</h2>

                <p>
                    Ya tienes una solicitud pendiente.
                    Espera la respuesta del administrador.
                </p>

            </section>

        <?php elseif (!$valido): ?>

            <section class="sol-section">

                <h2>Datos de cuenta incompletos</h2>

                <p>
                    Contacta al administrador para corregir tus datos
                    antes de enviar una solicitud.
                </p>

            </section>

        <?php else: ?>

            <!-- Formulario de incorporación del minimarket -->
            <form
                action="guardar_solicitud.php"
                method="post"
                enctype="multipart/form-data"
            >

                <input
                    type="hidden"
                    name="csrf"
                    value="<?= solicitud_e($_SESSION['csrf_solicitud']) ?>"
                >

                <!-- Datos del propietario -->
                <section class="sol-section">

                    <h2>01 · Datos del propietario</h2>

                    <p>Se obtienen de tu cuenta registrada.</p>

                    <dl class="sol-identidad">

                        <div>
                            <dt>Nombre</dt>
                            <dd><?= solicitud_e($usuario['nombre']) ?></dd>
                        </div>

                        <div>
                            <dt>RUT</dt>
                            <dd><?= solicitud_e($usuario['rut']) ?></dd>
                        </div>

                        <div>
                            <dt>Correo</dt>
                            <dd><?= solicitud_e($usuario['gmail']) ?></dd>
                        </div>

                    </dl>

                </section>

                <!-- Información comercial del minimarket -->
                <section class="sol-section">

                    <h2>02 · Información del minimarket</h2>

                    <div class="sol-grid">

                        <?php foreach ([
                            'nombre_minimarket' => [
                                'Nombre del minimarket',
                                255,
                                'text'
                            ],
                            'direccion' => [
                                'Dirección comercial',
                                255,
                                'text'
                            ],
                            'telefono' => [
                                'Teléfono de contacto',
                                15,
                                'tel'
                            ]
                        ] as $campo => $config): ?>

                            <label>

                                <?= $config[0] ?>

                                <input
                                    name="<?= $campo ?>"
                                    type="<?= $config[2] ?>"
                                    maxlength="<?= $config[1] ?>"
                                    value="<?= solicitud_e($datos[$campo] ?? '') ?>"
                                    required
                                >

                            </label>

                        <?php endforeach; ?>

                        <label>

                            Zona

                            <select name="id_zona" required>

                                <option value="">
                                    Selecciona una zona
                                </option>

                                <?php while ($zona = $zonas->fetch_assoc()): ?>

                                    <option
                                        value="<?= (int) $zona['id'] ?>"
                                        <?= (string) $zona['id'] === ($datos['id_zona'] ?? '')
                                            ? 'selected'
                                            : '' ?>
                                    >
                                        <?= solicitud_e($zona['nombre']) ?>
                                    </option>

                                <?php endwhile; ?>

                            </select>

                        </label>

                    </div>

                    <label>

                        Descripción (opcional)

                        <textarea name="descripcion" maxlength="500" rows="4"><?= solicitud_e($datos['descripcion'] ?? '') ?></textarea>

                    </label>

                    <label class="sol-upload">

                        Fotografía del minimarket (opcional)

                        <small>JPG, PNG o WEBP · Máximo 2 MB</small>

                        <input
                            type="file"
                            name="imagen"
                            accept="image/jpeg,image/png,image/webp"
                        >

                    </label>

                </section>

                <!-- Documentación para la revisión administrativa -->
                <section class="sol-section">

                    <h2>03 · Documentación comercial</h2>

                    <p>
                        Adjunta tu patente comercial municipal
                        para la revisión administrativa.
                    </p>

                    <label class="sol-upload">

                        Patente comercial municipal (obligatoria)

                        <small>PDF, JPG o PNG · Máximo 5 MB</small>

                        <input
                            type="file"
                            name="documento_comercial"
                            accept="application/pdf,image/jpeg,image/png"
                            required
                        >

                    </label>

                    <p class="sol-note">
                        El documento se guarda de forma privada
                        y no se publica en el catálogo.
                    </p>

                </section>

                <button class="sol-btn" type="submit">
                    Enviar solicitud
                </button>

            </form>

        <?php endif; ?>

        <a class="sol-back" href="index.php">
            Volver al inicio
        </a>

    </main>

    <script src="js/navbar.js" defer></script>

</body>

</html>