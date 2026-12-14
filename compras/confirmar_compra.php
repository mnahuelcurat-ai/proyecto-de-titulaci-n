<?php

require_once __DIR__ . '/comun.php';

// Consultar el carrito del usuario
$c = filas_compra(
    'SELECT id_carrito
     FROM carritos
     WHERE id_usuario = ?',
    'i',
    $id_usuario
);

$items = $c ? items_compra((int) $c[0]['id_carrito']) : [];

$error = '';

// Validar el carrito y obtener el resumen de compra
try {

    if (!$items) {
        throw new DomainException('Tu carrito está vacío.');
    }

    [$grupos, $total] = resumen_compra($items);

} catch (DomainException $ex) {

    $error = $ex->getMessage();
}

// Preparar la sesión de confirmación antes de enviar HTML
header('Cache-Control: no-store');

if (!$error) {

    $token = bin2hex(random_bytes(32));

    $_SESSION['checkout'] = [
        'token' => $token,
        'firma' => firma_compra($items)
    ];
}

?>

<!DOCTYPE html>
<html lang="es">

<head>

    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <title>Finaliza tu compra | MiniAppKet</title>

    <link rel="icon" href="../assets/img/identidad/favicon.svg">

    <link rel="stylesheet" href="../css/variables.css">
    <link rel="stylesheet" href="../css/navbar.css">
    <link rel="stylesheet" href="../css/compras.css">

    <script defer src="../js/navbar.js"></script>
    <script defer src="../js/compras.js"></script>

</head>

<body>

    <?php require __DIR__ . '/../includes/navbar.php'; ?>

    <main class="ck-main">

        <!-- Progreso de la compra -->

        <nav class="ck-pasos" aria-label="Progreso de compra">

            <a href="../carrito/ver_carrito.php">1. Carrito</a>

            <span aria-current="step">2. Confirmación</span>

            <span>3. Compra realizada</span>

        </nav>

        <header class="ck-hero">

            <small>MINIAPPKET · CHECKOUT</small>

            <h1>Finaliza tu compra</h1>

            <p>Elige cómo recibir tus productos y tu método de pago.</p>

        </header>

        <?php if ($error): ?>

            <!-- Mensaje de error del carrito -->

            <section class="ck-card">

                <p role="alert" class="ck-error"><?= e($error) ?></p>

                <a href="../carrito/ver_carrito.php">Volver al carrito</a>

            </section>

        <?php else: ?>

            <!-- Formulario de confirmación de compra -->

            <form
                id="checkout"
                method="post"
                action="procesar_compra.php"
                class="ck-layout"
            >

                <input
                    type="hidden"
                    name="csrf"
                    value="<?= e($_SESSION['csrf_carrito']) ?>"
                >

                <input
                    type="hidden"
                    name="token"
                    value="<?= e($token) ?>"
                >

                <div class="ck-contenido">

                    <h2>1. Modalidad de entrega</h2>

                    <!-- Productos agrupados por minimarket -->

                    <?php foreach ($grupos as $id => $g): ?>

                        <?php

                        // Comprobar la disponibilidad del delivery
                        $disponible = $g['delivery']
                            && $g['subtotal'] >= $g['minimo']
                            && $g['radio'] > 0;

                        // Informar las condiciones de entrega del comercio
                        $motivo = !$g['delivery']
                            ? 'Este comercio no ofrece delivery.'
                            : (
                                $g['subtotal'] < $g['minimo']
                                    ? 'Faltan ' . dinero($g['minimo'] - $g['subtotal']) . ' para el mínimo de delivery.'
                                    : (
                                        $g['radio'] <= 0
                                            ? 'Cobertura no configurada.'
                                            : 'Cobertura informativa: ' . $g['radio'] . ' km.'
                                    )
                            );

                        ?>

                        <section class="ck-card">

                            <h3><?= e($g['nombre']) ?></h3>

                            <?php foreach ($g['items'] as $p): ?>

                                <div class="ck-linea">

                                    <span>
                                        <?= e($p['nombre']) ?> × <?= (int) $p['cantidad'] ?>
                                    </span>

                                    <strong>
                                        <?= dinero((int) $p['precio'] * (int) $p['cantidad']) ?>
                                    </strong>

                                </div>

                            <?php endforeach; ?>

                            <div class="ck-linea ck-subtotal">

                                <strong>Subtotal</strong>

                                <strong><?= dinero($g['subtotal']) ?></strong>

                            </div>

                            <!-- Modalidad de entrega del minimarket -->

                            <fieldset>

                                <legend>¿Cómo quieres recibir este pedido?</legend>

                                <label class="ck-opcion">

                                    <input
                                        type="radio"
                                        class="modalidad"
                                        name="modalidad[<?= (int) $id ?>]"
                                        value="retiro"
                                        data-costo="0"
                                        checked
                                        required
                                    >

                                    <span>

                                        <strong>Retiro en tienda</strong>

                                        <small>Sin costo adicional</small>

                                    </span>

                                </label>

                                <label class="ck-opcion">

                                    <input
                                        type="radio"
                                        class="modalidad"
                                        name="modalidad[<?= (int) $id ?>]"
                                        value="delivery"
                                        data-costo="<?= (int) $g['costo'] ?>"
                                        <?= $disponible ? '' : 'disabled' ?>
                                    >

                                    <span>

                                        <strong>
                                            Entrega a domicilio · <?= dinero($g['costo']) ?>
                                        </strong>

                                        <small><?= e($motivo) ?></small>

                                    </span>

                                </label>

                            </fieldset>

                        </section>

                    <?php endforeach; ?>

                    <!-- Dirección de entrega -->

                    <section class="ck-card" id="ck-direccion">

                        <label for="direccion">
                            <strong>Dirección de entrega</strong>
                        </label>

                        <input
                            id="direccion"
                            name="direccion"
                            maxlength="255"
                            placeholder="Calle, número, comuna y sector"
                            autocomplete="street-address"
                        >

                        <p class="ck-muted">
                            Obligatoria si eliges delivery.
                            La cobertura debe confirmarse con el comercio;
                            no se calcula automáticamente.
                        </p>

                    </section>

                    <!-- Selección del método de pago -->

                    <section class="ck-card">

                        <h2>2. Método de pago</h2>

                        <fieldset>

                            <legend>Selecciona una opción</legend>

                            <?php foreach ([
                                'debito' => [
                                    'Tarjeta de débito',
                                    'Pago con saldo disponible'
                                ],
                                'credito' => [
                                    'Tarjeta de crédito',
                                    'Simulación de pago con tarjeta'
                                ],
                                'transferencia' => [
                                    'Transferencia bancaria',
                                    'Simulación de transferencia'
                                ]
                            ] as $valor => $pago): ?>

                                <label class="ck-opcion">

                                    <input
                                        type="radio"
                                        name="metodo_pago"
                                        value="<?= e($valor) ?>"
                                        <?= $valor === 'debito' ? 'checked' : '' ?>
                                        required
                                    >

                                    <span>

                                        <strong><?= e($pago[0]) ?></strong>

                                        <small><?= e($pago[1]) ?></small>

                                    </span>

                                </label>

                            <?php endforeach; ?>

                        </fieldset>

                        <p class="ck-aviso">
                            Pago simulado: no solicitamos datos bancarios
                            ni realizamos cobros reales.
                        </p>

                    </section>

                </div>

                <!-- Resumen general de la compra -->

                <aside class="ck-card ck-resumen">

                    <h2>Resumen de tu compra</h2>

                    <p class="ck-muted">
                        <?= count($grupos) ?> comercio(s)
                    </p>

                    <div class="ck-linea">

                        <span>Productos</span>

                        <strong><?= dinero($total) ?></strong>

                    </div>

                    <div class="ck-linea">

                        <span>Envíos</span>

                        <strong id="envios">$0</strong>

                    </div>

                    <div class="ck-linea ck-total" aria-live="polite">

                        <strong>Total a pagar</strong>

                        <strong
                            id="total"
                            data-base="<?= (int) $total ?>"
                        >
                            <?= dinero($total) ?>
                        </strong>

                    </div>

                    <button class="ck-confirmar" type="submit">
                        Confirmar pago simulado
                    </button>

                    <p class="ck-muted">
                        No se realizará ningún cargo real.
                    </p>

                    <a href="../carrito/ver_carrito.php">Volver al carrito</a>

                    <noscript>

                        <p class="ck-error">
                            Activa JavaScript para revisar el total
                            con delivery antes de confirmar.
                        </p>

                    </noscript>

                </aside>

            </form>

        <?php endif; ?>

    </main>

</body>

</html>