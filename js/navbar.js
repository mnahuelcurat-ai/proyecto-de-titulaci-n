// CONFIGURACIÓN DE LA BARRA DE NAVEGACIÓN

document.querySelectorAll('[data-mk-nav]').forEach(nav => {

    // Obtener elementos de navegación
    const toggle = nav.querySelector('.mk-nav-toggle');
    const links = nav.querySelector('.mk-nav-links');
    const account = nav.querySelector('details');

    // Verificar que existan los elementos necesarios
    if (!toggle || !links) {
        return;
    }

    nav.dataset.ready = 'true';


    // CERRAR MENÚ DE NAVEGACIÓN

    function close() {

        links.classList.remove('is-open');

        toggle.setAttribute('aria-expanded', 'false');

        // Cerrar menú de usuario
        if (account) {
            account.open = false;
        }

    }


    // ABRIR Y CERRAR MENÚ MÓVIL

    toggle.addEventListener('click', () => {

        const open = links.classList.toggle('is-open');

        // Actualizar atributo de accesibilidad
        toggle.setAttribute('aria-expanded', String(open));

        // Cerrar menú de usuario si se cierra la navegación
        if (!open && account) {
            account.open = false;
        }

    });


    // CERRAR MENÚ AL HACER CLIC FUERA

    document.addEventListener('click', e => {

        if (!nav.contains(e.target)) {
            close();
        }

    });


    // CONTROLAR NAVEGACIÓN MEDIANTE TECLADO

    nav.addEventListener('keydown', e => {

        if (e.key === 'Escape') {

            // Cerrar menú de usuario
            if (account?.open) {

                account.open = false;

                account.querySelector('summary').focus();

            } else if (links.classList.contains('is-open')) {

                // Cerrar menú móvil
                close();

                toggle.focus();

            }

        }

    });


    // CERRAR MENÚ AL CAMBIAR EL TAMAÑO DE PANTALLA

    matchMedia('(max-width:760px)').addEventListener('change', close);

});