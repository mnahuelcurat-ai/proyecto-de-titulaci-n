// CONFIRMAR ACCIONES DE REPARTO

document.querySelectorAll('form[data-confirmar]').forEach(form => {

    form.addEventListener('submit', event => {

        // Solicitar confirmación al usuario
        if (!window.confirm(form.dataset.confirmar)) {

            event.preventDefault();

            return;

        }

        // Deshabilitar botones para evitar solicitudes duplicadas
        form.querySelectorAll('button').forEach(b => {

            b.disabled = true;

        });

    });

});