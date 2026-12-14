
<?php

require_once __DIR__ . '/seguridad.php';
require_once __DIR__ . '/../includes/reposicion.php';

// Consultar los productos del minimarket
$stmt = $conexion->prepare(
    'SELECT id_producto, nombre, categoria, stock, actividad, imagen
     FROM productos
     WHERE id_minimarket = ?
     ORDER BY nombre, id_producto'
);

$stmt->bind_param('i', $id_minimarket);
$stmt->execute();

$todos = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

$stmt->close();

// Obtener las predicciones de reposición
$predicciones = array_column(
    mkConsultarReposicion($conexion, $id_minimarket),
    null,
    'id_producto'
);

// Recuperar los filtros de búsqueda
$buscar = is_string($_GET['buscar'] ?? null)
    ? trim($_GET['buscar'])
    : '';

$categoria = is_string($_GET['categoria'] ?? null)
    ? $_GET['categoria']
    : '';

$nivel = is_string($_GET['nivel'] ?? null)
    ? $_GET['nivel']
    : '';

// Obtener las categorías disponibles
$categorias = array_unique(
    array_filter(array_column($todos, 'categoria'))
);

sort($categorias);

// Inicializar los indicadores del inventario
$indicadores = [
    'Unidades en inventario' => 0,
    'Stock normal' => 0,
    'Stock bajo' => 0,
    'Agotados' => 0,
    'Requieren reposición' => 0
];

$filtrados = [];

// Clasificar los productos y aplicar los filtros
foreach ($todos as $p) {

    $stock = (int) $p['stock'];

    $estado = $stock === 0
        ? 'agotado'
        : ($stock <= MK_STOCK_BAJO ? 'bajo' : 'normal');

    $pred = $predicciones[$p['id_producto']] ?? null;

    $reponer = ($pred['cantidad'] ?? 0) > 0;

    // Actualizar los indicadores generales
    $indicadores['Unidades en inventario'] += $stock;

    $indicadores[
        $estado === 'agotado'
            ? 'Agotados'
            : ($estado === 'bajo' ? 'Stock bajo' : 'Stock normal')
    ]++;

    if ($reponer) {
        $indicadores['Requieren reposición']++;
    }

    // Comprobar si el producto cumple los filtros seleccionados
    if (
        ($buscar === '' || mb_stripos($p['nombre'], $buscar) !== false)
        && ($categoria === '' || $p['categoria'] === $categoria)
        && (
            $nivel === ''
            || $nivel === $estado
            || ($nivel === 'reposicion' && $reponer)
        )
    ) {
        $filtrados[] = $p;
    }
}

// Calcular la paginación
$total = count($filtrados);

$paginas = max(1, (int) ceil($total / 15));

$pagina = min(
    $paginas,
    max(1, (int) filter_input(INPUT_GET, 'pagina', FILTER_VALIDATE_INT))
);

$productos = array_slice(
    $filtrados,
    ($pagina - 1) * 15,
    15
);

// Generar enlaces conservando los filtros actuales
function enlaceInventario($n) {

    global $buscar, $categoria, $nivel;

    return '?' . http_build_query([
        'buscar' => $buscar,
        'categoria' => $categoria,
        'nivel' => $nivel,
        'pagina' => $n
    ]);
}

// Recuperar notificaciones
$mensaje = $_SESSION['mensaje_inventario'] ?? null;

unset($_SESSION['mensaje_inventario']);

?>

<!DOCTYPE html>
<html lang="es">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <title>Inventario | MiniAppKet</title>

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

        <!-- Encabezado del inventario -->
        <header class="inv-heading">

            <div>

                <p class="muted">Mi minimarket / Inventario</p>

                <h1>Gestión de inventario</h1>

                <p>
                    Controla las existencias y planifica la reposición.
                </p>

            </div>

            <a class="inv-btn" href="historial_inventario.php">
                Ver historial
            </a>

        </header>

        <!-- Notificaciones del inventario -->
        <?php if ($mensaje): ?>

            <p
                role="status"
                class="inv-msg <?= $mensaje['ok'] ? 'ok' : 'error' ?>"
            >
                <?= e($mensaje['texto']) ?>
            </p>

        <?php endif; ?>

        <!-- Indicadores generales -->
        <div class="inv-stats">

            <?php foreach ($indicadores as $titulo => $valor): ?>

                <article>

                    <span><?= e($titulo) ?></span>

                    <strong>
                        <?= number_format($valor, 0, ',', '.') ?>
                    </strong>

                </article>

            <?php endforeach; ?>

        </div>

        <!-- Listado y filtros de productos -->
        <section class="inv-section">

            <h2>Existencias de productos</h2>

            <p class="muted">
                Las recomendaciones consideran ventas de los últimos
                30 días completos y una cobertura de 7 días.
                Los indicadores de existencias incluyen productos inactivos.
            </p>

            <form method="get" class="inv-filters">

                <label>

                    Buscar

                    <input
                        name="buscar"
                        value="<?= e($buscar) ?>"
                        placeholder="Nombre del producto"
                    >

                </label>

                <label>

                    Categoría

                    <select name="categoria">

                        <option value="">Todas</option>

                        <?php foreach ($categorias as $cat): ?>

                            <option
                                value="<?= e($cat) ?>"
                                <?= $cat === $categoria ? 'selected' : '' ?>
                            >
                                <?= e($cat) ?>
                            </option>

                        <?php endforeach; ?>

                    </select>

                </label>

                <label>

                    Stock

                    <select name="nivel">

                        <?php foreach ([
                            '' => 'Todos',
                            'normal' => 'Normal',
                            'bajo' => 'Bajo',
                            'agotado' => 'Agotado',
                            'reposicion' => 'Requieren reposición'
                        ] as $v => $t): ?>

                            <option
                                value="<?= e($v) ?>"
                                <?= $v === $nivel ? 'selected' : '' ?>
                            >
                                <?= e($t) ?>
                            </option>

                        <?php endforeach; ?>

                    </select>

                </label>

                <button>Filtrar</button>

                <a class="inv-btn secondary" href="gestionar_inventario.php">
                    Limpiar
                </a>

            </form>

            <!-- Tarjetas de productos -->
            <?php foreach ($productos as $p):

                $stock = (int) $p['stock'];

                $pred = $predicciones[$p['id_producto']] ?? null;

            ?>

                <article class="inv-product">

                    <!-- Identificación y existencias -->
                    <div class="inv-identity">

                        <?php if ($p['imagen']): ?>

                            <img
                                src="../<?= e($p['imagen']) ?>"
                                alt=""
                                loading="lazy"
                            >

                        <?php endif; ?>

                        <div>

                            <h3><?= e($p['nombre']) ?></h3>

                            <small>
                                <?= e($p['categoria'] ?: 'Sin categoría') ?>
                                ·
                                <?= $p['actividad'] ? 'Activo' : 'Inactivo' ?>
                            </small>

                        </div>

                        <div class="inv-stock <?= $stock === 0
                            ? 'error'
                            : ($stock <= MK_STOCK_BAJO ? 'warn' : 'ok') ?>">

                            <strong><?= $stock ?></strong>

                            <small>
                                <?= $stock === 0
                                    ? 'Agotado'
                                    : ($stock <= MK_STOCK_BAJO
                                        ? 'Stock bajo'
                                        : 'Stock normal') ?>
                            </small>

                        </div>

                    </div>

                    <!-- Recomendación de reposición -->
                    <div class="inv-pred <?= ($pred['cantidad'] ?? 0) > 0
                        ? 'suggest'
                        : '' ?>">

                        <?php if (!$p['actividad']): ?>

                            Producto inactivo: sin recomendación.

                        <?php elseif (($pred['cantidad'] ?? null) === null): ?>

                            Historial insuficiente para calcular una reposición.

                        <?php elseif ($pred['cantidad'] > 0): ?>

                            <strong>
                                Se recomienda reponer
                                <?= (int) $pred['cantidad'] ?> unidades.
                            </strong>

                        <?php else: ?>

                            <strong class="ok">
                                Existencias suficientes.
                                No se recomienda reponer por ahora.
                            </strong>

                        <?php endif; ?>

                        <?php if (($pred['dias'] ?? null) !== null): ?>

                            <small>
                                Cobertura estimada:
                                <?= number_format($pred['dias'], 1, ',', '.') ?>
                                días.
                            </small>

                        <?php endif; ?>

                    </div>

                    <!-- Registro de movimientos -->
                    <details>

                        <summary>Registrar entrada o salida</summary>

                        <form
                            class="inv-filters"
                            method="post"
                            action="registrar_movimiento.php"
                            onsubmit="return confirm('¿Confirmar este movimiento de inventario?')"
                        >

                            <input
                                type="hidden"
                                name="csrf"
                                value="<?= e($_SESSION['csrf_inventario']) ?>"
                            >

                            <input
                                type="hidden"
                                name="id_producto"
                                value="<?= (int) $p['id_producto'] ?>"
                            >

                            <input
                                type="hidden"
                                name="retorno"
                                value="<?= e(enlaceInventario($pagina)) ?>"
                            >

                            <label>

                                Movimiento

                                <select name="tipo">

                                    <option value="entrada">Entrada</option>
                                    <option value="salida">Salida</option>

                                </select>

                            </label>

                            <label>

                                Cantidad

                                <input
                                    type="number"
                                    name="cantidad"
                                    min="1"
                                    max="2147483647"
                                    required
                                >

                            </label>

                            <label>

                                Motivo

                                <input
                                    name="motivo"
                                    maxlength="255"
                                    required
                                    placeholder="Ej.: Reposición de mercadería"
                                >

                            </label>

                            <button>Registrar movimiento</button>

                        </form>

                    </details>

                    <!-- Acceso al historial individual -->
                    <a
                        class="inv-history"
                        href="historial_inventario.php?producto=<?= (int) $p['id_producto'] ?>"
                    >
                        Ver movimientos del producto →
                    </a>

                </article>

            <?php endforeach; ?>

            <?php if (!$productos): ?>

                <p>No se encontraron productos.</p>

            <?php endif; ?>

            <!-- Navegación entre páginas -->
            <div class="inv-pagination">

                <span>
                    <?= $total ?> productos · Página
                    <?= $pagina ?> de <?= $paginas ?>
                </span>

                <?php if ($pagina > 1): ?>

                    <a
                        class="inv-btn secondary"
                        href="<?= e(enlaceInventario($pagina - 1)) ?>"
                    >
                        Anterior
                    </a>

                <?php endif; ?>

                <?php if ($pagina < $paginas): ?>

                    <a
                        class="inv-btn secondary"
                        href="<?= e(enlaceInventario($pagina + 1)) ?>"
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
