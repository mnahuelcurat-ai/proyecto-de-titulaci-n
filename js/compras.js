// ACTUALIZAR TOTAL DE LA COMPRA

const actualizarTotal = () => {

    // Obtener las modalidades de entrega seleccionadas
    const modos = [...document.querySelectorAll('.modalidad')];

    // Calcular el costo total de los envíos
    const envio = modos.reduce(
        (s, m) => s + (
            m.value === 'delivery'
                ? Number(m.dataset.costo)
                : 0
        ),
        0
    );

    const total = document.getElementById('total');

    // Formatear montos en pesos chilenos
    const fmt = n => '$' + n.toLocaleString('es-CL');

    // Actualizar costo de los envíos
    document.getElementById('envios').textContent = fmt(envio);

    // Actualizar total de la compra
    total.textContent = fmt(Number(total.dataset.base) + envio);

    // Solicitar dirección si algún pedido requiere delivery
    document.getElementById('direccion').required =
        modos.some(m => m.value === 'delivery');

};


// DETECTAR CAMBIOS EN LAS MODALIDADES DE ENTREGA

if (document.getElementById('total')) {

    document.querySelectorAll('.modalidad').forEach(m => {

        m.addEventListener('change', actualizarTotal);

    });

    // Calcular total inicial
    actualizarTotal();

}


// CONFIRMAR PAGO SIMULADO

const form = document.getElementById('checkout');

if (form) {

    form.addEventListener('submit', event => {

        // Solicitar confirmación antes de procesar la compra
        if (!window.confirm(
            '¿Confirmar el pago simulado? No se realizará ningún cobro real.'
        )) {

            event.preventDefault();

            return;

        }

        // Obtener botón de confirmación
        const button = form.querySelector('button[type="submit"]');

        // Evitar envíos duplicados del formulario
        button.disabled = true;
        button.textContent = 'Procesando…';

    });

}