<?php

require_once __DIR__ . '/comun.php';

// Generar la cabecera de las páginas del historial de compras
function historial_cabecera($titulo) {

    global $conexion;

    header('Cache-Control: no-store');

    ?>

    <!DOCTYPE html>
    <html lang="es">

    <head>

        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width,initial-scale=1">

        <title><?= e($titulo) ?> | MiniAppKet</title>

        <link rel="icon" href="../assets/img/identidad/favicon.svg">

        <link rel="stylesheet" href="../css/variables.css">
        <link rel="stylesheet" href="../css/navbar.css">
        <link rel="stylesheet" href="../css/historial-compras.css">

        <script defer src="../js/navbar.js"></script>

    </head>

    <body>

        <?php require __DIR__ . '/../includes/navbar.php'; ?>

        <main class="hc-main">

            <header class="hc-hero">

                <small>MINIAPPKET · MI CUENTA</small>

                <h1><?= e($titulo) ?></h1>

            </header>

    <?php
}

// Obtener la etiqueta correspondiente al estado del pedido
function etiqueta_estado($estado, $modalidad = null) {

    return [
        'pendiente' => 'Pedido recibido',
        'aceptado' => 'Aceptado',
        'en_preparacion' => 'En preparación',

        'listo' => $modalidad === 'retiro'
            ? 'Listo para retirar'
            : 'Listo para despacho',

        'en_reparto' => 'En camino',

        'entregado' => $modalidad === 'retiro'
            ? 'Retirado'
            : 'Entregado',

        'cancelado' => 'Cancelado'

    ][$estado] ?? 'Estado no disponible';
}

// Obtener los pedidos asociados a una compra del usuario
function pedidos_historial($id, $usuario) {

    return filas_compra(
        'SELECT
            p.*,
            m.nombre
         FROM pedidos p
         JOIN minimarkets m
             ON m.id_minimarket = p.id_minimarket
         JOIN compras c
             ON c.id_compra = p.id_compra
         WHERE c.id_usuario = ?
         AND c.id_compra = ?
         ORDER BY p.id_pedido',
        'ii',
        $usuario,
        $id
    );
}

// Generar las etapas de seguimiento del pedido
function progreso_pedido($p) {

    $pasos = [
        'pendiente',
        'aceptado',
        'en_preparacion',
        'listo'
    ];

    // Incorporar la etapa de reparto cuando corresponda
    if ($p['modalidad_entrega'] !== 'retiro') {
        $pasos[] = 'en_reparto';
    }

    $pasos[] = 'entregado';

    // Identificar la posición del estado actual
    $pos = array_search($p['estado'], $pasos, true);

    // Asignar las etiquetas y clases visuales de cada etapa
    return array_map(function ($paso, $i) use ($p, $pos) {

        return [
            'texto' => etiqueta_estado(
                $paso,
                $p['modalidad_entrega']
            ),

            'clase' => $pos === false
                ? ''
                : (
                    $i === $pos
                        ? 'actual'
                        : ($i < $pos ? 'hecho' : '')
                )
        ];

    }, $pasos, array_keys($pasos));
}