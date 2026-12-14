<?php

require_once __DIR__ . '/revision_seguridad.php';

// Validar el método de solicitud y el token CSRF
if (
    $_SERVER['REQUEST_METHOD'] !== 'POST' ||
    !is_string($_POST['csrf'] ?? null) ||
    !hash_equals($_SESSION['csrf_revision_solicitud'], $_POST['csrf'])
) {
    http_response_code(403);
    exit('Solicitud no válida.');
}

// Obtener y validar los datos de la solicitud
$id = filter_input(INPUT_POST, 'id_solicitud', FILTER_VALIDATE_INT);
$accion = $_POST['accion'] ?? '';

if (!$id || !in_array($accion, ['aceptar', 'rechazar'], true)) {
    revision_volver('error', 'Acción no válida.');
}

try {

    $conexion->begin_transaction();

    // Obtener la solicitud pendiente y bloquear el registro
    $stmt = $conexion->prepare(
        "SELECT *
         FROM solicitudes_minimarket
         WHERE id_solicitud = ?
         AND estado = 'pendiente'
         FOR UPDATE"
    );

    $stmt->bind_param('i', $id);
    $stmt->execute();

    $s = $stmt->get_result()->fetch_assoc();

    $stmt->close();

    if (!$s) {
        throw new DomainException(
            'La solicitud ya fue procesada o no existe.'
        );
    }

    // Procesar la aprobación de la solicitud
    if ($accion === 'aceptar') {

        // Verificar las comprobaciones documentales
        foreach (['titular', 'direccion', 'vigencia', 'validez'] as $campo) {

            if (($_POST[$campo] ?? '') !== '1') {
                throw new DomainException(
                    'Completa las comprobaciones documentales.'
                );
            }
        }

        // Comprobar la disponibilidad del propietario y documento comercial
        if (
            !$s['id_usuario'] ||
            $s['id_minimarket'] ||
            !documento_revision($s['documento_comercial'])
        ) {
            throw new DomainException(
                'La solicitud no tiene propietario o documento disponible.'
            );
        }

        $uid = (int) $s['id_usuario'];

        // Obtener y bloquear la cuenta del solicitante
        $stmt = $conexion->prepare(
            "SELECT nombre, rut, gmail
             FROM usuarios
             WHERE id_usuario = ?
             AND activo = 1
             AND rol = 'cliente'
             AND id_minimarket IS NULL
             FOR UPDATE"
        );

        $stmt->bind_param('i', $uid);
        $stmt->execute();

        $u = $stmt->get_result()->fetch_assoc();

        $stmt->close();

        // Comprobar que los datos del solicitante coincidan con la solicitud
        if (
            !$u ||
            $u['nombre'] !== $s['nombre_dueno'] ||
            $u['rut'] !== $s['rut_dueno'] ||
            $u['gmail'] !== $s['gmail']
        ) {
            throw new DomainException(
                'La cuenta del solicitante ya no coincide con la solicitud o no está habilitada.'
            );
        }

        // Registrar el nuevo minimarket
        $stmt = $conexion->prepare(
            'INSERT INTO minimarkets (
                nombre,
                descripcion,
                direccion,
                id_zona,
                telefono,
                imagen,
                actividad
            ) VALUES (?, ?, ?, ?, ?, ?, 1)'
        );

        $stmt->bind_param(
            'sssiss',
            $s['nombre_minimarket'],
            $s['descripcion'],
            $s['direccion'],
            $s['id_zona'],
            $s['telefono'],
            $s['imagen']
        );

        $stmt->execute();

        $local = $conexion->insert_id;

        $stmt->close();

        // Cambiar el rol del solicitante y vincularlo al minimarket
        $stmt = $conexion->prepare(
            "UPDATE usuarios
             SET rol = 'dueno',
                 id_minimarket = ?
             WHERE id_usuario = ?
             AND rol = 'cliente'
             AND activo = 1
             AND id_minimarket IS NULL"
        );

        $stmt->bind_param('ii', $local, $uid);
        $stmt->execute();

        if ($stmt->affected_rows !== 1) {
            throw new DomainException(
                'No se pudo vincular al propietario.'
            );
        }

        $stmt->close();

        // Registrar la aprobación y los datos de la revisión
        $stmt = $conexion->prepare(
            "UPDATE solicitudes_minimarket
             SET estado = 'aceptada',
                 id_minimarket = ?,
                 id_revisor = ?,
                 fecha_revision = NOW(),
                 motivo_rechazo = NULL
             WHERE id_solicitud = ?"
        );

        $stmt->bind_param('iii', $local, $admin_id, $id);

    } else {

        // Obtener y validar el motivo de rechazo
        $motivo = is_string($_POST['motivo_rechazo'] ?? null)
            ? trim($_POST['motivo_rechazo'])
            : '';

        if ($motivo === '' || mb_strlen($motivo) > 2000) {
            throw new DomainException(
                'Indica un motivo de rechazo de hasta 2000 caracteres.'
            );
        }

        // Registrar el rechazo y los datos de la revisión
        $stmt = $conexion->prepare(
            "UPDATE solicitudes_minimarket
             SET estado = 'rechazada',
                 motivo_rechazo = ?,
                 id_revisor = ?,
                 fecha_revision = NOW()
             WHERE id_solicitud = ?"
        );

        $stmt->bind_param('sii', $motivo, $admin_id, $id);
    }

    // Ejecutar la actualización de la solicitud
    $stmt->execute();
    $stmt->close();

    // Confirmar los cambios realizados
    $conexion->commit();

    revision_volver(
        'exito',
        $accion === 'aceptar'
            ? 'Minimarket aprobado y propietario vinculado.'
            : 'Solicitud rechazada.'
    );

} catch (Throwable $e) {

    // Revertir los cambios en caso de error
    $conexion->rollback();

    error_log('Revisión solicitud: ' . $e->getMessage());

    revision_volver(
        'error',
        $e instanceof DomainException
            ? $e->getMessage()
            : 'No se pudo procesar la solicitud. No se guardaron cambios.'
    );
}