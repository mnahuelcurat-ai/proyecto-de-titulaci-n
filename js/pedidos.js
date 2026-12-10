'use strict';


// FILTRAR PEDIDOS POR ESTADO

const filtro = document.querySelector('#filtro');

if (filtro) {

    filtro.addEventListener('change', () => {

        let visibles = 0;

        // Recorrer los pedidos registrados
        document.querySelectorAll('[data-estado]').forEach(el => {

            // Mostrar únicamente los pedidos del estado seleccionado
            el.hidden =
                filtro.value !== 'todos' &&
                el.dataset.estado !== filtro.value;

            // Contabilizar pedidos visibles
            if (!el.hidden) {

                visibles++;

            }

        });

        // Mostrar mensaje cuando no existan pedidos visibles
        document.querySelector('#sin-pedidos').hidden = visibles !== 0;

    });

}


// CONFIRMAR CAMBIO DE ESTADO DEL PEDIDO

document.querySelectorAll('form[data-confirmar]').forEach(form => {

    form.addEventListener('submit', event => {

        // Solicitar confirmación al usuario
        if (!window.confirm(
            '¿Cambiar estado a ' + form.dataset.confirmar + '?'
        )) {

            event.preventDefault();

            return;

        }

        // Deshabilitar botón para evitar solicitudes duplicadas
        form.querySelector('button').disabled = true;

    });

});