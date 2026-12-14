<?php

// Configuración de rutas y sección actual
$prefijo = $prefijo ?? "";
$seccion = $seccion ?? "";

// Identificar el rol y su panel correspondiente
$esDueno = ($_SESSION['rol'] ?? '') === 'dueno';
$panelInicio = $esDueno ? 'panel_dueno.php' : 'panel_trabajador.php';

?>

<aside class="panel-sidebar">

    <!-- Identidad de MiniAppKet -->
    <a class="panel-brand" href="<?= $prefijo ?>index.php">
        <img src="<?= $prefijo ?>assets/img/identidad/favicon.svg" alt="">
        <span>MiniApp<b>Ket</b></span>
    </a>

    <p class="panel-side-label">
        <?= $esDueno ? 'Propietario' : 'Trabajador' ?>
    </p>

    <nav class="panel-nav" aria-label="Administración">

        <!-- Opciones generales del panel -->
        <a
            href="<?= $prefijo . $panelInicio ?>"
            <?= $seccion === "panel" ? 'aria-current="page"' : '' ?>
        >
            Mi panel
        </a>

        <a
            href="<?= $prefijo ?>gestionar_productos.php"
            <?= $seccion === "productos" ? 'aria-current="page"' : '' ?>
        >
            Productos
        </a>

        <a
            href="<?= $prefijo ?>inventario/gestionar_inventario.php"
            <?= $seccion === "inventario" ? 'aria-current="page"' : '' ?>
        >
            Inventario
        </a>

        <a href="<?= $prefijo . $panelInicio ?>#reposicion">
            Reposición inteligente
        </a>

        <a
            href="<?= $prefijo ?>pedidos/gestionar_pedidos.php"
            <?= $seccion === "pedidos" ? 'aria-current="page"' : '' ?>
        >
            Pedidos
        </a>

        <!-- Opciones exclusivas del propietario -->
        <?php if ($esDueno): ?>

            <a
                href="<?= $prefijo ?>perfil/minimarket.php"
                <?= $seccion === "perfil" ? 'aria-current="page"' : '' ?>
            >
                Mi minimarket
            </a>

            <a
                href="<?= $prefijo ?>personal/equipo.php"
                <?= $seccion === "personal" ? 'aria-current="page"' : '' ?>
            >
                Mi equipo de trabajo
            </a>

            <a
                href="<?= $prefijo ?>delivery/configuracion.php"
                <?= $seccion === "delivery" ? 'aria-current="page"' : '' ?>
            >
                Delivery
            </a>

        <?php endif; ?>

        <!-- Repartos disponibles para propietarios y trabajadores -->
        <?php if (in_array($_SESSION['rol'] ?? '', ['dueno', 'trabajador'], true)): ?>

            <a
                href="<?= $prefijo ?>repartos/mis_repartos.php"
                <?= $seccion === "repartos" ? 'aria-current="page"' : '' ?>
            >
                Mis repartos
            </a>

        <?php endif; ?>

    </nav>

    <!-- Opciones de navegación y cuenta -->
    <div class="panel-side-bottom">

        <a href="<?= $prefijo ?>index.php">
            Ir a la tienda
        </a>

        <a href="<?= $prefijo ?>mi_cuenta.php">
            Mi cuenta
        </a>

        <a href="<?= $prefijo ?>cerrar_sesion.php">
            Cerrar sesión
        </a>

    </div>

</aside>