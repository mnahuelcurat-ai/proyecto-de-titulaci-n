<?php

require_once __DIR__ . '/../inventario/seguridad.php';

// Verificar que el usuario sea el propietario del minimarket
if (($_SESSION['rol'] ?? '') !== 'dueno') {
    http_response_code(403);
    exit('Solo el propietario puede configurar el delivery.');
}

// Generar el token de seguridad CSRF
if (empty($_SESSION['csrf_delivery'])) {
    $_SESSION['csrf_delivery'] = bin2hex(random_bytes(32));
}

// Guardar una notificación y regresar a la configuración
function mensaje_delivery($tipo, $texto) {

    $_SESSION['mensaje_delivery'] = [
        'tipo' => $tipo,
        'texto' => $texto
    ];

    header('Location: configuracion.php', true, 303);
    exit;
}