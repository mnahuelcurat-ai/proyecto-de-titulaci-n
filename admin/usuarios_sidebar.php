<aside class="panel-sidebar">

    <a class="panel-brand" href="../index.php">

        <img src="../assets/img/identidad/favicon.svg" alt="">

        <span>MiniApp<b>Ket</b></span>

    </a>

    <p class="panel-side-label">Administrador</p>

    <!-- Navegación del panel administrativo -->

    <nav class="panel-nav" aria-label="Administración">

        <a href="admin.php">Vista general</a>

        <a href="solicitudes_minimarket.php">Solicitudes</a>

        <a
            href="minimarkets_admin.php"
            <?= ($seccion_admin ?? "usuarios") === "minimarkets" ? 'aria-current="page"' : '' ?>
        >
            Minimarkets registrados
        </a>

        <a
            href="usuarios_admin.php"
            <?= ($seccion_admin ?? "usuarios") === "usuarios" ? 'aria-current="page"' : '' ?>
        >
            Usuarios
        </a>

        <a
            href="operaciones.php"
            <?= ($seccion_admin ?? "") === "operaciones" ? 'aria-current="page"' : '' ?>
        >
            Compras y pedidos
        </a>

    </nav>

    <!-- Accesos generales de la cuenta -->

    <div class="panel-side-bottom">

        <a href="../index.php">Ir a la tienda</a>

        <a href="../mi_cuenta.php">Mi cuenta</a>

        <a href="../cerrar_sesion.php">Cerrar sesión</a>

    </div>

</aside>