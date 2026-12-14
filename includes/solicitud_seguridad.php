<?php

session_start();

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

require_once __DIR__ . '/../conexion.php';
require_once __DIR__ . '/verificar_rut.php';


// Escapar contenido antes de mostrarlo en HTML
function solicitud_e($valor): string {

    return htmlspecialchars(
        (string) $valor,
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
}


// Obtener los datos del usuario que realiza la solicitud
function solicitud_usuario(
    mysqli $conexion,
    bool $bloquear = false
): ?array {

    $id = (int) ($_SESSION['id_usuario'] ?? 0);

    $sql = "SELECT
                id_usuario,
                nombre,
                rut,
                gmail
            FROM usuarios
            WHERE id_usuario = ?
                AND activo = 1
                AND rol = 'cliente'
                AND id_minimarket IS NULL";

    // Permitir el bloqueo del registro durante una transacción
    $stmt = $conexion->prepare(
        $sql . ($bloquear ? ' FOR UPDATE' : '')
    );

    $stmt->bind_param('i', $id);
    $stmt->execute();

    $usuario = $stmt->get_result()->fetch_assoc();

    $stmt->close();

    return $usuario ?: null;
}


// Comprobar si el usuario tiene una solicitud pendiente
function solicitud_pendiente(mysqli $conexion, int $id): bool {

    $stmt = $conexion->prepare(
        "SELECT id_solicitud
        FROM solicitudes_minimarket
        WHERE id_usuario = ?
            AND estado = 'pendiente'
        LIMIT 1"
    );

    $stmt->bind_param('i', $id);
    $stmt->execute();

    $existe = $stmt->get_result()->num_rows > 0;

    $stmt->close();

    return $existe;
}


// Obtener la carpeta privada de documentos comerciales
function solicitud_carpeta_privada(): string {

    // En XAMPP, la carpeta se encuentra fuera de htdocs
    $raiz = realpath($_SERVER['DOCUMENT_ROOT'] ?? '');

    if (!$raiz || dirname($raiz) === $raiz) {
        throw new RuntimeException(
            'No se pudo determinar el almacenamiento privado.'
        );
    }

    $carpeta = dirname($raiz)
        . DIRECTORY_SEPARATOR
        . 'miniappket_documentos_privados';

    // Crear la carpeta si todavía no existe
    if (
        !is_dir($carpeta) &&
        !mkdir($carpeta, 0700, true) &&
        !is_dir($carpeta)
    ) {
        throw new RuntimeException(
            'No se pudo crear el almacenamiento privado.'
        );
    }

    $real = realpath($carpeta);

    // Verificar que el almacenamiento se encuentre fuera de la raíz pública
    if (
        !$real ||
        is_link($carpeta) ||
        stripos(
            $real . DIRECTORY_SEPARATOR,
            $raiz . DIRECTORY_SEPARATOR
        ) === 0
    ) {
        throw new RuntimeException(
            'Almacenamiento privado no válido.'
        );
    }

    return $real;
}


// Almacenar el mensaje y regresar al formulario de solicitud
function solicitud_volver(string $tipo, string $mensaje): void {

    $_SESSION['solicitud_mensaje'] = [$tipo, $mensaje];

    header('Location: solicitar_minimarket.php', true, 303);
    exit;
}