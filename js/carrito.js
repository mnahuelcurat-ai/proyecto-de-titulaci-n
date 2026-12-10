(() => {

    // CONFIGURACIÓN INICIAL

    const root = document.querySelector('.carrito');

    if (!root || !window.fetch || !window.MK?.notificar) {
        return;
    }

    // Formatear montos en pesos chilenos
    const money = n => '$' + Number(n).toLocaleString('es-CL');

    let busy = false;

    const dialog = document.querySelector('#cart-confirm');


    // GESTIONAR CONTROLES DEL CARRITO

    function controls() {

        root.querySelectorAll('.cart-item').forEach(row => {

            const input = row.querySelector('[name=cantidad]');

            // Controlar botones de aumento y disminución
            row.querySelectorAll('[data-step]').forEach(b => {

                b.hidden = false;

                b.disabled = busy ||
                    input.disabled ||
                    (
                        Number(b.dataset.step) < 0
                            ? Number(input.value) <= 1
                            : Number(input.value) >= Number(input.max)
                    );

            });

            // Ocultar actualización manual de cantidades
            row.querySelector('.cart-update').hidden = true;

            input.readOnly = true;

            // Bloquear eliminación durante una operación
            row.querySelector('.cart-remove button').disabled = busy;

        });

        root.classList.toggle('cart-busy', busy);

        const checkout = document.querySelector('#cart-checkout');

        checkout.setAttribute('aria-disabled', String(busy));

    }


    // ACTUALIZAR CONTENIDO DEL CARRITO

    function render(state) {

        // Organizar productos mediante su identificador
        const byId = new Map(
            state.items.map(p => [String(p.id_producto), p])
        );

        let unknown = false;

        const sums = new Map();

        // Calcular subtotales por minimarket
        state.items.forEach(p => {

            sums.set(
                String(p.id_minimarket),
                (sums.get(String(p.id_minimarket)) || 0) +
                Number(p.precio) * Number(p.cantidad)
            );

            // Detectar productos que no aparecen en la página
            if (!root.querySelector(`[data-product="${Number(p.id_producto)}"]`)) {

                unknown = true;

            }

        });

        // ACTUALIZAR PRODUCTOS

        root.querySelectorAll('[data-product]').forEach(row => {

            const p = byId.get(row.dataset.product);

            // Eliminar productos que ya no están en el carrito
            if (!p) {

                row.remove();

                return;

            }

            const input = row.querySelector('[name=cantidad]');

            // Actualizar cantidad y stock disponible
            input.value = p.cantidad;
            input.max = Math.max(1, Number(p.stock));

            input.disabled = !(
                Number(p.actividad) &&
                Number(p.local_activo)
            );

            // Actualizar precio unitario
            row.querySelector('[data-unit]').textContent =
                `${money(p.precio)} c/u · ${p.stock} disponibles`;

            // Actualizar subtotal del producto
            row.querySelector('[data-amount]').textContent =
                money(Number(p.precio) * Number(p.cantidad));

            // Mostrar advertencias de disponibilidad
            row.querySelector('[data-warning]').hidden =
                !input.disabled &&
                Number(p.cantidad) <= Number(p.stock);

        });

        // ACTUALIZAR MINIMARKETS

        root.querySelectorAll('[data-store]').forEach(g => {

            if (!sums.has(g.dataset.store)) {

                g.remove();

            } else {

                g.querySelector('[data-subtotal]').textContent =
                    money(sums.get(g.dataset.store));

            }

        });

        // ACTUALIZAR TOTALES DEL CARRITO

        root.querySelectorAll('[data-total]').forEach(e => {

            e.textContent = money(state.importe);

        });

        root.querySelector('[data-units]').textContent = state.unidades;

        // Actualizar contador del navbar
        document.querySelectorAll('.mk-nav-count').forEach(e => {

            e.textContent = state.unidades;

            e.hidden = false;

        });

        // Actualizar resumen de productos y minimarkets
        document.querySelector('#cart-count').textContent =
            `${state.unidades} unidades · ${state.items.length} productos · ${sums.size} minimarkets`;

        // CONTROLAR VISIBILIDAD DE LAS SECCIONES

        document.querySelector('#cart-empty').hidden =
            state.items.length > 0;

        document.querySelector('#cart-layout').hidden =
            !state.items.length;

        document.querySelector('#cart-invalid').hidden =
            state.valido && !unknown;

        document.querySelector('#cart-checkout').hidden =
            !state.valido || unknown;

        // Advertir cambios realizados desde otra pestaña
        if (unknown) {

            document.querySelector('#cart-invalid').textContent =
                'El carrito cambió en otra pestaña. Recarga para ver todos los productos.';

        }

    }


    // ENVIAR SOLICITUDES MEDIANTE AJAX

    async function send(form, quantity) {

        // Evitar operaciones simultáneas
        if (busy) {
            return;
        }

        busy = true;

        const data = new FormData(form);

        // Incorporar la nueva cantidad cuando corresponda
        if (quantity !== undefined) {

            data.set('cantidad', quantity);

        }

        controls();

        try {

            // Enviar solicitud al servidor
            const response = await fetch(form.action, {

                method: 'POST',
                body: data,
                credentials: 'same-origin',

                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'application/json'
                },

                redirect: 'error'

            });

            const result = await response.json();

            // Verificar respuesta del servidor
            if (!response.ok || !result.ok) {

                MK.notificar(
                    'error',
                    'No se pudo actualizar',
                    result.texto || 'Intenta nuevamente.'
                );

                return;

            }

            // Actualizar contenido del carrito
            render(result.estado);

            // Notificar eliminación de un producto
            if (form.matches('.cart-remove')) {

                MK.notificar(
                    'exito',
                    'Producto eliminado',
                    result.texto
                );

            }

        } catch (e) {

            // Notificar errores de comunicación
            MK.notificar(
                'error',
                'No pudimos confirmar la operación',
                'Recarga el carrito antes de volver a intentarlo.'
            );

        } finally {

            // Habilitar nuevamente los controles
            busy = false;

            controls();

        }

    }


    // CONTROLAR BOTONES DE CANTIDAD

    root.addEventListener('click', e => {

        const b = e.target.closest('[data-step]');

        if (b) {

            const form = b.form;

            const input = form.querySelector('[name=cantidad]');

            // Calcular nueva cantidad
            const n = Number(input.value) + Number(b.dataset.step);

            // Validar cantidad antes de enviar la solicitud
            if (n >= 1 && n <= Number(input.max)) {

                send(form, n);

            }

        }

        // Impedir continuar la compra durante una actualización
        if (e.target.closest('#cart-checkout') && busy) {

            e.preventDefault();

        }

    });


    // CONTROLAR ENVÍO DE FORMULARIOS

    root.addEventListener('submit', async e => {

        const form = e.target;

        // Procesar únicamente formularios del carrito
        if (!form.matches('.cart-quantity,.cart-remove')) {
            return;
        }

        e.preventDefault();

        if (busy) {
            return;
        }

        // CONFIRMAR ELIMINACIÓN DE PRODUCTOS

        if (form.matches('.cart-remove')) {

            // Utilizar ventana de confirmación personalizada
            if (dialog?.showModal) {

                if (dialog.open) {
                    return;
                }

                // Mostrar nombre del producto en la confirmación
                dialog.querySelector('p').textContent =
                    '¿Deseas eliminar ' +
                    form.closest('.cart-item')
                        .querySelector('.cart-info strong').textContent +
                    ' de tu carrito?';

                dialog.returnValue = 'cancelar';

                // Esperar respuesta del usuario
                const yes = await new Promise(resolve => {

                    dialog.addEventListener(
                        'close',
                        () => resolve(dialog.returnValue === 'confirmar'),
                        { once: true }
                    );

                    dialog.showModal();

                });

                if (!yes) {
                    return;
                }

            } else if (!confirm('¿Eliminar producto?')) {

                // Confirmación alternativa para navegadores incompatibles
                return;

            }

        }

        // Enviar formulario al servidor
        send(form);

    });


    // INICIALIZAR CONTROLES

    controls();

})();