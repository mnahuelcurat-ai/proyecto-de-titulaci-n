<?php

require_once __DIR__ . '/usuarios_seguridad.php';

// Consultas de solo lectura mediante sentencias preparadas
function op_filas(string $sql, array $params = []): array {

    global $conexion;

    $stmt = $conexion->prepare($sql);

    if ($params) {
        $stmt->bind_param(str_repeat('s', count($params)), ...$params);
    }

    $stmt->execute();

    $filas = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

    $stmt->close();

    return $filas;
}

// Obtener parámetros de búsqueda
function op_get(string $key): string {

    return is_string($_GET[$key] ?? null)
        ? trim($_GET[$key])
        : '';
}

// Validar el formato de las fechas
function op_fecha(string $key): string {

    $v = op_get($key);

    $d = DateTimeImmutable::createFromFormat('!Y-m-d', $v);

    return $d && $d->format('Y-m-d') === $v ? $v : '';
}

// Formatear valores monetarios
function op_dinero($v): string {

    return '$' . number_format((float) $v, 0, ',', '.');
}

// Formatear los nombres de los estados
function op_estado($v): string {

    return ucfirst(str_replace('_', ' ', (string) $v));
}

// Generar enlaces conservando los filtros actuales
function op_url(array $cambios): string {

    return '?' . http_build_query(array_merge($_GET, $cambios));
}

// Estados y métodos de pago disponibles
$estados = [
    'pendiente',
    'aceptado',
    'en_preparacion',
    'listo',
    'en_reparto',
    'entregado',
    'cancelado'
];

$pagos = [
    'pendiente',
    'aprobado',
    'rechazado',
    'reembolsado'
];

$metodos = [
    'debito',
    'credito',
    'transferencia'
];

// Obtener los filtros seleccionados
$vista = op_get('vista') === 'pedidos' ? 'pedidos' : 'compras';

$desde = op_fecha('desde');
$hasta = op_fecha('hasta');
$estado = op_get('estado');
$pago = op_get('pago');
$metodo = op_get('metodo');
$tienda = max(0, (int) op_get('tienda'));
$buscar = op_get('buscar');
$id = max(0, (int) op_get('id'));

$seccion_admin = 'operaciones';

$compra = null;
$pedidos = [];
$detalle = [];

// Consultar el detalle de una compra
if ($id) {

    $compra = op_filas(
        'SELECT c.*, u.nombre AS cliente
         FROM compras c
         LEFT JOIN usuarios u ON u.id_usuario = c.id_usuario
         WHERE c.id_compra = ?',
        [$id]
    )[0] ?? null;

    if (!$compra) {
        http_response_code(404);
        exit('Compra no encontrada.');
    }

    // Obtener los pedidos asociados a la compra
    $pedidos = op_filas(
        'SELECT p.*, m.nombre AS comercio
         FROM pedidos p
         JOIN minimarkets m ON m.id_minimarket = p.id_minimarket
         WHERE p.id_compra = ?
         ORDER BY p.id_pedido',
        [$id]
    );

    // Obtener los productos de cada pedido
    foreach (op_filas(
        'SELECT d.*
         FROM pedido_detalle d
         JOIN pedidos p ON p.id_pedido = d.id_pedido
         WHERE p.id_compra = ?
         ORDER BY d.id_detalle',
        [$id]
    ) as $d) {

        $detalle[$d['id_pedido']][] = $d;
    }

} else {

    // Obtener los minimarkets disponibles para los filtros
    $tiendas = op_filas(
        'SELECT id_minimarket, nombre
         FROM minimarkets
         ORDER BY nombre'
    );

    // Calcular las ventas de pedidos no cancelados con pago aprobado
    $kpi = op_filas(
        "SELECT
            COALESCE(
                SUM(
                    CASE
                        WHEN DATE(c.fecha_compra) = CURDATE()
                        THEN p.subtotal
                        ELSE 0
                    END
                ), 0
            ) AS hoy,

            COALESCE(
                SUM(
                    CASE
                        WHEN YEAR(c.fecha_compra) = YEAR(CURDATE())
                        AND MONTH(c.fecha_compra) = MONTH(CURDATE())
                        THEN p.subtotal
                        ELSE 0
                    END
                ), 0
            ) AS mes,

            COALESCE(SUM(p.subtotal), 0) AS total

         FROM pedidos p
         JOIN compras c ON c.id_compra = p.id_compra
         WHERE c.estado_pago = 'aprobado'
         AND p.estado <> 'cancelado'"
    )[0];

    // Preparar los últimos siete días para el gráfico de ventas
    $dias = [];

    for ($i = 6; $i >= 0; $i--) {
        $dias[date('Y-m-d', strtotime("-$i days"))] = 0;
    }

    // Obtener las ventas agrupadas por día
    foreach (op_filas(
        "SELECT
            DATE(c.fecha_compra) AS dia,
            SUM(p.subtotal) AS total
         FROM pedidos p
         JOIN compras c ON c.id_compra = p.id_compra
         WHERE c.estado_pago = 'aprobado'
         AND p.estado <> 'cancelado'
         AND c.fecha_compra >= CURDATE() - INTERVAL 6 DAY
         GROUP BY DATE(c.fecha_compra)"
    ) as $d) {

        if (isset($dias[$d['dia']])) {
            $dias[$d['dia']] = (float) $d['total'];
        }
    }

    // Calcular la distribución de pedidos por estado
    $distribucion = array_fill_keys($estados, 0);

    foreach (op_filas(
        'SELECT estado, COUNT(*) AS total
         FROM pedidos
         GROUP BY estado'
    ) as $d) {

        $distribucion[$d['estado']] = (int) $d['total'];
    }

    // Preparar las condiciones y parámetros de búsqueda
    $where = ['1=1'];
    $params = [];

    // Filtrar por fechas
    if ($desde) {
        $where[] = 'c.fecha_compra >= ?';
        $params[] = $desde;
    }

    if ($hasta) {
        $where[] = 'c.fecha_compra < DATE_ADD(?, INTERVAL 1 DAY)';
        $params[] = $hasta;
    }

    // Filtrar por estado del pago
    if (in_array($pago, $pagos, true)) {
        $where[] = 'c.estado_pago = ?';
        $params[] = $pago;
    }

    // Filtrar por método de pago
    if (in_array($metodo, $metodos, true)) {
        $where[] = 'c.metodo_pago = ?';
        $params[] = $metodo;
    }

    // Buscar por cliente, número de compra o número de pedido
    if ($buscar !== '') {

        $where[] = '(u.nombre LIKE ? OR CAST(c.id_compra AS CHAR) = ?'
            . ($vista === 'pedidos' ? ' OR CAST(p.id_pedido AS CHAR) = ?' : '')
            . ')';

        $params[] = '%' . $buscar . '%';
        $params[] = $buscar;

        if ($vista === 'pedidos') {
            $params[] = $buscar;
        }
    }

    // Preparar los filtros específicos de pedidos
    $cond = [];
    $pp = [];

    if ($tienda) {
        $cond[] = 'p.id_minimarket = ?';
        $pp[] = $tienda;
    }

    if (in_array($estado, $estados, true)) {
        $cond[] = 'p.estado = ?';
        $pp[] = $estado;
    }

    // Aplicar los filtros según la vista seleccionada
    if ($cond) {

        $where[] = $vista === 'pedidos'
            ? implode(' AND ', $cond)
            : 'EXISTS (
                SELECT 1
                FROM pedidos p
                WHERE p.id_compra = c.id_compra
                AND ' . implode(' AND ', $cond) . '
            )';

        $params = array_merge($params, $pp);
    }

    // Construir la consulta base
    $base = ' FROM compras c
              LEFT JOIN usuarios u ON u.id_usuario = c.id_usuario';

    if ($vista === 'pedidos') {

        $base .= ' JOIN pedidos p ON p.id_compra = c.id_compra
                   JOIN minimarkets m ON m.id_minimarket = p.id_minimarket';
    }

    $base .= ' WHERE ' . implode(' AND ', $where);

    // Obtener la cantidad total de resultados
    $total = (int) op_filas(
        'SELECT COUNT(*) AS n' . $base,
        $params
    )[0]['n'];

    // Configurar la paginación
    $paginas = max(1, (int) ceil($total / 15));

    $pagina = min(
        $paginas,
        max(1, (int) op_get('pagina'))
    );

    $offset = ($pagina - 1) * 15;

    // Obtener los resultados de la página actual
    $filas = op_filas(
        'SELECT c.*, u.nombre AS cliente'
        . (
            $vista === 'pedidos'
                ? ', p.id_pedido,
                     p.estado,
                     p.subtotal,
                     p.costo_delivery,
                     p.modalidad_entrega,
                     m.nombre AS comercio'
                : ''
        )
        . $base
        . ' ORDER BY c.fecha_compra DESC, c.id_compra DESC'
        . ($vista === 'pedidos' ? ', p.id_pedido DESC' : '')
        . " LIMIT 15 OFFSET $offset",
        $params
    );
}

?>

<!DOCTYPE html>
<html lang="es">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <title>Compras y pedidos | MiniAppKet</title>

    <link rel="stylesheet" href="../css/variables.css">
    <link rel="stylesheet" href="../css/paneles.css">
    <link rel="stylesheet" href="../css/usuarios-admin.css">
    <link rel="stylesheet" href="../css/operaciones.css">

</head>

<body>

    <div class="panel-layout">

        <?php require __DIR__ . '/usuarios_sidebar.php'; ?>

        <main class="panel-main">

            <header class="panel-hero">

                <p class="panel-kicker">ADMINISTRACIÓN GENERAL</p>

                <h1><?= $compra ? 'Compra #' . $id : 'Compras y pedidos' ?></h1>

                <p>Supervisión de operaciones y pagos simulados · Solo lectura</p>

            </header>

            <?php if ($compra): ?>

                <!-- Detalle de la compra seleccionada -->

                <p>
                    <a
                        class="ua-btn"
                        href="<?= e(op_url(['id' => null])) ?>"
                    >
                        Volver al historial
                    </a>
                </p>

                <section class="op-card">

                    <h2>Información de compra</h2>

                    <p>
                        Cliente: <?= e($compra['cliente'] ?? 'No registrado') ?>
                        · <?= e($compra['fecha_compra']) ?>
                    </p>

                    <p>
                        Pago simulado: <?= e(op_estado($compra['estado_pago'])) ?>
                        · <?= e(op_estado($compra['metodo_pago'])) ?>
                    </p>

                    <p>
                        Productos: <?= op_dinero($compra['subtotal_productos']) ?>
                        · Delivery: <?= op_dinero($compra['total_delivery']) ?>
                        · <strong>Total original: <?= op_dinero($compra['total']) ?></strong>
                    </p>

                </section>

                <!-- Pedidos asociados a la compra -->

                <?php foreach ($pedidos as $p): ?>

                    <section class="op-card">

                        <h2>
                            Pedido #<?= (int) $p['id_pedido'] ?>
                            · <?= e($p['comercio']) ?>
                        </h2>

                        <p>
                            <?= e(op_estado($p['estado'])) ?>
                            · <?= e(op_estado($p['modalidad_entrega'] ?? 'No registrada')) ?>
                        </p>

                        <div class="ua-tabla">

                            <table>

                                <thead>

                                    <tr>
                                        <th>Producto</th>
                                        <th>Cantidad</th>
                                        <th>Precio unitario</th>
                                        <th>Subtotal</th>
                                    </tr>

                                </thead>

                                <tbody>

                                    <?php foreach ($detalle[$p['id_pedido']] ?? [] as $d): ?>

                                        <tr>

                                            <td><?= e($d['nombre_producto']) ?></td>

                                            <td><?= (int) $d['cantidad'] ?></td>

                                            <td><?= op_dinero($d['precio_unitario']) ?></td>

                                            <td><?= op_dinero($d['subtotal']) ?></td>

                                        </tr>

                                    <?php endforeach; ?>

                                </tbody>

                            </table>

                        </div>

                        <p>
                            Subtotal: <?= op_dinero($p['subtotal']) ?>
                            · Delivery: <?= op_dinero($p['costo_delivery']) ?>
                        </p>

                    </section>

                <?php endforeach; ?>

            <?php else: ?>

                <!-- Indicadores generales de ventas -->

                <p>
                    Indicadores globales, independientes de los filtros.
                    Ventas simuladas de productos, sin delivery ni pedidos cancelados.
                </p>

                <div class="ua-stats">

                    <?php foreach ([
                        'hoy' => 'Ventas hoy',
                        'mes' => 'Ventas del mes',
                        'total' => 'Ventas acumuladas'
                    ] as $k => $label): ?>

                        <div>

                            <?= e($label) ?>

                            <strong><?= op_dinero($kpi[$k]) ?></strong>

                        </div>

                    <?php endforeach; ?>

                </div>

                <!-- Gráficos de ventas y pedidos -->

                <div class="op-graficos">

                    <section class="op-card">

                        <h2>Ventas · últimos 7 días</h2>

                        <?php foreach ($dias as $dia => $v): ?>

                            <div class="op-bar">

                                <span><?= e(date('d/m', strtotime($dia))) ?></span>

                                <div>
                                    <i style="width:<?= 100 * $v / max(1, max($dias)) ?>%"></i>
                                </div>

                                <strong><?= op_dinero($v) ?></strong>

                            </div>

                        <?php endforeach; ?>

                    </section>

                    <section class="op-card">

                        <h2>Pedidos por estado</h2>

                        <?php foreach ($distribucion as $s => $n): ?>

                            <div class="op-bar">

                                <span><?= e(op_estado($s)) ?></span>

                                <div>
                                    <i style="width:<?= 100 * $n / max(1, max($distribucion)) ?>%"></i>
                                </div>

                                <strong><?= $n ?></strong>

                            </div>

                        <?php endforeach; ?>

                    </section>

                </div>

                <!-- Navegación entre compras y pedidos -->

                <nav class="op-tabs">

                    <a
                        class="ua-btn"
                        href="<?= e(op_url(['vista' => 'compras', 'pagina' => 1])) ?>"
                        <?= $vista === 'compras' ? 'aria-current="page"' : '' ?>
                    >
                        Compras
                    </a>

                    <a
                        class="ua-btn"
                        href="<?= e(op_url(['vista' => 'pedidos', 'pagina' => 1])) ?>"
                        <?= $vista === 'pedidos' ? 'aria-current="page"' : '' ?>
                    >
                        Pedidos
                    </a>

                </nav>

                <!-- Filtros de búsqueda -->

                <form class="ua-filtros" method="get">

                    <input
                        type="hidden"
                        name="vista"
                        value="<?= e($vista) ?>"
                    >

                    <label>
                        Cliente o número

                        <input
                            name="buscar"
                            value="<?= e($buscar) ?>"
                        >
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

                    <label>
                        Minimarket

                        <select name="tienda">

                            <option value="0">Todos</option>

                            <?php foreach ($tiendas as $t): ?>

                                <option
                                    value="<?= (int) $t['id_minimarket'] ?>"
                                    <?= $tienda == (int) $t['id_minimarket'] ? 'selected' : '' ?>
                                >
                                    <?= e($t['nombre']) ?>
                                </option>

                            <?php endforeach; ?>

                        </select>
                    </label>

                    <!-- Filtros de estado y método de pago -->

                    <?php foreach ([
                        'estado' => ['Estado del pedido', $estados, $estado],
                        'pago' => ['Estado del pago', $pagos, $pago],
                        'metodo' => ['Método de pago', $metodos, $metodo]
                    ] as $key => [$label, $opciones, $actual]): ?>

                        <label>

                            <?= e($label) ?>

                            <select name="<?= e($key) ?>">

                                <option value="">Todos</option>

                                <?php foreach ($opciones as $o): ?>

                                    <option
                                        value="<?= e($o) ?>"
                                        <?= $o === $actual ? 'selected' : '' ?>
                                    >
                                        <?= e(op_estado($o)) ?>
                                    </option>

                                <?php endforeach; ?>

                            </select>

                        </label>

                    <?php endforeach; ?>

                    <button>Filtrar</button>

                    <a href="?vista=<?= e($vista) ?>">Limpiar</a>

                </form>

                <!-- Cantidad de resultados encontrados -->

                <p>
                    <?= $total ?> resultados.

                    <?= $vista === 'compras'
                        ? 'Los filtros de comercio y estado seleccionan compras que contienen un pedido coincidente; el monto es el total original de toda la compra.'
                        : '' ?>
                </p>

                <!-- Historial de compras y pedidos -->

                <div class="ua-tabla">

                    <table>

                        <thead>

                            <tr>

                                <th>Compra</th>

                                <?php if ($vista === 'pedidos'): ?>

                                    <th>Pedido / comercio</th>
                                    <th>Estado / modalidad</th>

                                <?php endif; ?>

                                <th>Cliente / fecha</th>
                                <th>Pago simulado</th>
                                <th>Monto original</th>
                                <th>Detalle</th>

                            </tr>

                        </thead>

                        <tbody>

                            <?php foreach ($filas as $f): ?>

                                <tr>

                                    <td>#<?= (int) $f['id_compra'] ?></td>

                                    <?php if ($vista === 'pedidos'): ?>

                                        <td>

                                            #<?= (int) $f['id_pedido'] ?>

                                            <small><?= e($f['comercio']) ?></small>

                                        </td>

                                        <td>

                                            <?= e(op_estado($f['estado'])) ?>

                                            <small>
                                                <?= e(op_estado($f['modalidad_entrega'] ?? 'No registrada')) ?>
                                            </small>

                                        </td>

                                    <?php endif; ?>

                                    <td>

                                        <?= e($f['cliente'] ?? 'No registrado') ?>

                                        <small><?= e($f['fecha_compra']) ?></small>

                                    </td>

                                    <td>

                                        <?= e(op_estado($f['estado_pago'])) ?>

                                        <small><?= e(op_estado($f['metodo_pago'])) ?></small>

                                    </td>

                                    <td>

                                        <?= op_dinero(
                                            $vista === 'pedidos'
                                                ? $f['subtotal'] + $f['costo_delivery']
                                                : $f['total']
                                        ) ?>

                                    </td>

                                    <td>

                                        <a
                                            class="ua-btn"
                                            href="<?= e(op_url(['id' => $f['id_compra']])) ?>"
                                        >
                                            Ver compra
                                        </a>

                                    </td>

                                </tr>

                            <?php endforeach; ?>

                            <?php if (!$filas): ?>

                                <tr>

                                    <td colspan="<?= $vista === 'pedidos' ? 7 : 5 ?>">
                                        No hay operaciones para estos filtros.
                                    </td>

                                </tr>

                            <?php endif; ?>

                        </tbody>

                    </table>

                </div>

                <!-- Paginación del historial -->

                <p class="ua-pages">

                    <?php if ($pagina > 1): ?>

                        <a href="<?= e(op_url(['pagina' => $pagina - 1])) ?>">
                            Anterior
                        </a>

                    <?php endif; ?>

                    Página <?= $pagina ?> de <?= $paginas ?>

                    <?php if ($pagina < $paginas): ?>

                        <a href="<?= e(op_url(['pagina' => $pagina + 1])) ?>">
                            Siguiente
                        </a>

                    <?php endif; ?>

                </p>

            <?php endif; ?>

        </main>

    </div>

</body>

</html>