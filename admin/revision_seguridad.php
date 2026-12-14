<?php

require_once __DIR__ . '/../includes/solicitud_seguridad.php';

// Obtener el identificador del administrador
$admin_id = (int) ($_SESSION['id_usuario'] ?? 0);

// Comprobar que la cuenta corresponda a un administrador activo
$stmt = $conexion->prepare(
    "SELECT id_usuario
     FROM usuarios
     WHERE id_usuario = ?
     AND rol = 'admin'
     AND activo = 1"
);

$stmt->bind_param('i', $admin_id);
$stmt->execute();

if (
    ($_SESSION['rol'] ?? '') !== 'admin' ||
    !$stmt->get_result()->num_rows
) {
    http_response_code(403);
    exit('Acceso no permitido.');
}

$stmt->close();

// Generar el token de seguridad CSRF
$_SESSION['csrf_revision_solicitud'] ??= bin2hex(random_bytes(32));

// Validar y obtener la ruta del documento comercial
function documento_revision($nombre): ?string {

    // Comprobar el formato del nombre y la extensión del archivo
    if (
        !is_string($nombre) ||
        !preg_match('/\A[a-f0-9]{48}\.(pdf|jpg|png)\z/', $nombre)
    ) {
        return null;
    }

    $base = solicitud_carpeta_privada();
    $ruta = $base . DIRECTORY_SEPARATOR . $nombre;

    // Comprobar que el archivo exista y pueda ser leído
    if (
        is_link($ruta) ||
        !is_file($ruta) ||
        !is_readable($ruta)
    ) {
        return null;
    }

    return $ruta;
}

// Regresar al listado de solicitudes con un mensaje
function revision_volver(string $tipo, string $mensaje): void {

    $_SESSION['revision_mensaje'] = [$tipo, $mensaje];

    header('Location: solicitudes_minimarket.php', true, 303);
    exit;
}