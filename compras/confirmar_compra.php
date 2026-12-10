<?php

require_once __DIR__ . '/comun.php';

// Consultar el carrito del usuario
$c = filas_compra(
    'SELECT id_carrito FROM carritos WHERE id_usuario = ?',
    'i',
    $id_usuario
);

$items = $c ? items_compra((int)$c[0]['id_carrito']) : [];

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

// Mostrar encabezado de la página
cabecera_compra('Confirmar compra');

// Mostrar errores de validación
if ($error) {

    echo '<p role="alert">' . e($error) . '</p>';

    pie_compra();

    exit;

}

// Generar token de seguridad para la compra
$token = bin2hex(random_bytes(32));

$_SESSION['checkout'] = [
    'token' => $token,
    'firma' => firma_compra($items)
];

?>

<!-- FORMULARIO DE CONFIRMACIÓN DE COMPRA -->

<form id="checkout" method="post" action="procesar_compra.php">

    <!-- Tokens de seguridad -->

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

    <!-- Productos agrupados por minimarket -->

    <?php foreach ($grupos as $id => $g): ?>

        <section>

            <h2><?= e($g['nombre']) ?></h2>

            <?php foreach ($g['items'] as $p): ?>

                <p>
                    <?= e($p['nombre']) ?>
                    × <?= (int)$p['cantidad'] ?>
                    — <?= dinero((int)$p['precio'] * (int)$p['cantidad']) ?>
                </p>

            <?php endforeach; ?>

            <p>Subtotal: <?= dinero($g['subtotal']) ?></p>

            <!-- Modalidad de entrega -->

            <label>

                Modalidad

                <select
                    name="modalidad[<?= $id ?>]"
                    class="modalidad"
                    data-costo="<?= $g['costo'] ?>"
                    required
                >

                    <option value="retiro">
                        Retiro presencial (gratis)
                    </option>

                    <option
                        value="delivery"
                        <?= (
                            !$g['delivery'] ||
                            $g['subtotal'] < $g['minimo'] ||
                            $g['radio'] <= 0
                        ) ? 'disabled' : '' ?>
                    >
                        Delivery — <?= dinero($g['costo']) ?>
                    </option>

                </select>

            </label>

            <!-- Condiciones de delivery -->

            <p>
                <?= !$g['delivery']
                    ? 'Sin reparto disponible'
                    : (
                        'Mínimo: ' . dinero($g['minimo']) .
                        ' · Cobertura informativa: ' . e($g['radio']) .
                        ' km'
                    )
                ?>
            </p>

        </section>

    <?php endforeach; ?>

    <!-- Dirección de entrega -->

    <label>

        Dirección de entrega (obligatoria si eliges delivery)

        <input
            id="direccion"
            name="direccion"
            maxlength="255"
            placeholder="Calle, número, comuna y sector"
        >

    </label>

    <p>
        La cobertura deberá confirmarse con el comercio;
        no se calcula automáticamente.
    </p>

    <!-- Resumen de la compra -->

    <p>Productos: <?= dinero($total) ?></p>

    <p>
        Envíos: <span id="envios">$0</span>
    </p>

    <h2>
        Total:
        <span id="total" data-base="<?= $total ?>">
            <?= dinero($total) ?>
        </span>
    </h2>

    <p>Pago simulado, sin cobro real.</p>

    <!-- Método de pago -->

    <label>

        Método de pago

        <select name="metodo_pago" required>

            <option value="debito">Débito</option>

            <option value="credito">Crédito</option>

            <option value="transferencia">Transferencia</option>

        </select>

    </label>

    <button type="submit">
        Confirmar pago simulado
    </button>

</form>

<!-- JavaScript del proceso de compra -->

<script src="../js/compras.js" defer></script>

<?php

pie_compra();