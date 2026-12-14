// Actualizar el resumen según la modalidad de cada comercio.
const form = document.getElementById('checkout');

if (form) {
    const modos = [...form.querySelectorAll('.modalidad')];
    const total = document.getElementById('total');
    const direccion = document.getElementById('direccion');
    const button = form.querySelector('button[type="submit"]');
    const fmt = n => '$' + n.toLocaleString('es-CL');
    let enviando = false;

    function actualizarTotal() {
        const delivery = modos.filter(m => m.checked && m.value === 'delivery' && !m.disabled);
        const envio = delivery.reduce((s, m) => s + Number(m.dataset.costo), 0);
        document.getElementById('envios').textContent = fmt(envio);
        total.textContent = fmt(Number(total.dataset.base) + envio);
        direccion.required = delivery.length > 0;
        direccion.disabled = delivery.length === 0;
        document.getElementById('ck-direccion').hidden = delivery.length === 0;
    }

    modos.forEach(m => m.addEventListener('change', actualizarTotal));
    actualizarTotal();

    form.addEventListener('submit', event => {
        if (enviando || !window.confirm('¿Confirmar el pago simulado por ' + total.textContent + '? No se realizará ningún cobro real.')) {
            event.preventDefault();
            return;
        }
        enviando = true;
        button.disabled = true;
        button.textContent = 'Procesando…';
    });

    // Restaurar controles al volver mediante el historial del navegador.
    window.addEventListener('pageshow', () => {
        enviando = false;
        button.disabled = false;
        button.textContent = 'Confirmar pago simulado';
        actualizarTotal();
    });
}
