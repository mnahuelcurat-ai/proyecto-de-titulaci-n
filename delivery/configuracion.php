<?php

require_once __DIR__ . '/seguridad.php';

// Obtener la configuración de delivery del minimarket
$stmt = $conexion->prepare(
    'SELECT
        nombre,
        actividad,
        delivery_disponible,
        costo_delivery,
        radio_delivery,
        monto_minimo_delivery,
        tiempo_preparacion
     FROM minimarkets
     WHERE id_minimarket = ?'
);

$stmt->bind_param('i', $id_minimarket);
$stmt->execute();

$m = $stmt->get_result()->fetch_assoc();

$stmt->close();

// Comprobar que el minimarket se encuentre activo
if (!$m || (int) $m['actividad'] !== 1) {
    http_response_code(403);
    exit('Minimarket no disponible.');
}

// Recuperar la notificación de la operación anterior
$mensaje = $_SESSION['mensaje_delivery'] ?? null;

unset($_SESSION['mensaje_delivery']);

// Configurar la navegación del panel
$prefijo = '../';
$seccion = 'delivery';

?>

<!DOCTYPE html>
<html lang="es">

<head>

    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <title>Configuración de delivery | MiniAppKet</title>

    <link rel="stylesheet" href="../css/variables.css">
    <link rel="stylesheet" href="../css/paneles.css">
    <link rel="stylesheet" href="../css/delivery.css">

    <script defer src="../js/delivery.js"></script>

</head>

<body>

    <div class="panel-layout">

        <?php require __DIR__ . '/../includes/sidebar_trabajador.php'; ?>

        <main class="panel-main">

            <header class="panel-hero">

                <span class="panel-kicker">PANEL DEL TRABAJADOR</span>

                <h1>Configuración de delivery</h1>

                <p>
                    <?= e($m['nombre']) ?> ·
                    Administra las condiciones de entrega de tu minimarket.
                </p>

            </header>

            <!-- Notificación de la configuración -->

            <?php if ($mensaje): ?>

                <p
                    class="delivery-message <?= e($mensaje['tipo']) ?>"
                    role="status"
                >
                    <?= e($mensaje['texto']) ?>
                </p>

            <?php endif; ?>

            <!-- Formulario de configuración de delivery -->

            <form
                method="post"
                action="guardar_configuracion.php"
                id="delivery-form"
                class="delivery-layout"
            >

                <input
                    type="hidden"
                    name="csrf"
                    value="<?= e($_SESSION['csrf_delivery']) ?>"
                >

                <section class="delivery-card">

                    <h2>Condiciones de entrega</h2>

                    <!-- Activación del servicio a domicilio -->

                    <label class="delivery-toggle">

                        <span>

                            <strong>Servicio a domicilio</strong>

                            <small>
                                Permite solicitar delivery en tu minimarket.
                            </small>

                        </span>

                        <input
                            type="checkbox"
                            name="delivery_disponible"
                            id="disponible"
                            value="1"
                            <?= $m['delivery_disponible'] ? 'checked' : '' ?>
                        >

                    </label>

                    <!-- Condiciones del servicio -->

                    <div class="delivery-fields">

                        <label>

                            Costo de envío ($)

                            <input
                                type="number"
                                name="costo_delivery"
                                id="costo"
                                min="0"
                                max="2147483647"
                                step="1"
                                required
                                value="<?= e($m['costo_delivery']) ?>"
                            >

                            <small>Tarifa fija por pedido.</small>

                        </label>

                        <label>

                            Compra mínima ($)

                            <input
                                type="number"
                                name="monto_minimo_delivery"
                                id="minimo"
                                min="0"
                                max="2147483647"
                                step="1"
                                required
                                value="<?= e($m['monto_minimo_delivery'] ?? 0) ?>"
                            >

                            <small>Monto mínimo en productos.</small>

                        </label>

                        <label>

                            Radio de cobertura (km)

                            <input
                                type="number"
                                name="radio_delivery"
                                id="radio"
                                min="<?= $m['delivery_disponible'] ? '0.01' : '0' ?>"
                                max="999.99"
                                step="0.01"
                                required
                                value="<?= e($m['radio_delivery'] ?? 0) ?>"
                            >

                            <small>Distancia referencial.</small>

                        </label>

                        <label>

                            Tiempo de preparación (min)

                            <input
                                type="number"
                                name="tiempo_preparacion"
                                id="tiempo"
                                min="1"
                                max="2147483647"
                                step="1"
                                required
                                value="<?= e($m['tiempo_preparacion'] ?? 30) ?>"
                            >

                            <small>Tiempo estimado de preparación.</small>

                        </label>

                    </div>

                    <p class="delivery-note">
                        El radio es informativo y no verifica la ubicación
                        del cliente. Desactivar el delivery conserva
                        las condiciones guardadas.
                    </p>

                    <button class="delivery-save" type="submit">
                        Guardar configuración
                    </button>

                </section>

                <!-- Vista previa de las condiciones de entrega -->

                <section
                    class="delivery-card delivery-preview"
                    aria-live="polite"
                >

                    <h2>Así lo verá el cliente</h2>

                    <h3><?= e($m['nombre']) ?></h3>

                    <p
                        id="vista-estado"
                        class="delivery-status <?= $m['delivery_disponible'] ? 'available' : '' ?>"
                    >
                        <?= $m['delivery_disponible']
                            ? 'Delivery disponible'
                            : 'Solo retiro en minimarket' ?>
                    </p>

                    <dl>

                        <div
                            data-delivery
                            <?= !$m['delivery_disponible'] ? 'hidden' : '' ?>
                        >

                            <dt>Costo de envío</dt>

                            <dd id="vista-costo">
                                $<?= number_format(
                                    (int) $m['costo_delivery'],
                                    0,
                                    ',',
                                    '.'
                                ) ?>
                            </dd>

                        </div>

                        <div
                            data-delivery
                            <?= !$m['delivery_disponible'] ? 'hidden' : '' ?>
                        >

                            <dt>Compra mínima</dt>

                            <dd id="vista-minimo">
                                $<?= number_format(
                                    (int) $m['monto_minimo_delivery'],
                                    0,
                                    ',',
                                    '.'
                                ) ?>
                            </dd>

                        </div>

                        <div
                            data-delivery
                            <?= !$m['delivery_disponible'] ? 'hidden' : '' ?>
                        >

                            <dt>Cobertura referencial</dt>

                            <dd id="vista-radio">
                                <?= e($m['radio_delivery']) ?> km
                            </dd>

                        </div>

                        <div>

                            <dt>Preparación</dt>

                            <dd id="vista-tiempo">
                                <?= e($m['tiempo_preparacion'] ?? 30) ?> minutos
                            </dd>

                        </div>

                    </dl>

                    <p class="delivery-note">
                        Vista previa de los valores del formulario.
                        Guarda los cambios para aplicarlos.
                    </p>

                </section>

            </form>

        </main>

    </div>

</body>

</html>