<?php

// La página debe iniciar sesión y cargar conexion.php antes de incluir este componente.

// Determinar la ruta relativa hacia la raíz del proyecto
$mkNavRoot = realpath(__DIR__ . '/..');
$mkNavDir = realpath(dirname($_SERVER['SCRIPT_FILENAME']));
$mkNavPrefix = '';

while (
    $mkNavDir &&
    $mkNavDir !== $mkNavRoot &&
    dirname($mkNavDir) !== $mkNavDir
) {
    $mkNavPrefix .= '../';
    $mkNavDir = dirname($mkNavDir);
}

// Obtener información de la sesión
$mkNavRole = $_SESSION['rol'] ?? '';
$mkNavLogged = !empty($_SESSION['id_usuario']);
$mkNavClient = $mkNavLogged && $mkNavRole === 'cliente';

$mkNavCount = null;

// Consultar la cantidad de productos en el carrito
if ($mkNavClient) {
    try {
        $mkNavStmt = $conexion->prepare(
            'SELECT COALESCE(SUM(d.cantidad), 0) AS total
            FROM carritos c
            JOIN carrito_detalle d
                ON d.id_carrito = c.id_carrito
            WHERE c.id_usuario = ?'
        );

        $mkNavId = (int) $_SESSION['id_usuario'];

        $mkNavStmt->bind_param('i', $mkNavId);
        $mkNavStmt->execute();

        $mkNavCount = (int) $mkNavStmt->get_result()->fetch_assoc()['total'];

        $mkNavStmt->close();

    } catch (Throwable $e) {
        error_log('Navbar: ' . $e->getMessage());
    }
}

// Identificar la página actual
$mkNavPage = basename($_SERVER['SCRIPT_FILENAME']);

// Determinar el panel correspondiente al rol del usuario
$mkNavPanel = [
    'admin' => 'admin/admin.php',
    'dueno' => 'panel_dueno.php',
    'trabajador' => 'panel_trabajador.php',
    'repartidor' => 'panel_repartidor.php'
][$mkNavRole] ?? null;

?>

<header class="mk-nav" data-mk-nav>

    <div class="mk-nav-inner">

        <!-- Identidad de MiniAppKet -->
        <a
            class="mk-nav-logo"
            href="<?= $mkNavPrefix ?>index.php"
            aria-label="MiniAppKet, inicio"
        >
            <img
                src="<?= $mkNavPrefix ?>assets/img/identidad/favicon.svg"
                alt=""
            >

            <span>MiniApp<b>Ket</b></span>
        </a>

        <!-- Botón de navegación para dispositivos móviles -->
        <button
            class="mk-nav-toggle"
            type="button"
            aria-expanded="false"
            aria-controls="mk-nav-links"
        >
            ☰ <span>Menú</span>
        </button>

        <div class="mk-nav-links" id="mk-nav-links">

            <!-- Enlaces principales -->
            <a
                href="<?= $mkNavPrefix ?>index.php"
                <?= $mkNavPage === 'index.php' ? 'aria-current="page"' : '' ?>
            >
                Inicio
            </a>

            <a
                href="<?= $mkNavPrefix ?>minimarkets.php"
                <?= $mkNavPage === 'minimarkets.php' ? 'aria-current="page"' : '' ?>
            >
                Minimarkets
            </a>

            <a
                href="<?= $mkNavPrefix ?>productos.php"
                <?= $mkNavPage === 'productos.php' ? 'aria-current="page"' : '' ?>
            >
                Productos
            </a>

            <!-- Carrito disponible para clientes -->
            <?php if ($mkNavClient): ?>

                <a
                    href="<?= $mkNavPrefix ?>carrito/ver_carrito.php"
                    <?= $mkNavPage === 'ver_carrito.php' ? 'aria-current="page"' : '' ?>
                >
                    <svg viewBox="0 0 24 24" aria-hidden="true">
                        <path d="M2 3h3l3 13h11l3-10H6M9 21h.01M18 21h.01"/>
                    </svg>

                    Carrito

                    <span
                        class="mk-nav-count"
                        <?= $mkNavCount === null ? 'hidden' : '' ?>
                    >
                        <?= $mkNavCount ?? 0 ?>
                    </span>
                </a>

            <?php endif; ?>

            <!-- Opciones según el estado de la sesión -->
            <?php if ($mkNavLogged): ?>

                <details class="mk-nav-account">

                    <summary>Mi cuenta</summary>

                    <div class="mk-nav-dropdown">

                        <span class="mk-nav-name">
                            <?= htmlspecialchars(
                                (string) ($_SESSION['nombre'] ?? ''),
                                ENT_QUOTES,
                                'UTF-8'
                            ) ?>
                        </span>

                        <?php if ($mkNavClient): ?>

                            <a href="<?= $mkNavPrefix ?>compras/mis_compras.php">
                                Mis compras
                            </a>

                        <?php elseif ($mkNavPanel): ?>

                            <a href="<?= $mkNavPrefix . $mkNavPanel ?>">
                                Mi panel
                            </a>

                        <?php endif; ?>

                        <a href="<?= $mkNavPrefix ?>mi_cuenta.php">
                            Mi cuenta
                        </a>

                        <a href="<?= $mkNavPrefix ?>cerrar_sesion.php">
                            Cerrar sesión
                        </a>

                    </div>

                </details>

            <?php else: ?>

                <a href="<?= $mkNavPrefix ?>login.php">
                    Iniciar sesión
                </a>

                <a
                    class="mk-nav-register"
                    href="<?= $mkNavPrefix ?>registro.php"
                >
                    Registrarse
                </a>

            <?php endif; ?>

        </div>

    </div>

</header>