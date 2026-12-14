<?php

session_start();

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

require_once __DIR__ . '/../conexion.php';

// Obtener el identificador del administrador
$id_admin = (int) ($_SESSION['id_usuario'] ?? 0);

// Comprobar que la cuenta corresponda a un administrador activo
$stmt = $conexion->prepare(
    "SELECT id_usuario
     FROM usuarios
     WHERE id_usuario = ?
     AND rol = 'admin'
     AND activo = 1"
);

$stmt->bind_param('i', $id_admin);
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
$_SESSION['csrf_token'] ??= bin2hex(random_bytes(32));

// Escapar los valores mostrados en HTML
function e($valor): string {

    return htmlspecialchars(
        (string) $valor,
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
}

// Validar el token CSRF recibido
function usuarios_csrf(): void {

    if (
        !is_string($_POST['csrf_token'] ?? null) ||
        !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])
    ) {
        http_response_code(403);
        exit('Solicitud inválida.');
    }
}

// Regresar al listado de usuarios con un mensaje
function usuarios_volver(string $mensaje, bool $error = false): void {

    $_SESSION['usuarios_mensaje'] = [$mensaje, $error];

    header('Location: usuarios_admin.php', true, 303);
    exit;
}

// Bloquear los registros administrativos durante una transacción
function usuarios_bloquear(mysqli $conexion): void {

    $conexion->begin_transaction();

    // Serializar cambios administrativos y proteger al último administrador
    $conexion->query(
        "SELECT id_usuario
         FROM usuarios
         WHERE rol = 'admin'
         ORDER BY id_usuario
         FOR UPDATE"
    )->fetch_all();

    $id = (int) $_SESSION['id_usuario'];

    // Comprobar nuevamente los permisos del administrador
    $stmt = $conexion->prepare(
        "SELECT id_usuario
         FROM usuarios
         WHERE id_usuario = ?
         AND rol = 'admin'
         AND activo = 1
         FOR UPDATE"
    );

    $stmt->bind_param('i', $id);
    $stmt->execute();

    if (!$stmt->get_result()->num_rows) {
        throw new DomainException(
            'Tu cuenta ya no tiene permisos.'
        );
    }

    $stmt->close();
}