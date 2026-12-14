<?php

require_once __DIR__ . '/../inventario/seguridad.php';
require_once __DIR__ . '/../includes/verificar_rut.php';

// Verificar que el usuario sea propietario
if ($rolActual !== 'dueno') {
    http_response_code(403);
    exit('Acceso exclusivo del propietario.');
}

// Generar el token de seguridad CSRF
if (empty($_SESSION['csrf_personal'])) {
    $_SESSION['csrf_personal'] = bin2hex(random_bytes(32));
}


// Obtener un campo de texto enviado mediante POST
function campo($nombre) {

    return is_string($_POST[$nombre] ?? null)
        ? $_POST[$nombre]
        : '';
}


// Procesar las operaciones sobre las cuentas del personal
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // Validar el token de seguridad
    if (!hash_equals($_SESSION['csrf_personal'], campo('csrf'))) {
        http_response_code(403);
        exit('Solicitud inválida.');
    }

    try {

        $conexion->begin_transaction();

        // Comprobar nuevamente la autorización antes de escribir
        $s = $conexion->prepare(
            "SELECT u.id_usuario
            FROM usuarios u
            JOIN minimarkets m
                ON m.id_minimarket = u.id_minimarket
            WHERE u.id_usuario = ?
                AND u.id_minimarket = ?
                AND u.rol = 'dueno'
                AND u.activo = 1
                AND m.actividad = 1
            FOR UPDATE"
        );

        $s->bind_param('ii', $id_usuario, $id_minimarket);
        $s->execute();

        if (!$s->get_result()->fetch_assoc()) {
            throw new DomainException('Acceso no autorizado.');
        }

        $s->close();

        // Obtener la acción y el identificador de la cuenta
        $accion = campo('accion');
        $id = filter_var(campo('id'), FILTER_VALIDATE_INT);

        // Verificar la pertenencia de las cuentas existentes
        if ($accion !== 'crear') {

            if (!$id || $id < 1) {
                throw new DomainException('Cuenta inválida.');
            }

            $s = $conexion->prepare(
                "SELECT activo, rol
                FROM usuarios
                WHERE id_usuario = ?
                    AND id_minimarket = ?
                    AND rol IN ('trabajador', 'repartidor')
                FOR UPDATE"
            );

            $s->bind_param('ii', $id, $id_minimarket);
            $s->execute();

            $cuenta = $s->get_result()->fetch_assoc();

            $s->close();

            if (!$cuenta) {
                throw new DomainException('Cuenta no disponible.');
            }
        }

        // Activar o desactivar una cuenta
        if ($accion === 'estado') {

            $activo = campo('activo');

            if (!in_array($activo, ['0', '1'], true)) {
                throw new DomainException('Estado inválido.');
            }

            // Impedir la desactivación si existen repartos pendientes
            if ($activo === '0') {

                $s = $conexion->prepare(
                    "SELECT id_reparto
                    FROM repartos
                    WHERE id_repartidor = ?
                        AND estado IN ('asignado', 'en_reparto')
                    FOR UPDATE"
                );

                $s->bind_param('i', $id);
                $s->execute();

                if ($s->get_result()->num_rows) {
                    throw new DomainException(
                        'La cuenta tiene repartos pendientes.'
                    );
                }

                $s->close();
            }

            $s = $conexion->prepare(
                'UPDATE usuarios
                SET activo = ?
                WHERE id_usuario = ?
                    AND id_minimarket = ?'
            );

            $s->bind_param('iii', $activo, $id, $id_minimarket);

        // Crear o editar una cuenta
        } elseif (in_array($accion, ['crear', 'editar'], true)) {

            $nombre = trim(campo('nombre'));
            $rut = normalizarRutValido(campo('rut'));
            $correo = trim(campo('gmail'));
            $rol = campo('rol');
            $clave = campo('clave');

            // Validar los datos personales y el rol
            if (
                $nombre === '' ||
                strlen($nombre) > 100 ||
                !$rut ||
                !filter_var($correo, FILTER_VALIDATE_EMAIL) ||
                strlen($correo) > 150 ||
                !in_array($rol, ['trabajador', 'repartidor'], true)
            ) {
                throw new DomainException(
                    'Revisa el nombre, RUT, correo y rol.'
                );
            }

            if ($accion === 'crear') {

                // Validar la contraseña y su confirmación
                if (
                    strlen($clave) < 8 ||
                    strlen($clave) > 72 ||
                    strpos($clave, "\0") !== false ||
                    $clave !== campo('confirmar')
                ) {
                    throw new DomainException(
                        'Usa una contraseña de 8 a 72 bytes y confírmala.'
                    );
                }

                // Proteger la contraseña antes de almacenarla
                $hash = password_hash($clave, PASSWORD_DEFAULT);

                // Registrar la nueva cuenta
                $s = $conexion->prepare(
                    'INSERT INTO usuarios (
                        nombre,
                        rut,
                        gmail,
                        rol,
                        contrasena,
                        id_minimarket,
                        activo
                    ) VALUES (?, ?, ?, ?, ?, ?, 1)'
                );

                $s->bind_param(
                    'sssssi',
                    $nombre,
                    $rut,
                    $correo,
                    $rol,
                    $hash,
                    $id_minimarket
                );

            } else {

                // Actualizar los datos y el rol sin modificar
                // la contraseña ni el historial de la cuenta
                $s = $conexion->prepare(
                    'UPDATE usuarios
                    SET nombre = ?,
                        rut = ?,
                        gmail = ?,
                        rol = ?
                    WHERE id_usuario = ?
                        AND id_minimarket = ?'
                );

                $s->bind_param(
                    'ssssii',
                    $nombre,
                    $rut,
                    $correo,
                    $rol,
                    $id,
                    $id_minimarket
                );
            }

        } else {

            throw new DomainException('Acción inválida.');
        }

        // Ejecutar y confirmar la operación
        $s->execute();
        $s->close();

        $conexion->commit();

        $_SESSION['personal_flash'] = [
            'exito',
            'Cambios guardados correctamente.'
        ];

    } catch (Throwable $ex) {

        // Revertir los cambios si ocurre un error
        $conexion->rollback();

        error_log($ex->getMessage());

        $_SESSION['personal_flash'] = [
            'error',
            $ex instanceof DomainException
                ? $ex->getMessage()
                : (
                    $ex->getCode() === 1062
                        ? 'El correo o RUT ya está registrado.'
                        : 'No se pudieron guardar los cambios.'
                )
        ];
    }

    // Regresar al panel de personal
    header('Location: equipo.php', true, 303);
    exit;
}


// Consultar el personal registrado en el minimarket
$s = $conexion->prepare(
    "SELECT
        id_usuario,
        nombre,
        rut,
        gmail,
        rol,
        activo
    FROM usuarios
    WHERE id_minimarket = ?
        AND rol IN ('trabajador', 'repartidor')
    ORDER BY activo DESC, nombre, id_usuario"
);

$s->bind_param('i', $id_minimarket);
$s->execute();

$equipo = $s->get_result()->fetch_all(MYSQLI_ASSOC);

$s->close();

// Recuperar el mensaje de la última operación
$flash = $_SESSION['personal_flash'] ?? null;

unset($_SESSION['personal_flash']);


// Generar el campo oculto de seguridad para los formularios
function tokenPersonal() {

    echo '<input type="hidden" name="csrf" value="'
        . e($_SESSION['csrf_personal'])
        . '">';
}

?>

<!DOCTYPE html>
<html lang="es">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <title>Mi equipo | MiniAppKet</title>

    <link rel="stylesheet" href="../css/variables.css">
    <link rel="stylesheet" href="../css/paneles.css">
    <link rel="stylesheet" href="../css/personal.css">

</head>

<body>

    <div class="panel-layout">

        <?php

        $prefijo = '../';
        $seccion = 'personal';

        require __DIR__ . '/../includes/sidebar_trabajador.php';

        ?>

        <main class="panel-main">

            <!-- Encabezado del panel -->
            <section class="panel-hero">

                <p class="panel-kicker">
                    ADMINISTRACIÓN DEL NEGOCIO
                </p>

                <h1>Mi equipo de trabajo</h1>

                <p>Administra las cuentas de tu minimarket.</p>

            </section>

            <!-- Mensaje de la última operación -->
            <?php if ($flash): ?>

                <p
                    role="status"
                    class="personal-msg <?= e($flash[0]) ?>"
                >
                    <?= e($flash[1]) ?>
                </p>

            <?php endif; ?>

            <!-- Indicadores del personal -->
            <div class="personal-kpis">

                <article>
                    Personal activo

                    <strong>
                        <?= count(array_filter(
                            $equipo,
                            fn($u) => (int) $u['activo'] === 1
                        )) ?>
                    </strong>
                </article>

                <article>
                    Personal inactivo

                    <strong>
                        <?= count(array_filter(
                            $equipo,
                            fn($u) => (int) $u['activo'] !== 1
                        )) ?>
                    </strong>
                </article>

            </div>

            <!-- Formulario de creación de cuentas -->
            <details class="personal-card">

                <summary>+ Crear cuenta</summary>

                <form method="post" class="personal-form">

                    <?php tokenPersonal(); ?>

                    <input type="hidden" name="accion" value="crear">

                    <label>
                        Nombre

                        <input
                            name="nombre"
                            required
                            maxlength="100"
                        >
                    </label>

                    <label>
                        RUT

                        <input
                            name="rut"
                            required
                            maxlength="12"
                        >
                    </label>

                    <label>
                        Correo

                        <input
                            name="gmail"
                            type="email"
                            required
                            maxlength="150"
                        >
                    </label>

                    <label>
                        Rol

                        <select name="rol">
                            <option value="trabajador">Trabajador</option>
                            <option value="repartidor">Repartidor</option>
                        </select>
                    </label>

                    <label>
                        Contraseña

                        <input
                            name="clave"
                            type="password"
                            autocomplete="new-password"
                            required
                            minlength="8"
                            maxlength="72"
                        >
                    </label>

                    <label>
                        Confirmar contraseña

                        <input
                            name="confirmar"
                            type="password"
                            autocomplete="new-password"
                            required
                            minlength="8"
                            maxlength="72"
                        >
                    </label>

                    <button>Crear cuenta</button>

                </form>

            </details>

            <!-- Listado del personal registrado -->
            <h2>Personal registrado</h2>

            <?php if (!$equipo): ?>

                <p class="personal-card">
                    Todavía no tienes personal registrado.
                </p>

            <?php endif; ?>

            <?php foreach ($equipo as $u): ?>

                <article class="personal-card">

                    <!-- Información general de la cuenta -->
                    <div class="personal-row">

                        <div>

                            <strong><?= e($u['nombre']) ?></strong>

                            <p>
                                <?= e($u['gmail']) ?> ·
                                <?= e(ucfirst($u['rol'])) ?>
                            </p>

                        </div>

                        <span class="personal-state <?= $u['activo'] ? 'on' : 'off' ?>">
                            <?= $u['activo'] ? 'Activo' : 'Inactivo' ?>
                        </span>

                    </div>

                    <!-- Formulario de edición -->
                    <details>

                        <summary>Editar datos</summary>

                        <form method="post" class="personal-form">

                            <?php tokenPersonal(); ?>

                            <input
                                type="hidden"
                                name="accion"
                                value="editar"
                            >

                            <input
                                type="hidden"
                                name="id"
                                value="<?= (int) $u['id_usuario'] ?>"
                            >

                            <label>
                                Nombre

                                <input
                                    name="nombre"
                                    required
                                    maxlength="100"
                                    value="<?= e($u['nombre']) ?>"
                                >
                            </label>

                            <label>
                                RUT

                                <input
                                    name="rut"
                                    required
                                    maxlength="12"
                                    value="<?= e($u['rut']) ?>"
                                >
                            </label>

                            <label>
                                Correo

                                <input
                                    name="gmail"
                                    type="email"
                                    required
                                    maxlength="150"
                                    value="<?= e($u['gmail']) ?>"
                                >
                            </label>

                            <label>
                                Rol

                                <select name="rol" required>

                                    <option
                                        value="trabajador"
                                        <?= $u['rol'] === 'trabajador' ? 'selected' : '' ?>
                                    >
                                        Trabajador
                                    </option>

                                    <option
                                        value="repartidor"
                                        <?= $u['rol'] === 'repartidor' ? 'selected' : '' ?>
                                    >
                                        Repartidor
                                    </option>

                                </select>
                            </label>

                            <p>
                                Si cambias el rol, el integrante deberá volver
                                a iniciar sesión para acceder a sus nuevos permisos.
                            </p>

                            <button>Guardar datos</button>

                        </form>

                    </details>

                    <!-- Restablecimiento de contraseña -->
                    <?php if ($u['activo']): ?>

                        <p>
                            <a href="../mi_cuenta.php?id=<?= (int) $u['id_usuario'] ?>">
                                Restablecer contraseña
                            </a>
                        </p>

                    <?php endif; ?>

                    <!-- Activación o desactivación de la cuenta -->
                    <form
                        method="post"
                        class="personal-status"
                        onsubmit="return confirm('¿Confirmas el cambio de estado de esta cuenta?')"
                    >

                        <?php tokenPersonal(); ?>

                        <input
                            type="hidden"
                            name="accion"
                            value="estado"
                        >

                        <input
                            type="hidden"
                            name="id"
                            value="<?= (int) $u['id_usuario'] ?>"
                        >

                        <input
                            type="hidden"
                            name="activo"
                            value="<?= $u['activo'] ? 0 : 1 ?>"
                        >

                        <button class="<?= $u['activo'] ? 'danger' : 'activate' ?>">
                            <?= $u['activo'] ? 'Desactivar' : 'Activar' ?>
                        </button>

                    </form>

                </article>

            <?php endforeach; ?>

        </main>

    </div>

</body>

</html>