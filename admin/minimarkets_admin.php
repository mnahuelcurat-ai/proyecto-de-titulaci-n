<?php

require __DIR__ . '/usuarios_seguridad.php';

// Consultar los minimarkets y sus propietarios sin duplicar registros
$comercios = $conexion->query(
    "SELECT
        m.*,
        z.nombre AS zona,
        (
            SELECT GROUP_CONCAT(
                u.nombre ORDER BY u.id_usuario SEPARATOR ', '
            )
            FROM usuarios u
            WHERE u.id_minimarket = m.id_minimarket
            AND u.rol = 'dueno'
        ) AS propietario
     FROM minimarkets m
     LEFT JOIN zona z ON z.id = m.id_zona
     ORDER BY m.id_minimarket DESC"
)->fetch_all(MYSQLI_ASSOC);

// Obtener las zonas disponibles
$zonas = $conexion->query(
    'SELECT id, nombre
     FROM zona
     ORDER BY nombre'
)->fetch_all(MYSQLI_ASSOC);

// Obtener los filtros de búsqueda
$buscar = is_string($_GET['buscar'] ?? null)
    ? trim($_GET['buscar'])
    : '';

$estado = $_GET['estado'] ?? '';
$delivery = $_GET['delivery'] ?? '';
$zona = filter_input(INPUT_GET, 'zona', FILTER_VALIDATE_INT) ?: 0;

// Calcular las estadísticas generales
$activos = count(array_filter(
    $comercios,
    fn($m) => (int) $m['actividad'] === 1
));

$conDelivery = count(array_filter(
    $comercios,
    fn($m) => $m['actividad'] && $m['delivery_disponible']
));

// Filtrar los minimarkets según los criterios seleccionados
$filas = array_values(array_filter(
    $comercios,
    function ($m) use ($buscar, $estado, $delivery, $zona) {

        return (
            $buscar === '' ||
            mb_stripos(
                $m['nombre'] . ' ' . $m['propietario'] . ' ' . $m['direccion'],
                $buscar
            ) !== false
        )
        && (
            !in_array($estado, ['0', '1'], true) ||
            (string) $m['actividad'] === $estado
        )
        && (
            !in_array($delivery, ['0', '1'], true) ||
            (string) $m['delivery_disponible'] === $delivery
        )
        && (
            !$zona ||
            (int) $m['id_zona'] === $zona
        );
    }
));

// Configurar la paginación de los resultados
$paginas = max(1, (int) ceil(count($filas) / 15));

$pagina = min(
    $paginas,
    max(1, filter_input(INPUT_GET, 'pagina', FILTER_VALIDATE_INT) ?: 1)
);

// Recuperar el mensaje de la operación anterior
$mensaje = $_SESSION['minimarket_mensaje'] ?? null;

unset($_SESSION['minimarket_mensaje']);

// Cargar la cabecera del panel administrativo
$seccion_admin = 'minimarkets';

require __DIR__ . '/minimarkets_cabecera.php';

?>

<section class="panel-hero">

    <h1>Minimarkets registrados</h1>

    <p>Supervisa los comercios de MiniAppKet.</p>

</section>

<!-- Mensajes de las operaciones -->

<?php if ($mensaje): ?>

    <p role="status" class="ua-msg <?= $mensaje[1] ? 'ua-error' : '' ?>">
        <?= e($mensaje[0]) ?>
    </p>

<?php endif; ?>

<!-- Estadísticas generales -->

<div class="ua-stats">

    <?php foreach ([
        'Total' => count($comercios),
        'Activos' => $activos,
        'Inactivos' => count($comercios) - $activos,
        'Activos con delivery' => $conDelivery
    ] as $titulo => $valor): ?>

        <div>
            <?= e($titulo) ?>
            <strong><?= $valor ?></strong>
        </div>

    <?php endforeach; ?>

</div>

<!-- Filtros de búsqueda -->

<form class="ua-filtros" method="get">

    <label>
        Buscar

        <input
            name="buscar"
            value="<?= e($buscar) ?>"
            placeholder="Nombre, propietario o dirección"
        >
    </label>

    <label>
        Zona

        <select name="zona">

            <option value="0">Todas</option>

            <?php foreach ($zonas as $z): ?>

                <option
                    value="<?= (int) $z['id'] ?>"
                    <?= $zona === (int) $z['id'] ? 'selected' : '' ?>
                >
                    <?= e($z['nombre']) ?>
                </option>

            <?php endforeach; ?>

        </select>
    </label>

    <!-- Filtros de estado y disponibilidad de delivery -->

    <?php foreach ([
        'estado' => ['Estado', 'Activo', 'Inactivo'],
        'delivery' => ['Delivery', 'Disponible', 'No disponible']
    ] as $campo => $op): ?>

        <label>
            <?= e($op[0]) ?>

            <select name="<?= $campo ?>">

                <option value="">Todos</option>

                <option
                    value="1"
                    <?= $$campo === '1' ? 'selected' : '' ?>
                >
                    <?= e($op[1]) ?>
                </option>

                <option
                    value="0"
                    <?= $$campo === '0' ? 'selected' : '' ?>
                >
                    <?= e($op[2]) ?>
                </option>

            </select>
        </label>

    <?php endforeach; ?>

    <button>Filtrar</button>

    <a href="minimarkets_admin.php">Limpiar</a>

</form>

<p><?= count($filas) ?> comercios encontrados</p>

<!-- Listado de minimarkets -->

<div class="ua-tabla">

    <table>

        <thead>

            <tr>
                <th>Comercio</th>
                <th>Propietario</th>
                <th>Zona / dirección</th>
                <th>Estado</th>
                <th>Delivery</th>
                <th>Acciones</th>
            </tr>

        </thead>

        <tbody>

            <?php foreach (array_slice($filas, ($pagina - 1) * 15, 15) as $m): ?>

                <tr>

                    <td>

                        <div class="mm-comercio">

                            <?php if ($m['imagen']): ?>

                                <img
                                    src="../<?= e($m['imagen']) ?>"
                                    alt=""
                                    loading="lazy"
                                >

                            <?php endif; ?>

                            <strong><?= e($m['nombre']) ?></strong>

                        </div>

                    </td>

                    <td>
                        <?= e($m['propietario'] ?: 'Sin propietario vinculado') ?>
                    </td>

                    <td>
                        <?= e($m['zona'] ?? 'Sin zona') ?>
                        <small><?= e($m['direccion']) ?></small>
                    </td>

                    <td>
                        <?= $m['actividad'] ? 'Activo' : 'Inactivo' ?>
                    </td>

                    <td>
                        <?= $m['delivery_disponible'] ? 'Configurado' : 'No disponible' ?>
                    </td>

                    <td>

                        <a
                            class="ua-btn"
                            href="editar_minimarket.php?id=<?= (int) $m['id_minimarket'] ?>"
                        >
                            Ver ficha
                        </a>

                    </td>

                </tr>

            <?php endforeach; ?>

            <?php if (!$filas): ?>

                <tr>
                    <td colspan="6">No se encontraron minimarkets.</td>
                </tr>

            <?php endif; ?>

        </tbody>

    </table>

</div>

<!-- Paginación del listado -->

<p class="ua-pages">

    <?php if ($pagina > 1): ?>

        <a href="?<?= e(http_build_query(array_merge($_GET, ['pagina' => $pagina - 1]))) ?>">
            Anterior
        </a>

    <?php endif; ?>

    Página <?= $pagina ?> de <?= $paginas ?>

    <?php if ($pagina < $paginas): ?>

        <a href="?<?= e(http_build_query(array_merge($_GET, ['pagina' => $pagina + 1]))) ?>">
            Siguiente
        </a>

    <?php endif; ?>

</p>

</main>
</div>
</body>
</html>