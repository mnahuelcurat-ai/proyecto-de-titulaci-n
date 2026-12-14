<?php

require __DIR__ . '/usuarios_seguridad.php';

// Obtener y validar el identificador del usuario
$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$id || $id < 1) {
    usuarios_volver('Usuario inválido.', true);
}

// Obtener los datos del usuario
function cargar_usuario(mysqli $conexion, int $id, bool $bloqueo = false): array {

    $stmt = $conexion->prepare(
        'SELECT
            id_usuario,
            nombre,
            rut,
            gmail,
            rol,
            id_minimarket,
            activo
         FROM usuarios
         WHERE id_usuario = ?' . ($bloqueo ? ' FOR UPDATE' : '')
    );

    $stmt->bind_param('i', $id);
    $stmt->execute();

    $fila = $stmt->get_result()->fetch_assoc();

    $stmt->close();

    if (!$fila) {
        throw new DomainException('Usuario no encontrado.');
    }

    return $fila;
}

// Comprobar la existencia del usuario
try {

    $usuario = cargar_usuario($conexion, $id);

} catch (DomainException $ex) {

    usuarios_volver($ex->getMessage(), true);

}

$mensaje = '';

// Procesar la actualización de los datos
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    usuarios_csrf();

    try {

        usuarios_bloquear($conexion);

        $usuario = cargar_usuario($conexion, $id, true);

        // Obtener los datos del formulario
        $nombre = trim((string) ($_POST['nombre'] ?? ''));
        $gmail = trim((string) ($_POST['gmail'] ?? ''));

        // Validar el nombre y correo electrónico
        if (
            $nombre === '' ||
            mb_strlen($nombre) > 100 ||
            strlen($gmail) > 150 ||
            !filter_var($gmail, FILTER_VALIDATE_EMAIL)
        ) {
            throw new DomainException('Revisa el nombre y correo.');
        }

        $rol = $usuario['rol'];
        $market = $usuario['id_minimarket'];

        // Solo las cuentas de cliente pueden recibir una primera asignación operativa manual
        if ($rol === 'cliente' && $market === null) {

            $rol = $_POST['rol'] ?? 'cliente';

            if (!in_array($rol, ['cliente', 'trabajador', 'repartidor'], true)) {
                throw new DomainException('Rol no permitido.');
            }

            // Validar el minimarket asignado al personal
            if ($rol !== 'cliente') {

                $market = filter_var(
                    $_POST['id_minimarket'] ?? '',
                    FILTER_VALIDATE_INT
                );

                if (!$market || $market < 1) {
                    throw new DomainException('Selecciona un minimarket.');
                }

                $stmt = $conexion->prepare(
                    'SELECT id_minimarket
                     FROM minimarkets
                     WHERE id_minimarket = ?
                     AND actividad = 1
                     FOR UPDATE'
                );

                $stmt->bind_param('i', $market);
                $stmt->execute();

                if (!$stmt->get_result()->num_rows) {
                    throw new DomainException('Minimarket no disponible.');
                }

                $stmt->close();
            }
        }

        // Actualizar los datos del usuario
        $stmt = $conexion->prepare(
            'UPDATE usuarios
             SET nombre = ?,
                 gmail = ?,
                 rol = ?,
                 id_minimarket = ?
             WHERE id_usuario = ?'
        );

        $stmt->bind_param('sssii', $nombre, $gmail, $rol, $market, $id);
        $stmt->execute();
        $stmt->close();

        // Confirmar los cambios
        $conexion->commit();

        usuarios_volver('Usuario actualizado.');

    } catch (Throwable $ex) {

        // Revertir los cambios en caso de error
        $conexion->rollback();

        $mensaje = $ex instanceof DomainException
            ? $ex->getMessage()
            : (
                $ex->getCode() === 1062
                    ? 'El correo ya está registrado.'
                    : 'No se pudo actualizar la cuenta.'
            );

        if (!($ex instanceof DomainException)) {
            error_log($ex->getMessage());
        }
    }
}

// Obtener los minimarkets registrados
$minimarkets = $conexion->query(
    'SELECT id_minimarket, nombre, actividad
     FROM minimarkets
     ORDER BY nombre'
)->fetch_all(MYSQLI_ASSOC);

// Determinar si el usuario puede recibir una asignación
$asignable = $usuario['rol'] === 'cliente' &&
             $usuario['id_minimarket'] === null;

?>

<!DOCTYPE html>
<html lang="es">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <title>Usuarios | MiniAppKet</title>

    <link rel="stylesheet" href="../css/variables.css">
    <link rel="stylesheet" href="../css/paneles.css">
    <link rel="stylesheet" href="../css/usuarios-admin.css">

</head>

<body>

    <div class="panel-layout">

        <?php require __DIR__ . '/usuarios_sidebar.php'; ?>

        <main class="panel-main">

            <section class="panel-hero">

                <p class="panel-kicker">USUARIOS</p>

                <h1>Editar usuario</h1>

                <p>
                    Actualiza los datos sin alterar la vinculación comercial existente.
                </p>

            </section>

            <!-- Mensaje de error -->

            <?php if ($mensaje): ?>

                <p role="alert" class="ua-msg ua-error">
                    <?= e($mensaje) ?>
                </p>

            <?php endif; ?>

            <!-- Formulario de edición del usuario -->

            <form method="post" class="ua-edit">

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= e($_SESSION['csrf_token']) ?>"
                >

                <label>
                    Nombre

                    <input
                        name="nombre"
                        maxlength="100"
                        required
                        value="<?= e($_POST['nombre'] ?? $usuario['nombre']) ?>"
                    >
                </label>

                <label>
                    RUT

                    <input
                        readonly
                        value="<?= e($usuario['rut']) ?>"
                    >
                </label>

                <label>
                    Correo

                    <input
                        type="email"
                        name="gmail"
                        maxlength="150"
                        required
                        value="<?= e($_POST['gmail'] ?? $usuario['gmail']) ?>"
                    >
                </label>

                <!-- Asignación de rol y minimarket -->

                <?php if ($asignable): ?>

                    <label>
                        Rol

                        <select name="rol">

                            <?php foreach ([
                                'cliente' => 'Cliente',
                                'trabajador' => 'Trabajador',
                                'repartidor' => 'Repartidor'
                            ] as $k => $v): ?>

                                <option
                                    value="<?= e($k) ?>"
                                    <?= ($_POST['rol'] ?? 'cliente') === $k ? 'selected' : '' ?>
                                >
                                    <?= e($v) ?>
                                </option>

                            <?php endforeach; ?>

                        </select>
                    </label>

                    <label>
                        Minimarket (solo para personal)

                        <select name="id_minimarket">

                            <option value="">Sin asignar</option>

                            <?php foreach ($minimarkets as $m): ?>

                                <?php if ($m['actividad']): ?>

                                    <option
                                        value="<?= (int) $m['id_minimarket'] ?>"
                                        <?= (string) ($_POST['id_minimarket'] ?? '') === (string) $m['id_minimarket'] ? 'selected' : '' ?>
                                    >
                                        <?= e($m['nombre']) ?>
                                    </option>

                                <?php endif; ?>

                            <?php endforeach; ?>

                        </select>
                    </label>

                <?php else: ?>

                    <!-- Mostrar la vinculación comercial existente -->

                    <label>
                        Rol

                        <input
                            readonly
                            value="<?= e($usuario['rol'] === 'dueno' ? 'Dueño' : $usuario['rol']) ?>"
                        >
                    </label>

                    <label>
                        Minimarket

                        <input
                            readonly
                            value="<?php

                                $nombreMarket = 'Sin asignar';

                                foreach ($minimarkets as $m) {

                                    if ((int) $m['id_minimarket'] === (int) $usuario['id_minimarket']) {
                                        $nombreMarket = $m['nombre'];
                                    }
                                }

                                echo e($nombreMarket);

                            ?>"
                        >
                    </label>

                <?php endif; ?>

                <!-- Cambio de contraseña para usuarios activos -->

                <?php if ($usuario['activo']): ?>

                    <p>
                        <a href="../mi_cuenta.php?id=<?= (int) $id ?>">
                            Cambiar contraseña
                        </a>
                    </p>

                <?php endif; ?>

                <button>Guardar cambios</button>

                <a href="usuarios_admin.php">Volver</a>

            </form>

        </main>

    </div>

</body>

</html>