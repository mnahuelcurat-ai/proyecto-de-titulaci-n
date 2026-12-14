<?php

require_once __DIR__ . '/includes/auth_ui.php';

mk_auth_start();

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

require __DIR__ . '/conexion.php';

// Obtener los datos de la sesión
$id = (int) ($_SESSION['id_usuario'] ?? 0);
$rol = $_SESSION['rol'] ?? '';

// Comprobar que el usuario tenga un rol permitido
if (
    !$id ||
    !in_array(
        $rol,
        ['cliente', 'trabajador', 'repartidor', 'dueno', 'admin'],
        true
    )
) {
    header('Location: login.php');
    exit;
}


// Consultar los datos de una cuenta
function cuenta_usuario(
    mysqli $conexion,
    int $id,
    bool $bloquear = false
): ?array {

    $stmt = $conexion->prepare(
        'SELECT
            id_usuario,
            nombre,
            rol,
            activo,
            id_minimarket,
            contrasena
        FROM usuarios
        WHERE id_usuario = ?'
        . ($bloquear ? ' FOR UPDATE' : '')
    );

    $stmt->bind_param('i', $id);
    $stmt->execute();

    return $stmt->get_result()->fetch_assoc();
}


// Comprobar los permisos para modificar una cuenta
function cuenta_permite(array $actor, array $destino): bool {

    // Ambas cuentas deben estar activas
    if (!$actor['activo'] || !$destino['activo']) {
        return false;
    }

    // El usuario puede modificar su propia cuenta
    if ($actor['id_usuario'] === $destino['id_usuario']) {
        return true;
    }

    // El administrador puede modificar otras cuentas
    if ($actor['rol'] === 'admin') {
        return true;
    }

    // El propietario puede modificar las cuentas de su equipo
    return $actor['rol'] === 'dueno'
        && (int) $actor['id_minimarket'] > 0
        && (int) $actor['id_minimarket'] === (int) $destino['id_minimarket']
        && in_array(
            $destino['rol'],
            ['trabajador', 'repartidor'],
            true
        );
}


// Obtener el identificador de la cuenta que se desea modificar
$destinoId = isset($_GET['id'])
    ? filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT)
    : $id;

// Consultar la cuenta del usuario que realiza la operación
$actor = cuenta_usuario($conexion, $id);

// Comprobar que la cuenta y su rol continúen habilitados
if (
    !$actor ||
    !$actor['activo'] ||
    $actor['rol'] !== $rol
) {
    header('Location: cerrar_sesion.php');
    exit;
}

// Consultar la cuenta de destino
$destino = $destinoId > 0
    ? cuenta_usuario($conexion, $destinoId)
    : null;

// Validar los permisos sobre la cuenta de destino
if (!$destino || !cuenta_permite($actor, $destino)) {
    http_response_code(403);
    exit('No tienes permiso para modificar esta cuenta.');
}

// Determinar si se está modificando la cuenta propia
$propia = $id === $destinoId;

// Establecer la ruta de regreso según el rol y la operación
$volver = $propia
    ? [
        'cliente' => 'index.php',
        'admin' => 'admin/admin.php',
        'dueno' => 'panel_dueno.php',
        'trabajador' => 'panel_trabajador.php',
        'repartidor' => 'panel_repartidor.php'
    ][$rol]
    : (
        $rol === 'admin'
            ? 'admin/usuarios_admin.php'
            : 'personal/equipo.php'
    );


// Procesar el cambio de contraseña
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $transaccion = false;

    try {

        // Validar el token de seguridad CSRF
        if (!mk_auth_csrf()) {
            throw new DomainException(
                'Solicitud inválida. Recarga la página.'
            );
        }

        // Obtener las contraseñas del formulario
        $actual = mk_post('actual');
        $nueva = mk_post('nueva');

        // Validar la longitud y el contenido de la nueva contraseña
        if (
            strlen($nueva) < 8 ||
            strlen($nueva) > 72 ||
            str_contains($nueva, "\0")
        ) {
            throw new DomainException(
                'La contraseña debe tener entre 8 y 72 bytes y no contener caracteres nulos.'
            );
        }

        // Comprobar que las contraseñas coincidan
        if ($nueva !== mk_post('confirmacion')) {
            throw new DomainException(
                'Las contraseñas no coinciden.'
            );
        }

        // Iniciar la transacción
        $conexion->begin_transaction();

        $transaccion = true;

        // Bloquear las cuentas en orden para reducir conflictos concurrentes
        $primero = cuenta_usuario(
            $conexion,
            min($id, $destinoId),
            true
        );

        $segundo = $propia
            ? $primero
            : cuenta_usuario(
                $conexion,
                max($id, $destinoId),
                true
            );

        $actor = $id <= $destinoId
            ? $primero
            : $segundo;

        $destino = $id <= $destinoId
            ? $segundo
            : $primero;

        // Revalidar los permisos antes de realizar la actualización
        if (
            !$actor ||
            !$destino ||
            $actor['rol'] !== $rol ||
            !cuenta_permite($actor, $destino)
        ) {
            throw new DomainException(
                'La cuenta ya no está disponible.'
            );
        }

        // Verificar la contraseña del usuario responsable
        if (
            strlen($actual) > 72 ||
            str_contains($actual, "\0") ||
            !password_verify(
                $actual,
                (string) $actor['contrasena']
            )
        ) {
            throw new DomainException(
                'Tu contraseña actual es incorrecta.'
            );
        }

        // Impedir que se reutilice la contraseña actual de la cuenta de destino
        if (
            password_verify(
                $nueva,
                (string) $destino['contrasena']
            )
        ) {
            throw new DomainException(
                'La nueva contraseña debe ser diferente de la anterior.'
            );
        }

        // Generar el hash de la nueva contraseña
        $hash = password_hash($nueva, PASSWORD_DEFAULT);

        // Actualizar las credenciales de la cuenta de destino
        $stmt = $conexion->prepare(
            'UPDATE usuarios
            SET contrasena = ?,
                fecha_cambio_clave = NOW(),
                version_sesion = version_sesion + 1
            WHERE id_usuario = ?'
        );

        $stmt->bind_param('si', $hash, $destinoId);
        $stmt->execute();

        // Determinar el tipo de operación realizada
        $accion = $propia
            ? 'cambio_voluntario'
            : (
                $rol === 'admin'
                    ? 'restablecimiento_admin'
                    : 'restablecimiento_dueno'
            );

        // Registrar la operación en la auditoría de contraseñas
        $stmt = $conexion->prepare(
            'INSERT INTO auditoria_contrasenas (
                id_usuario,
                id_responsable,
                accion
            ) VALUES (?, ?, ?)'
        );

        $stmt->bind_param(
            'iis',
            $destinoId,
            $id,
            $accion
        );

        $stmt->execute();

        // Confirmar los cambios
        $conexion->commit();

        $transaccion = false;

        // Renovar el identificador de sesión si es la cuenta propia
        if ($propia) {
            session_regenerate_id(true);
        }

        notificar(
            'exito',
            'Contraseña actualizada',
            'Los cambios se guardaron correctamente.'
        );

    } catch (Throwable $ex) {

        // Revertir los cambios pendientes
        if ($transaccion) {
            $conexion->rollback();
        }

        // Registrar los errores internos
        if (!$ex instanceof DomainException) {
            error_log(
                'Error al cambiar contraseña: ' . get_class($ex)
            );
        }

        notificar(
            'error',
            'No se pudo cambiar la contraseña',
            $ex instanceof DomainException
                ? $ex->getMessage()
                : 'Inténtalo nuevamente.'
        );
    }

    // Redirigir después de procesar el formulario
    header(
        'Location: mi_cuenta.php'
        . ($propia ? '' : '?id=' . $destinoId),
        true,
        303
    );

    exit;
}

mk_auth_header(
    $propia ? 'Mi cuenta' : 'Restablecer contraseña'
);

?>

<p class="mk-muted">
    <?= $propia
        ? 'Actualiza tu contraseña de acceso.'
        : 'Cuenta: ' . mk_e($destino['nombre']) ?>
</p>

<!-- Formulario de cambio de contraseña -->
<form method="post">

    <input
        type="hidden"
        name="csrf"
        value="<?= mk_e($_SESSION['mk_auth_csrf']) ?>"
    >

    <?php

    mk_auth_field(
        'actual',
        'Tu contraseña actual',
        'password',
        '',
        'current-password'
    );

    mk_auth_field(
        'nueva',
        'Nueva contraseña',
        'password',
        '',
        'new-password',
        72
    );

    mk_auth_field(
        'confirmacion',
        'Confirmar nueva contraseña',
        'password',
        '',
        'new-password',
        72
    );

    ?>

    <p class="mk-muted">
        Utiliza al menos 8 caracteres (máximo 72 bytes).
    </p>

    <button class="mk-btn mk-auth-submit" type="submit">
        Guardar contraseña
    </button>

</form>

<div class="mk-auth-switch">

    <a href="<?= mk_e($volver) ?>">
        Volver al panel
    </a>

</div>

<?php mk_auth_footer(); ?>