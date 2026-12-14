<?php

require_once __DIR__ . '/../inventario/seguridad.php';

// Generar el token de seguridad CSRF
if (empty($_SESSION['csrf_pedidos'])) {
    $_SESSION['csrf_pedidos'] = bin2hex(random_bytes(32));
}

// Estados disponibles de los pedidos
$estados = [
    'pendiente' => 'Pendiente',
    'aceptado' => 'Aceptado',
    'en_preparacion' => 'En preparación',
    'listo' => 'Listo',
    'en_reparto' => 'En reparto',
    'entregado' => 'Entregado',
    'cancelado' => 'Cancelado'
];

// Transiciones de estado permitidas
$siguientes = [
    'pendiente' => 'aceptado',
    'aceptado' => 'en_preparacion',
    'en_preparacion' => 'listo',
    'listo' => 'en_reparto',
    'en_reparto' => 'entregado'
];


// Ejecutar consultas y obtener los resultados
function filas_pedido($sql, $tipos, ...$args) {

    global $conexion;

    $s = $conexion->prepare($sql);

    $s->bind_param($tipos, ...$args);
    $s->execute();

    $r = $s->get_result()->fetch_all(MYSQLI_ASSOC);

    $s->close();

    return $r;
}


// Formatear los montos en pesos chilenos
function monto_pedido($n) {

    return '$' . number_format($n, 0, ',', '.');
}


// Obtener el nombre de la modalidad de entrega
function modalidad_pedido($p) {

    return [
        'retiro' => 'Retiro en minimarket',
        'delivery' => 'Delivery'
    ][$p['modalidad_entrega'] ?? ''] ?? 'Modalidad no registrada';
}


// Generar el encabezado de las páginas de pedidos
function encabezado_pedido($titulo) {

    echo '<!doctype html>
    <html lang="es">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width,initial-scale=1">

        <title>' . e($titulo) . ' | MiniAppKet</title>

        <link rel="stylesheet" href="../css/variables.css">
        <link rel="stylesheet" href="../css/paneles.css">
        <link rel="stylesheet" href="../css/pedidos.css">

        <script defer src="../js/pedidos.js"></script>
    </head>
    <body>
        <div class="panel-layout">';

    // Configurar e incorporar el menú lateral
    $prefijo = '../';
    $seccion = 'pedidos';

    require __DIR__ . '/../includes/sidebar_trabajador.php';

    echo '<main class="panel-main ped">
        <p class="ped-muted">Mi minimarket / Pedidos</p>
        <h1>' . e($titulo) . '</h1>';

    // Mostrar el mensaje de la última operación
    if (isset($_SESSION['mensaje_pedido'])) {

        echo '<p role="status" class="ped-message">'
            . e($_SESSION['mensaje_pedido'])
            . '</p>';

        unset($_SESSION['mensaje_pedido']);
    }
}


// Mostrar las acciones disponibles para cada pedido
function accion_pedido($p) {

    global $siguientes, $estados;

    // Comprobar el estado del pago y la transición disponible
    if (
        $p['estado_pago'] !== 'aprobado' ||
        !isset($siguientes[$p['estado']])
    ) {
        return;
    }

    // Derivar los pedidos con delivery al módulo de repartos
    if (
        $p['modalidad_entrega'] === 'delivery' &&
        in_array($p['estado'], ['listo', 'en_reparto'], true)
    ) {
        echo '<p>
            <a href="../repartos/asignar_reparto.php?id='
                . (int) $p['id_pedido'] . '" class="ped-link">
                Gestionar reparto
            </a>
        </p>';

        return;
    }

    // Determinar el siguiente estado según la modalidad de entrega
    $sig = (
        $p['estado'] === 'listo' &&
        $p['modalidad_entrega'] === 'retiro'
    )
        ? 'entregado'
        : $siguientes[$p['estado']];

    // Generar el formulario para actualizar el estado
    echo '<form
        method="post"
        action="actualizar_estado.php"
        data-confirmar="' . e($estados[$sig]) . '"
    >
        <input
            type="hidden"
            name="csrf"
            value="' . e($_SESSION['csrf_pedidos']) . '"
        >

        <input
            type="hidden"
            name="id"
            value="' . (int) $p['id_pedido'] . '"
        >

        <input
            type="hidden"
            name="estado_actual"
            value="' . e($p['estado']) . '"
        >

        <button>Marcar: ' . e($estados[$sig]) . '</button>
    </form>';
}