<?php

require_once __DIR__ . '/comun.php';

// Mostrar encabezado de la página
cabecera_compra('Mis compras');

// Consultar el historial de compras del usuario
$rows = filas_compra(
    'SELECT
        id_compra,
        total,
        estado_pago,
        fecha_compra
    FROM compras
    WHERE id_usuario = ?
    ORDER BY id_compra DESC',
    'i',
    $id_usuario
);

// Verificar si el usuario tiene compras registradas
if (!$rows) {

    echo '<p>No tienes compras todavía.</p>';

}

?>

<!-- HISTORIAL DE COMPRAS -->

<?php foreach ($rows as $r): ?>

    <section>

        <!-- Enlace al detalle de la compra -->

        <a href="detalle_compra.php?id=<?= (int)$r['id_compra'] ?>">
            Compra #<?= (int)$r['id_compra'] ?>
        </a>

        <!-- Información de la compra -->

        <p>
            <?= e($r['fecha_compra']) ?> ·
            <?= dinero($r['total']) ?> ·
            <?= e($r['estado_pago']) ?>
        </p>

    </section>

<?php endforeach; ?>

<?php

// Mostrar pie de página
pie_compra();