<?php

session_start();

require __DIR__ . '/conexion.php';


// FUNCIÓN PARA ESCAPAR CONTENIDO HTML

function tiendaEsc($v) {

    return htmlspecialchars(
        (string)$v,
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );

}


// OBTENER FILTROS DE BÚSQUEDA

$buscar = trim(
    is_string($_GET['buscar'] ?? null) ? $_GET['buscar'] : ''
);

$zona = filter_input(INPUT_GET, 'zona', FILTER_VALIDATE_INT) ?: 0;

$delivery = ($_GET['delivery'] ?? '') === '1' ? 1 : 0;


// INICIALIZAR VARIABLES

$tiendas = [];
$zonas = [];
$error = false;


// CONSULTAR MINIMARKETS Y ZONAS

try {

    // Obtener zonas disponibles
    $zonas = $conexion->query(
        'SELECT id, nombre
        FROM zona
        ORDER BY nombre'
    )->fetch_all(MYSQLI_ASSOC);

    // Preparar consulta de minimarkets con filtros
    $sql = "SELECT
                m.*,
                z.nombre AS zona
            FROM minimarkets m
            LEFT JOIN zona z ON z.id = m.id_zona
            WHERE m.actividad = 1
                AND (? = 0 OR m.id_zona = ?)
                AND (? = 0 OR m.delivery_disponible = 1)
                AND (? = '' OR m.nombre LIKE ? OR z.nombre LIKE ?)
            ORDER BY m.nombre, m.id_minimarket";

    $s = $conexion->prepare($sql);

    // Preparar patrón de búsqueda
    $patron = '%' . $buscar . '%';

    $s->bind_param(
        'iiisss',
        $zona,
        $zona,
        $delivery,
        $buscar,
        $patron,
        $patron
    );

    // Ejecutar consulta y obtener resultados
    $s->execute();

    $tiendas = $s->get_result()->fetch_all(MYSQLI_ASSOC);

    $s->close();

} catch (Throwable $e) {

    // Registrar errores de consulta
    error_log('Minimarkets: ' . $e->getMessage());

    $error = true;

}

?>

<!doctype html>

<html lang="es">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">

    <title>Minimarkets | MiniAppKet</title>

    <!-- Icono de la página -->
    <link rel="icon" href="assets/img/identidad/favicon.svg">

    <!-- Hojas de estilo -->
    <link rel="stylesheet" href="css/variables.css">
    <link rel="stylesheet" href="css/navbar.css">
    <link rel="stylesheet" href="css/index.css">
    <link rel="stylesheet" href="css/catalogo.css">

    <!-- JavaScript -->
    <script defer src="js/navbar.js"></script>

</head>

<body>

    <!-- BARRA DE NAVEGACIÓN -->

    <?php require __DIR__ . '/includes/navbar.php'; ?>


    <!-- CONTENIDO PRINCIPAL -->

    <main class="home-wrap home-section mk-catalogo">

        <!-- Encabezado de la sección -->

        <header>

            <p class="cat-kicker">COMERCIOS LOCALES</p>

            <h1>Descubre tus minimarkets</h1>

            <p>Encuentra comercios de tu zona y explora sus productos.</p>

        </header>


        <!-- FILTROS DE BÚSQUEDA -->

        <form class="cat-filters" method="get">

            <!-- Búsqueda por nombre o zona -->

            <label>

                Buscar minimarket

                <input
                    type="search"
                    name="buscar"
                    value="<?= tiendaEsc($buscar) ?>"
                    placeholder="Nombre o zona"
                    maxlength="150"
                >

            </label>


            <!-- Filtro por zona -->

            <label>

                Zona

                <select name="zona">

                    <option value="0">Todas las zonas</option>

                    <?php foreach ($zonas as $z): ?>

                        <option
                            value="<?= (int)$z['id'] ?>"
                            <?= $zona === (int)$z['id'] ? 'selected' : '' ?>
                        >
                            <?= tiendaEsc($z['nombre']) ?>
                        </option>

                    <?php endforeach; ?>

                </select>

            </label>


            <!-- Filtro por modalidad de entrega -->

            <label>

                Entrega

                <select name="delivery">

                    <option value="0">Todas las modalidades</option>

                    <option value="1" <?= $delivery ? 'selected' : '' ?>>
                        Con delivery
                    </option>

                </select>

            </label>


            <!-- Botones de búsqueda -->

            <button class="home-btn">Buscar</button>

            <a class="home-link" href="minimarkets.php">
                Limpiar
            </a>

        </form>


        <!-- RESULTADOS DE BÚSQUEDA -->

        <?php if ($error): ?>

            <p class="home-empty" role="alert">
                No pudimos cargar los minimarkets.
            </p>

        <?php else: ?>

            <!-- Cantidad de comercios encontrados -->

            <div class="cat-results">

                <h2>Minimarkets disponibles</h2>

                <p><?= count($tiendas) ?> comercios</p>

            </div>


            <!-- Mensaje cuando no existen resultados -->

            <?php if (!$tiendas): ?>

                <p class="home-empty">
                    No encontramos comercios con estos filtros.
                </p>

            <?php endif; ?>


            <!-- LISTADO DE MINIMARKETS -->

            <div class="home-cards store-grid">

                <?php foreach ($tiendas as $t): ?>

                    <article class="home-card">

                        <!-- Imagen del minimarket -->

                        <div class="home-photo">

                            <?php if (!empty($t['imagen'])): ?>

                                <img
                                    loading="lazy"
                                    src="<?= tiendaEsc($t['imagen']) ?>"
                                    alt="<?= tiendaEsc($t['nombre']) ?>"
                                >

                            <?php else: ?>

                                <span>MK</span>

                            <?php endif; ?>

                        </div>


                        <!-- Información del minimarket -->

                        <div class="home-card-body">

                            <!-- Zona del comercio -->

                            <p class="cat-kicker">
                                <?= tiendaEsc($t['zona'] ?? '') ?>
                            </p>

                            <!-- Nombre y dirección -->

                            <h2><?= tiendaEsc($t['nombre']) ?></h2>

                            <p><?= tiendaEsc($t['direccion']) ?></p>

                            <!-- Descripción del comercio -->

                            <p class="store-summary">
                                <?= tiendaEsc(
                                    trim($t['descripcion'] ?? '') ?:
                                    'Explora los productos de este comercio.'
                                ) ?>
                            </p>


                            <!-- Información de delivery -->

                            <p class="<?= $t['delivery_disponible'] ? 'home-delivery' : '' ?>">

                                <?= $t['delivery_disponible']
                                    ? 'Delivery desde $' . number_format(
                                        $t['costo_delivery'],
                                        0,
                                        ',',
                                        '.'
                                    )
                                    : 'Retiro en local'
                                ?>

                            </p>

                            <p>
                                Preparación estimada:
                                <?= (int)$t['tiempo_preparacion'] ?> min
                            </p>


                            <!-- Acceso al perfil del minimarket -->

                            <a
                                class="home-btn home-dark"
                                href="productos.php?id=<?= (int)$t['id_minimarket'] ?>"
                            >
                                Ver minimarket
                            </a>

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