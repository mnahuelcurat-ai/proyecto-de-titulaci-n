<?php

session_start();

require __DIR__ . '/conexion.php';


// GENERAR TOKEN DE SEGURIDAD

if (empty($_SESSION['csrf_carrito'])) {

    $_SESSION['csrf_carrito'] = bin2hex(random_bytes(32));

}


// RECUPERAR MENSAJES DEL CARRITO

$mensaje = $_SESSION['mensaje_carrito'] ?? null;

unset($_SESSION['mensaje_carrito']);


// FUNCIÓN PARA ESCAPAR CONTENIDO HTML

function catEsc($v) {

    return htmlspecialchars(
        (string)$v,
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );

}


// OBTENER FILTROS DEL CATÁLOGO

$id = filter_input(
    INPUT_GET,
    'id',
    FILTER_VALIDATE_INT,
    ['options' => ['min_range' => 1]]
);

$buscar = trim(
    is_string($_GET['buscar'] ?? null) ? $_GET['buscar'] : ''
);

$categoria = trim(
    is_string($_GET['categoria'] ?? null) ? $_GET['categoria'] : ''
);


// INICIALIZAR VARIABLES

$tienda = null;
$productos = [];
$categorias = [];

$error = false;
$invalido = isset($_GET['id']) && !$id;


// CONSULTAR INFORMACIÓN DEL CATÁLOGO

try {

    // Obtener información del minimarket seleccionado
    if ($id) {

        $s = $conexion->prepare(
            'SELECT m.*, z.nombre AS zona
            FROM minimarkets m
            LEFT JOIN zona z ON z.id = m.id_zona
            WHERE m.id_minimarket = ?
                AND m.actividad = 1'
        );

        $s->bind_param('i', $id);

        $s->execute();

        $tienda = $s->get_result()->fetch_assoc();

        $s->close();

        // Verificar disponibilidad del minimarket
        if (!$tienda) {

            $invalido = true;

        }

    }


    // CONSULTAR CATEGORÍAS Y PRODUCTOS

    if (!$invalido) {

        // Consulta base para productos y comercios activos
        $base = ' FROM productos p
            JOIN minimarkets m ON m.id_minimarket = p.id_minimarket
            WHERE p.actividad = 1
                AND m.actividad = 1';

        // Limitar resultados al minimarket seleccionado
        $local = $id ? ' AND p.id_minimarket = ?' : '';


        // Obtener categorías disponibles

        $s = $conexion->prepare(
            'SELECT DISTINCT TRIM(p.categoria) AS categoria' .
            $base .
            $local .
            " AND TRIM(p.categoria) <> ''
            ORDER BY categoria"
        );

        if ($id) {

            $s->bind_param('i', $id);

        }

        $s->execute();

        $categorias = $s->get_result()->fetch_all(MYSQLI_ASSOC);

        $s->close();


        // Obtener productos según los filtros seleccionados

        $sql = 'SELECT p.*, m.nombre AS comercio' .
            $base .
            $local .
            " AND (? = '' OR p.nombre LIKE ?)
              AND (? = '' OR TRIM(p.categoria) = ?)
            ORDER BY p.nombre, p.id_producto";

        $s = $conexion->prepare($sql);

        $patron = '%' . $buscar . '%';

        // Aplicar parámetros según el tipo de catálogo
        if ($id) {

            $s->bind_param(
                'issss',
                $id,
                $buscar,
                $patron,
                $categoria,
                $categoria
            );

        } else {

            $s->bind_param(
                'ssss',
                $buscar,
                $patron,
                $categoria,
                $categoria
            );

        }

        $s->execute();

        $productos = $s->get_result()->fetch_all(MYSQLI_ASSOC);

        $s->close();

    }


    // ALTERNAR PRODUCTOS DE DISTINTOS MINIMARKETS

    // Mantener el orden por nombre dentro de cada comercio
    if (!$id && $productos) {

        $grupos = [];

        // Agrupar productos por minimarket
        foreach ($productos as $producto) {

            $grupos[$producto['id_minimarket']][] = $producto;

        }

        $productos = [];

        // Intercalar productos de los distintos comercios
        for ($i = 0, $restantes = true; $restantes; $i++) {

            $restantes = false;

            foreach ($grupos as $grupo) {

                if (isset($grupo[$i])) {

                    $productos[] = $grupo[$i];

                    $restantes = true;

                }

            }

        }

    }

} catch (Throwable $e) {

    // Registrar errores del catálogo
    error_log('Catalogo: ' . $e->getMessage());

    $error = true;

}

?>

<!doctype html>

<html lang="es">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">

    <title>Productos | MiniAppKet</title>

    <!-- Icono de la página -->
    <link rel="icon" href="assets/img/identidad/favicon.svg">

    <!-- Hojas de estilo -->
    <link rel="stylesheet" href="css/variables.css">
    <link rel="stylesheet" href="css/navbar.css">
    <link rel="stylesheet" href="css/index.css">
    <link rel="stylesheet" href="css/catalogo.css">

    <!-- Barra de navegación -->
    <script defer src="js/navbar.js"></script>

    <!-- Sistema de notificaciones -->
    <link rel="stylesheet" href="css/notificaciones.css">
    <script defer src="js/notificaciones.js"></script>

    <!-- Gestión del carrito mediante AJAX -->
    <script defer src="js/catalogo-carrito.js"></script>

</head>

<body>

    <!-- BARRA DE NAVEGACIÓN -->

    <?php require __DIR__ . '/includes/navbar.php'; ?>


    <!-- CONTENEDOR DE NOTIFICACIONES -->

    <div
        id="mk-notificaciones"
        class="cat-toast"
        aria-label="Notificaciones"
    ></div>


    <!-- CONTENIDO PRINCIPAL -->

    <main class="home-wrap home-section mk-catalogo">

        <!-- PERFIL INDIVIDUAL DEL MINIMARKET -->

        <?php if ($tienda && !$error): ?>

            <a class="home-link" href="minimarkets.php">
                ← Volver a minimarkets
            </a>

            <header class="store-profile">

                <div class="store-profile-main">

                    <!-- Imagen del minimarket -->

                    <div class="store-photo">

                        <?php if (!empty($tienda['imagen'])): ?>

                            <img
                                src="<?= catEsc($tienda['imagen']) ?>"
                                alt="<?= catEsc($tienda['nombre']) ?>"
                            >

                        <?php else: ?>

                            <span>MK</span>

                        <?php endif; ?>

                    </div>


                    <!-- Información del comercio -->

                    <div class="store-copy">

                        <p class="cat-kicker">COMERCIO LOCAL</p>

                        <h1><?= catEsc($tienda['nombre']) ?></h1>

                        <p>
                            <?= catEsc($tienda['zona'] ?? '') ?>
                            · <?= catEsc($tienda['direccion']) ?>
                        </p>

                        <!-- Descripción del minimarket -->

                        <p>
                            <?= nl2br(catEsc(
                                trim($tienda['descripcion'] ?? '') ?:
                                'Descubre los productos de este comercio local.'
                            )) ?>
                        </p>

                        <!-- Disponibilidad de delivery -->

                        <p class="<?= $tienda['delivery_disponible'] ? 'cat-stock' : 'cat-kicker' ?>">

                            <?= $tienda['delivery_disponible']
                                ? '✓ Delivery disponible'
                                : 'Retiro en local'
                            ?>

                        </p>

                    </div>

                </div>


                <!-- CONDICIONES DE ENTREGA -->

                <div class="store-facts">

                    <div>

                        <span>Preparación estimada</span>

                        <strong>
                            <?= (int)$tienda['tiempo_preparacion'] ?> min
                        </strong>

                    </div>

                    <?php if ($tienda['delivery_disponible']): ?>

                        <div>

                            <span>Costo de envío</span>

                            <strong>$<?= number_format(
                                $tienda['costo_delivery'],
                                0,
                                ',',
                                '.'
                            ) ?></strong>

                        </div>

                        <div>

                            <span>Mínimo delivery</span>

                            <strong>$<?= number_format(
                                $tienda['monto_minimo_delivery'],
                                0,
                                ',',
                                '.'
                            ) ?></strong>

                        </div>

                    <?php endif; ?>

                </div>

            </header>

            <h2>¿Qué buscas hoy?</h2>


        <!-- ENCABEZADO DEL CATÁLOGO GENERAL -->

        <?php else: ?>

            <header>

                <p class="cat-kicker">CATÁLOGO DE PRODUCTOS</p>

                <h1>¿Qué buscas hoy?</h1>

                <p>
                    Encuentra lo que necesitas en los comercios de la plataforma.
                </p>

                <a class="home-link" href="minimarkets.php">
                    Explorar minimarkets
                </a>

            </header>

        <?php endif; ?>


        <!-- MENSAJES DEL CARRITO -->

        <?php if ($mensaje): ?>

            <p
                class="cat-message <?= !empty($mensaje['ok']) ? 'cat-ok' : 'cat-error' ?>"
                role="status"
            >

                <?= catEsc($mensaje['texto'] ?? '') ?>

                <a href="carrito/ver_carrito.php">Ver carrito</a>

            </p>

        <?php endif; ?>


        <!-- VALIDAR DISPONIBILIDAD DEL CATÁLOGO -->

        <?php if ($error || $invalido): ?>

            <p class="home-empty" role="alert">

                <?= $error
                    ? 'No pudimos cargar el catálogo.'
                    : 'Este minimarket no está disponible.'
                ?>

            </p>

        <?php else: ?>


            <!-- BUSCADOR Y CATEGORÍAS -->

            <section class="cat-discovery" aria-label="Explorar productos">

                <!-- Formulario de búsqueda -->

                <form
                    class="cat-search"
                    method="get"
                    action="productos.php"
                >

                    <!-- Conservar minimarket seleccionado -->

                    <?php if ($id): ?>

                        <input
                            type="hidden"
                            name="id"
                            value="<?= (int)$id ?>"
                        >

                    <?php endif; ?>


                    <!-- Conservar categoría seleccionada -->

                    <?php if ($categoria !== ''): ?>

                        <input
                            type="hidden"
                            name="categoria"
                            value="<?= catEsc($categoria) ?>"
                        >

                    <?php endif; ?>

                    <label for="cat-buscar">
                        Busca tus productos favoritos
                    </label>

                    <div>

                        <input
                            id="cat-buscar"
                            type="search"
                            name="buscar"
                            value="<?= catEsc($buscar) ?>"
                            placeholder="Ej. Leche, pan, bebidas..."
                            maxlength="150"
                        >

                        <button class="home-btn">Buscar</button>

                    </div>

                </form>


                <!-- FILTROS POR CATEGORÍA -->

                <div class="cat-options">

                    <?php foreach (array_merge(
                        [['categoria' => '']],
                        $categorias
                    ) as $c):

                        $nombre = $c['categoria'];

                        // Normalizar nombre para identificar la categoría
                        $clave = strtolower(strtr($nombre, [
                            'Á' => 'a',
                            'É' => 'e',
                            'Í' => 'i',
                            'Ó' => 'o',
                            'Ú' => 'u',
                            'á' => 'a',
                            'é' => 'e',
                            'í' => 'i',
                            'ó' => 'o',
                            'ú' => 'u'
                        ]));

                        // Icono predeterminado
                        $icono = '🛒';

                        // Seleccionar icono según la categoría
                        foreach ([
                            'bebid' => '🥤',
                            'snack' => '🍪',
                            'lact' => '🥛',
                            'limpieza' => '🧽',
                            'frut' => '🍎',
                            'verdur' => '🥕',
                            'pan' => '🍞',
                            'aliment' => '🍚',
                            'congel' => '❄️',
                            'higiene' => '🧴',
                            'mascota' => '🐾'
                        ] as $prefijo => $simbolo) {

                            if (str_contains($clave, $prefijo)) {

                                $icono = $simbolo;

                                break;

                            }

                        }

                        // Conservar filtros en los enlaces de categorías
                        $params = array_filter(
                            [
                                'id' => $id,
                                'buscar' => $buscar,
                                'categoria' => $nombre
                            ],
                            static fn($v) =>
                                $v !== '' &&
                                $v !== null &&
                                $v !== false
                        );

                        // Generar enlace de la categoría
                        $url = 'productos.php' .
                            ($params ? '?' . http_build_query($params) : '');

                    ?>

                        <a
                            class="cat-option<?= $categoria === $nombre ? ' is-active' : '' ?>"
                            href="<?= catEsc($url) ?>"
                            <?= $categoria === $nombre ? 'aria-current="true"' : '' ?>
                        >
                            <span aria-hidden="true"><?= $nombre === '' ? '▦' : $icono ?></span><?= catEsc($nombre === '' ? 'Todos' : $nombre) ?>
                        </a>

                    <?php endforeach; ?>

                </div>

            </section>


            <!-- ENCABEZADO DE RESULTADOS -->

            <div class="cat-results">

                <div>

                    <h2>
                        <?= catEsc(
                            $categoria !== ''
                                ? $categoria
                                : 'Explora nuestros productos'
                        ) ?>
                    </h2>

                    <p>
                        <?= catEsc($tienda['nombre'] ?? 'Todos los minimarkets') ?>
                        · <?= count($productos) ?> productos
                    </p>

                </div>

                <!-- Limpiar filtros de búsqueda -->

                <?php if ($buscar !== '' || $categoria !== ''): ?>

                    <a
                        class="home-link"
                        href="productos.php<?= $id ? '?id=' . (int)$id : '' ?>"
                    >
                        Limpiar filtros
                    </a>

                <?php endif; ?>

            </div>


            <!-- MENSAJE CUANDO NO EXISTEN PRODUCTOS -->

            <?php if (!$productos): ?>

                <p class="home-empty">
                    No encontramos productos con estos filtros.
                </p>

            <?php endif; ?>


            <!-- LISTADO DE PRODUCTOS -->

            <div class="home-cards">

                <?php foreach ($productos as $p): ?>

                    <article class="home-card cat-card">

                        <!-- Imagen del producto -->

                        <div class="home-photo">

                            <?php if ($p['imagen']): ?>

                                <img
                                    loading="lazy"
                                    src="<?= catEsc($p['imagen']) ?>"
                                    alt="<?= catEsc($p['nombre']) ?>"
                                >

                            <?php else: ?>

                                <span>MK</span>

                            <?php endif; ?>

                        </div>


                        <!-- INFORMACIÓN DEL PRODUCTO -->

                        <div class="home-card-body">

                            <!-- Categoría -->

                            <p class="cat-kicker">
                                <?= catEsc($p['categoria']) ?>
                            </p>

                            <!-- Nombre -->

                            <h2><?= catEsc($p['nombre']) ?></h2>

                            <!-- Minimarket al que pertenece -->

                            <a
                                class="home-link"
                                href="productos.php?id=<?= (int)$p['id_minimarket'] ?>"
                            >
                                <?= catEsc($p['comercio']) ?>
                            </a>

                            <!-- Descripción -->

                            <p><?= catEsc($p['descripcion']) ?></p>

                            <!-- Precio -->

                            <strong class="cat-price">$<?= number_format(
                                $p['precio'],
                                0,
                                ',',
                                '.'
                            ) ?></strong>

                            <!-- Disponibilidad de stock -->

                            <p class="<?= $p['stock'] > 0 ? 'cat-stock' : 'cat-out' ?>">

                                <?= $p['stock'] > 0
                                    ? 'Disponible: ' . (int)$p['stock'] . ' unidades'
                                    : 'Producto agotado'
                                ?>

                            </p>


                            <!-- FORMULARIO PARA AGREGAR AL CARRITO -->

                            <?php if (
                                $p['stock'] > 0 &&
                                ($_SESSION['rol'] ?? '') === 'cliente'
                            ): ?>

                                <form
                                    class="cat-cart"
                                    method="post"
                                    action="carrito/agregar_producto.php"
                                >

                                    <!-- Token de seguridad -->

                                    <input
                                        type="hidden"
                                        name="csrf"
                                        value="<?= catEsc($_SESSION['csrf_carrito']) ?>"
                                    >

                                    <!-- Identificador del producto -->

                                    <input
                                        type="hidden"
                                        name="id_producto"
                                        value="<?= (int)$p['id_producto'] ?>"
                                    >


                                    <!-- Conservar navegación y filtros -->

                                    <input
                                        type="hidden"
                                        name="volver_catalogo"
                                        value="1"
                                    >

                                    <input
                                        type="hidden"
                                        name="volver_minimarket"
                                        value="<?= (int)$id ?>"
                                    >

                                    <input
                                        type="hidden"
                                        name="volver_buscar"
                                        value="<?= catEsc($buscar) ?>"
                                    >

                                    <input
                                        type="hidden"
                                        name="volver_categoria"
                                        value="<?= catEsc($categoria) ?>"
                                    >


                                    <!-- Seleccionar cantidad -->

                                    <label>

                                        Cantidad

                                        <input
                                            type="number"
                                            name="cantidad"
                                            min="1"
                                            max="<?= (int)$p['stock'] ?>"
                                            value="1"
                                            required
                                        >

                                    </label>

                                    <button class="home-btn home-dark">
                                        Agregar al carrito
                                    </button>

                                </form>


                            <!-- ACCESO PARA USUARIOS NO AUTENTICADOS -->

                            <?php elseif (
                                $p['stock'] > 0 &&
                                !isset($_SESSION['id_usuario'])
                            ): ?>

                                <a
                                    class="home-btn home-dark"
                                    href="login.php"
                                >
                                    Inicia sesión para comprar
                                </a>

                            <?php endif; ?>

                        </div>

                    </article>

                <?php endforeach; ?>

            </div>

        <?php endif; ?>

    </main>


    <!-- PIE DE PÁGINA -->

    <footer class="home-footer">

        <div class="home-wrap">

            <strong>MiniApp<span>Ket</span></strong>

            <p>Compra libre, seguro y desde casa.</p>

        </div>

    </footer>

</body>

</html>