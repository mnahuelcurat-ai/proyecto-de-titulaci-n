<?php

require_once __DIR__ . '/revision_seguridad.php';

// Obtener el identificador de la solicitud
$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

// Consultar el documento comercial asociado a la solicitud
$stmt = $conexion->prepare(
    'SELECT documento_comercial
     FROM solicitudes_minimarket
     WHERE id_solicitud = ?'
);

$stmt->bind_param('i', $id);
$stmt->execute();

$fila = $stmt->get_result()->fetch_assoc();

// Obtener la ruta privada del documento
try {

    $ruta = documento_revision($fila['documento_comercial'] ?? null);

} catch (Throwable $e) {

    $ruta = null;
}

// Comprobar la disponibilidad del documento
if (!$ruta) {
    http_response_code(404);
    exit('Documento no disponible.');
}

// Identificar la extensión y el tipo MIME permitido
$ext = pathinfo($ruta, PATHINFO_EXTENSION);

$mime = [
    'pdf' => 'application/pdf',
    'jpg' => 'image/jpeg',
    'png' => 'image/png'
][$ext];

// Verificar que el contenido coincida con el tipo de archivo esperado
if ((new finfo(FILEINFO_MIME_TYPE))->file($ruta) !== $mime) {
    http_response_code(404);
    exit('Documento no válido.');
}

// Configurar las cabeceras de seguridad y descarga
header('Content-Type: ' . $mime);
header('Content-Disposition: attachment; filename="patente-comercial.' . $ext . '"');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, no-store');
header('Content-Security-Policy: sandbox');

// Liberar la sesión antes de iniciar la descarga
session_write_close();

// Enviar el documento al administrador
readfile($ruta);