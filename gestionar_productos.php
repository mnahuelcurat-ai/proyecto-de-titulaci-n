<?php

require __DIR__ . '/includes/productos_trabajador.php';

// Consultar los productos del minimarket
$stmt = $conexion->prepare(
    'SELECT
        id_producto,
        nombre,
        precio,
        stock,
        categoria,
        imagen,
        actividad
    FROM productos
    WHERE id_minimarket = ?
    ORDER BY id_producto DESC'
);

$stmt->bind_param('i', $id_minimarket);
$stmt->execute();

$todos = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

$stmt->close();

// Obtener los filtros de búsqueda
$buscar = is_string($_GET['buscar'] ?? null)
    ? trim($_GET['buscar'])
    : '';

$categoria = is_string($_GET['categoria'] ?? null)
    ? $_GET['categoria']
    : '';

$estado = is_string($_GET['estado'] ?? null)
    ? $_GET['estado']
    : '';

// Obtener y ordenar las categorías disponibles
$categorias = array_unique(
    array_filter(
        array_column($todos, 'categoria')
    )
);

sort($categorias);

// Calcular los indicadores de productos
$activos = count(
    array_filter(
        $todos,
        fn($p) => (int) $p['actividad'] === 1
    )
);

$bajos = count(
    array_filter(
        $todos,
        fn($p) => (int) $p['actividad'] === 1 && $p['stock'] <= 5
    )
);

// Filtrar los productos según los criterios seleccionados
$filtrados = array_values(
    array_filter($todos, function ($p) use ($buscar, $categoria, $estado) {

        return (
            $buscar === '' ||
            mb_stripos($p['nombre'], $buscar) !== false
        ) && (
            $categoria === '' ||
            $p['categoria'] === $categoria
        ) && (
            $estado === '' ||
            (string) $p['actividad'] === $estado
        );
    })
);

// Calcular la paginación
$total = count($filtrados);
$paginas = max(1, (int) ceil($total / 15));

$pagina = min(
    $paginas,
    max(
        1,
        (int) filter_input(INPUT_GET, 'pagina', FILTER_VALIDATE_INT)
    )
);

// Obtener los productos correspondientes a la página actual
$productos = array_slice(
    $filtrados,
    ($pagina - 1) * 15,
    15
);


// Generar enlaces de paginación conservando los filtros
function enlacePagina($n) {

    global $buscar, $categoria, $estado;

    return '?' . http_build_query([
        'buscar' => $buscar,
        'categoria' => $categoria,
        'estado' => $estado,
        'pagina' => $n
    ]);
}

?>

<!DOCTYPE html>
<html lang="es">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <title>Gestión de productos | MiniAppKet</title>

    <link rel="icon" href="assets/img/identidad/favicon.svg">

    <link rel="stylesheet" href="css/variables.css">
    <link rel="stylesheet" href="css/paneles.css">
    <link rel="stylesheet" href="css/gestionar_productos.css">
    <link rel="stylesheet" href="css/notificaciones.css">

</head>

<body>

    <div class="panel-layout">

        <?php

        $seccion = 'productos';

        require __DIR__ . '/includes/sidebar_trabajador.php';

        ?>

        <main class="panel-main">

            <!-- Encabezado del panel -->
            <header class="panel-top">

                <span>Mi minimarket / Productos</span>

                <strong><?= e($tienda['nombre']) ?></strong>

            </header>

            <?php mostrarNotificaciones(); ?>

            <!-- Título y acceso al registro de productos -->
            <div class="gestion-titulo">

                <div>

                    <h1>Gestión de productos</h1>

                    <p>Administra el catálogo de tu minimarket.</p>

                </div>

                <a class="btn" href="nuevo_producto.php">
                    + Nuevo producto
                </a>

            </div>

            <!-- Indicadores generales -->
            <div class="gestion-indicadores">

                <?php foreach ([
                    'Total productos' => count($todos),
                    'Activos' => $activos,
                    'Inactivos' => count($todos) - $activos,
                    'Stock bajo o agotado' => $bajos
                ] as $titulo => $valor): ?>

                    <article>

                        <span><?= e($titulo) ?></span>

                        <strong><?= $valor ?></strong>

                    </article>

                <?php endforeach; ?>

            </div>

            <section class="lista-productos">

                <!-- Formulario de filtros -->
                <form class="filtros" method="GET">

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
                        Estado

                        <select name="estado">

                            <option value="">Todos</option>

                            <option
                                value="1"
                                <?= $estado === '1' ? 'selected' : '' ?>
                            >
                                Activos
                            </option>

                            <option
                                value="0"
                                <?= $estado === '0' ? 'selected' : '' ?>
                            >
                                Inactivos
                            </option>

                        </select>
                    </label>

                    <button>Filtrar</button>

                    <a
                        class="btn secundario"
                        href="gestionar_productos.php"
                    >
                        Limpiar
                    </a>

                </form>

                <!-- Tabla de productos -->
                <div class="tabla-productos">

                    <table>

                        <thead>

                            <tr>
                                <th>Producto</th>
                                <th>Precio</th>
                                <th>Stock</th>
                                <th>Estado</th>
                                <th>Acciones</th>
                            </tr>

                        </thead>

                        <tbody>

                            <?php foreach ($productos as $producto): ?>

                                <?php
                                $activo = (int) $producto['actividad'] === 1;
                                ?>

                                <tr>

                                    <!-- Identificación del producto -->
                                    <td>

                                        <div class="producto-identidad">

                                            <?php if ($producto['imagen']): ?>

                                                <img
                                                    src="<?= e($producto['imagen']) ?>"
                                                    alt=""
                                                    loading="lazy"
                                                >

                                            <?php endif; ?>

                                            <div>

                                                <strong>
                                                    <?= e($producto['nombre']) ?>
                                                </strong>

                                                <small>
                                                    <?= e($producto['categoria'] ?: 'Sin categoría') ?>
                                                </small>

                                            </div>

                                        </div>

                                    </td>

                                    <!-- Precio del producto -->
                                    <td>
                                        $<?= number_format(
                                            $producto['precio'],
                                            0,
                                            ',',
                                            '.'
                                        ) ?>
                                    </td>

                                    <!-- Stock disponible -->
                                    <td class="<?= $producto['stock'] == 0
                                        ? 'agotado'
                                        : ($producto['stock'] <= 5 ? 'bajo' : '') ?>">

                                        <?= (int) $producto['stock'] ?><?= $producto['stock'] == 0
                                            ? ' · Agotado'
                                            : ($producto['stock'] <= 5 ? ' · Bajo' : '') ?>

                                    </td>

                                    <!-- Estado del producto -->
                                    <td class="<?= $activo ? 'activo' : 'inactivo' ?>">

                                        <?= $activo ? 'Activo' : 'Inactivo' ?>

                                    </td>

                                    <!-- Acciones disponibles -->
                                    <td>

                                        <div class="acciones">

                                            <a
                                                class="btn secundario"
                                                href="editar_producto.php?id=<?= (int) $producto['id_producto'] ?>"
                                            >
                                                Editar
                                            </a>

                                            <form
                                                method="POST"
                                                action="cambiar_estado_producto.php"
                                                data-confirmar="<?= $activo
                                                    ? '¿Desactivar este producto?'
                                                    : '¿Reactivar este producto?' ?>"
                                            >

                                                <input
                                                    type="hidden"
                                                    name="csrf_token"
                                                    value="<?= e($_SESSION['csrf_token']) ?>"
                                                >

                                                <input
                                                    type="hidden"
                                                    name="id_producto"
                                                    value="<?= (int) $producto['id_producto'] ?>"
                                                >

                                                <input
                                                    type="hidden"
                                                    name="actividad"
                                                    value="<?= $activo ? 0 : 1 ?>"
                                                >

                                                <button class="secundario">
                                                    <?= $activo
                                                        ? 'Desactivar'
                                                        : 'Reactivar' ?>
                                                </button>

                                            </form>

                                        </div>

                                    </td>

                                </tr>

                            <?php endforeach; ?>

                        </tbody>

                    </table>

                </div>

                <!-- Mensaje cuando no existen resultados -->
                <?php if (!$productos): ?>

                    <p>No se encontraron productos.</p>

                <?php endif; ?>

                <!-- Navegación entre páginas -->
                <div class="paginacion">

                    <span>
                        <?= $total ?> productos ·
                        Página <?= $pagina ?> de <?= $paginas ?>
                    </span>

                    <?php if ($pagina > 1): ?>

                        <a
                            class="btn secundario"
                            href="<?= e(enlacePagina($pagina - 1)) ?>"
                        >
                            Anterior
                        </a>

                    <?php endif; ?>

                    <?php if ($pagina < $paginas): ?>

                        <a
                            class="btn secundario"
                            href="<?= e(enlacePagina($pagina + 1)) ?>"
                        >
                            Siguiente
                        </a>

                    <?php endif; ?>

                </div>

            </section>

        </main>

    </div>

    <script src="js/notificaciones.js"></script>
    <script src="js/gestion-productos.js"></script>

</body>

</html>