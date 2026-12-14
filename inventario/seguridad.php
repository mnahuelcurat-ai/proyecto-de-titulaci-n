<?php
session_start();
mysqli_report(MYSQLI_REPORT_ERROR | 
MYSQLI_REPORT_STRICT);

require_once __DIR__ . '/../conexion.php';

$id_usuario = (int)($_SESSION['id_usuario'] ?? 0);

if (!$id_usuario || !in_array($_SESSION['rol'] ?? '', ['trabajador', 'dueno'], true)) {
    header('Location: ../login.php'); exit;
}

$stmt = $conexion->prepare(
    "SELECT u.id_minimarket
    FROM usuarios u JOIN minimarkets m ON m.id_minimarket = u.id_minimarket
    WHERE u.id_usuario = ? AND u.activo = 1 AND m.actividad = 1
    AND u.rol = ?");

$rolActual = $_SESSION['rol'];
$stmt->bind_param('is', $id_usuario, $rolActual); 
    
$stmt->execute();

$usuario = $stmt->get_result()->fetch_assoc(); 
$stmt->close();

$id_minimarket = (int)($usuario['id_minimarket'] ?? 0);

if (!$id_minimarket) { 
    http_response_code(403); 
    exit('No tienes un minimarket asignado o tu cuenta no está activa.'); 
}

if (empty($_SESSION['csrf_inventario'])) 
    $_SESSION['csrf_inventario'] = bin2hex(random_bytes(32));

function e($valor) { 
    return htmlspecialchars((string)$valor, ENT_QUOTES, 'UTF-8'); 
}
