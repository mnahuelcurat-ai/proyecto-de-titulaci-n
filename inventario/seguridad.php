<?php
session_start();
mysqli_report(MYSQLI_REPORT_ERROR | 
MYSQLI_REPORT_STRICT);

require_once __DIR__ . '/../conexion.php';

$id_usuario = (int)($_SESSION['id_usuario'] ?? 0);

if (!$id_usuario || ($_SESSION['rol'] ?? '') !== 'trabajador') {
    header('Location: ../login.php'); exit;
}

$stmt = $conexion->prepare(
    "SELECT id_minimarket 
    FROM usuarios 
    WHERE id_usuario = ? 
    AND activo = 1 
    AND rol = 'trabajador'");

$stmt->bind_param(
    'i', $id_usuario); 
    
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
