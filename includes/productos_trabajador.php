<?php

session_start();

// Verificar la sesión y el rol del usuario
if (
    !isset($_SESSION['id_usuario']) ||
    !in_array($_SESSION['rol'] ?? '', ['trabajador', 'dueno'], true)
) {
    header('Location: login.php');
    exit;
}

require_once __DIR__ . '/../conexion.php';
require_once __DIR__ . '/notificaciones.php';

$idUsuario = (int) $_SESSION['id_usuario'];
$rolActual = $_SESSION['rol'];

// Consultar el minimarket asociado al usuario
$stmt = $conexion->prepare(
    "SELECT
        m.id_minimarket,
        m.nombre
    FROM usuarios u
    JOIN minimarkets m
        ON m.id_minimarket = u.id_minimarket
    WHERE u.id_usuario = ?
        AND u.activo = 1
        AND u.rol = ?
        AND m.actividad = 1"
);

$stmt->bind_param('is', $idUsuario, $rolActual);
$stmt->execute();

$tienda = $stmt->get_result()->fetch_assoc();

$stmt->close();

// Comprobar que el usuario tenga acceso al minimarket
if (!$tienda) {
    http_response_code(403);
    exit('Cuenta sin acceso al minimarket.');
}

$id_minimarket = (int) $tienda['id_minimarket'];

// Generar el token de seguridad CSRF
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Escapar contenido antes de mostrarlo en HTML
function e($valor) {
    return htmlspecialchars(
        (string) $valor,
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
}