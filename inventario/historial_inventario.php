
<?php

require_once __DIR__ . '/seguridad.php';

// Recuperar y validar los filtros de búsqueda
$tipo = $_GET['tipo'] ?? '';

if (!in_array($tipo, ['entrada', 'salida'], true)) {
    $tipo = '';
}

$producto = max(
    0,
    (int) filter_input(INPUT_GET, 'producto', FILTER_VALIDATE_INT)
);

// Validar fechas recibidas mediante GET
function fechaFiltro($valor) {

    if (
        !is_string($valor) ||
        !preg_match('/^\d{4}-\d{2}-\d{2}$/D', $valor)
    ) {
        return '';
    }

    $partes = explode('-', $valor);

    return checkdate(
        (int) $partes[1],
        (int) $partes[2],
        (int) $partes[0]
    ) ? $valor : '';
}

$desde = fechaFiltro($_GET['desde'] ?? '');
$hasta = fechaFiltro($_GET['hasta'] ?? '');

// Configurar la paginación
$pagina = filter_var(
    $_GET['pagina'] ?? 1,
    FILTER_VALIDATE_INT,
    ['options' => [
        'min_range' => 1,
        'max_range' => 1000000
    ]]
) ?: 1;

$offset = ($pagina - 1) * 30;

// Consultar los productos disponibles para el filtro
$stmt = $conexion->prepare(
    'SELECT id_producto, nombre
     FROM productos
     WHERE id_minimarket = ?
     ORDER BY nombre'
);

$stmt->bind_param('i', $id_minimarket);
$stmt->execute();

$productos = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

$stmt->close();

// Consultar los movimientos aplicando los filtros seleccionados
$stmt = $conexion->prepare(
    "SELECT
        m.*,
        p.nombre AS producto,
        u.nombre AS trabajador

    FROM movimientos_inventario m

    JOIN productos p
        ON p.id_producto = m.id_producto

    JOIN usuarios u
        ON u.id_usuario = m.id_usuario

    WHERE p.id_minimarket = ?
        AND (? = '' OR m.tipo_movimiento = ?)
        AND (? = 0 OR p.id_producto = ?)
        AND (? = '' OR DATE(m.fecha_movimiento) >= ?)
        AND (? = '' OR DATE(m.fecha_movimiento) <= ?)

    ORDER BY m.id_movimiento DESC

    LIMIT 31 OFFSET ?"
);

$stmt->bind_param(
    'issiissssi',
    $id_minimarket,
    $tipo,
    $tipo,
    $producto,
    $producto,
    $desde,
    $desde,
    $hasta,
    $hasta,
    $offset
);

$stmt->execute();

$filas = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

$stmt->close();

// Comprobar si existen más de 30 resultados
$hayMas = count($filas) > 30;

// Mostrar únicamente los primeros 30 movimientos
$filas = array_slice($filas, 0, 30);

// Generar enlaces conservando los filtros actuales
function enlaceHistorial($n) {

    global $tipo, $producto, $desde, $hasta;

    return '?' . http_build_query([
        'tipo' => $tipo,
        'producto' => $producto,
        'desde' => $desde,
        'hasta' => $hasta,
        'pagina' => $n
    ]);
}

?>

<!DOCTYPE html>
<html lang="es">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <title>Historial | MiniAppKet</title>

    <link rel="stylesheet" href="../css/variables.css">
    <link rel="stylesheet" href="../css/paneles.css">
    <link rel="stylesheet" href="../css/inventario.css">

</head>

<body>

<div class="panel-layout">

    <?php

    $prefijo = '../';
    $seccion = 'inventario';

    require __DIR__ . '/../includes/sidebar_trabajador.php';

    ?>

    <main class="panel-main inv">

        <!-- Encabezado del historial -->
        <header class="inv-heading">

            <div>

                <p class="muted">
                    Mi minimarket / Inventario / Historial
                </p>

                <h1>Historial de inventario</h1>

                <p>
                    Consulta las entradas y salidas registradas.
                </p>

            </div>

            <a class="inv-btn" href="gestionar_inventario.php">
                Volver al inventario
            </a>

        </header>

        <section class="inv-section">

            <!-- Formulario de filtros -->
            <form class="inv-filters" method="get">

                <label>

                    Producto

                    <select name="producto">

                        <option value="0">Todos</option>

                        <?php foreach ($productos as $p): ?>

                            <option
                                value="<?= (int) $p['id_producto'] ?>"
                                <?= $producto === (int) $p['id_producto']
                                    ? 'selected'
                                    : '' ?>
                            >
                                <?= e($p['nombre']) ?>
                            </option>

                        <?php endforeach; ?>

                    </select>

                </label>

                <label>

                    Movimiento

                    <select name="tipo">

                        <option value="">Todos</option>

                        <option
                            value="entrada"
                            <?= $tipo === 'entrada' ? 'selected' : '' ?>
                        >
                            Entradas
                        </option>

                        <option
                            value="salida"
                            <?= $tipo === 'salida' ? 'selected' : '' ?>
                        >
                            Salidas
                        </option>

                    </select>

                </label>

                <label>

                    Desde

                    <input
                        type="date"
                        name="desde"
                        value="<?= e($desde) ?>"
                    >

                </label>

                <label>

                    Hasta

                    <input
                        type="date"
                        name="hasta"
                        value="<?= e($hasta) ?>"
                    >

                </label>

                <button>Filtrar</button>

                <a
                    class="inv-btn secondary"
                    href="historial_inventario.php"
                >
                    Limpiar
                </a>

            </form>

            <!-- Tabla de movimientos -->
            <div class="inv-table">

                <table>

                    <thead>

                        <tr>

                            <?php foreach ([
                                'Fecha',
                                'Producto',
                                'Movimiento',
                                'Cantidad',
                                'Anterior',
                                'Nuevo',
                                'Motivo',
                                'Responsable'
                            ] as $t): ?>

                                <th><?= e($t) ?></th>

                            <?php endforeach; ?>

                        </tr>

                    </thead>

                    <tbody>

                        <?php foreach ($filas as $f): ?>

                            <tr>

                                <?php foreach ([
                                    'fecha_movimiento',
                                    'producto',
                                    'tipo_movimiento',
                                    'cantidad',
                                    'stock_anterior',
                                    'stock_nuevo',
                                    'motivo',
                                    'trabajador'
                                ] as $campo): ?>

                                    <td class="<?= $campo === 'tipo_movimiento'
                                        ? ($f[$campo] === 'entrada' ? 'ok' : 'error')
                                        : '' ?>">

                                        <?= e($f[$campo]) ?>

                                    </td>

                                <?php endforeach; ?>

                            </tr>

                        <?php endforeach; ?>

                        <?php if (!$filas): ?>

                            <tr>

                                <td colspan="8">
                                    No hay movimientos para estos filtros.
                                </td>

                            </tr>

                        <?php endif; ?>

                    </tbody>

                </table>

            </div>

            <!-- Navegación entre páginas -->
            <div class="inv-pagination">

                <span>
                    Página <?= $pagina ?>
                </span>

                <?php if ($pagina > 1): ?>

                    <a
                        class="inv-btn secondary"
                        href="<?= e(enlaceHistorial($pagina - 1)) ?>"
                    >
                        Anterior
                    </a>

                <?php endif; ?>

                <?php if ($hayMas): ?>

                    <a
                        class="inv-btn secondary"
                        href="<?= e(enlaceHistorial($pagina + 1)) ?>"
                    >
                        Siguiente
                    </a>

                <?php endif; ?>

            </div>

        </section>

    </main>

</div>

</body>
</html>
