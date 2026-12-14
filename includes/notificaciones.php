<?php

// Almacenar una notificación en la sesión
function notificar(string $tipo, string $titulo, string $mensaje): void {

    if (session_status() !== PHP_SESSION_ACTIVE) {
        throw new LogicException('Inicia la sesión antes de notificar.');
    }

    // Validar el tipo de notificación
    $tipo = in_array(
        $tipo,
        ['exito', 'error', 'aviso', 'info'],
        true
    ) ? $tipo : 'info';

    $_SESSION['mk_notificaciones'][] = compact(
        'tipo',
        'titulo',
        'mensaje'
    );
}


// Mostrar las notificaciones almacenadas
function mostrarNotificaciones(): void {

    if (session_status() !== PHP_SESSION_ACTIVE) {
        throw new LogicException(
            'Inicia la sesión antes de mostrar notificaciones.'
        );
    }

    // Recuperar y eliminar las notificaciones de la sesión
    $mensajes = $_SESSION['mk_notificaciones'] ?? [];

    unset($_SESSION['mk_notificaciones']);

    echo '<div id="mk-notificaciones" aria-label="Notificaciones">';

    foreach ($mensajes as $m) {

        echo '<div hidden data-mk-flash';

        // Escapar los datos antes de incorporarlos al HTML
        foreach (['tipo', 'titulo', 'mensaje'] as $campo) {

            echo ' data-' . $campo . '="' . htmlspecialchars(
                $m[$campo],
                ENT_QUOTES | ENT_SUBSTITUTE,
                'UTF-8'
            ) . '"';
        }

        echo '></div>';
    }

    echo '</div>';
}