// Enviar solicitudes en serie para evitar que el contador
// retroceda por respuestas recibidas fuera de orden

let colaCarrito = Promise.resolve();


// CONTROLAR ENVÍO DEL FORMULARIO

document.addEventListener('submit', event => {

    const form = event.target;

    // Verificar formulario y disponibilidad de las funciones
    if (
        !form.matches('form.cat-cart') ||
        !window.fetch ||
        !window.MK?.notificar
    ) {
        return;
    }

    event.preventDefault();

    const boton = form.querySelector('button');

    // Evitar solicitudes duplicadas
    if (boton.disabled) {
        return;
    }

    // Obtener datos del formulario
    const datos = new FormData(form);
    const texto = boton.textContent;

    // Deshabilitar temporalmente el botón
    boton.disabled = true;
    boton.textContent = 'Añadiendo…';


    // PROCESAR SOLICITUD EN COLA

    colaCarrito = colaCarrito.then(async () => {

        try {

            // Enviar solicitud al servidor mediante AJAX
            const respuesta = await fetch(form.action, {

                method: 'POST',
                body: datos,
                credentials: 'same-origin',

                headers: {
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'application/json'
                },

                redirect: 'error'

            });

            const resultado = await respuesta.json();

            // Verificar respuesta del servidor
            if (!respuesta.ok || !resultado.ok) {

                MK.notificar(
                    'error',
                    'No se pudo añadir',
                    resultado.texto || 'Intenta nuevamente.'
                );

                return;

            }

            // ACTUALIZAR CONTADOR DEL CARRITO

            document.querySelectorAll('.mk-nav-count').forEach(el => {

                el.textContent = String(resultado.total);
                el.hidden = false;

            });

            // Notificar incorporación exitosa del producto
            MK.notificar(
                'exito',
                'Producto añadido',
                resultado.texto
            );

        } catch (error) {

            // Notificar errores de comunicación
            MK.notificar(
                'error',
                'No pudimos confirmar la operación',
                'Revisa tu carrito antes de volver a intentarlo.'
            );

        } finally {

            // Restaurar estado original del botón
            boton.disabled = false;
            boton.textContent = texto;

        }

    });

});