// ACTUALIZAR LA VISTA PREVIA SIN GUARDAR CAMBIOS
const form = document.querySelector('#delivery-form');

if (form) {
    const campo = id => document.getElementById(id);
    const moneda = n => Number(n).toLocaleString('es-CL', {
        style: 'currency',
        currency: 'CLP'
    });

    function actualizar() {
        const activo = campo('disponible').checked;
        campo('radio').min = activo ? '0.01' : '0';
        campo('vista-estado').textContent = activo ? 'Delivery disponible' : 'Solo retiro en minimarket';
        campo('vista-estado').classList.toggle('available', activo);

        // Los campos permanecen habilitados para conservar sus valores al enviar.
        form.querySelectorAll('[data-delivery]').forEach(fila => {
            fila.hidden = !activo;
        });

        campo('vista-costo').textContent = campo('costo').validity.valid ? moneda(campo('costo').value) : 'Valor pendiente';
        campo('vista-minimo').textContent = campo('minimo').validity.valid ? moneda(campo('minimo').value) : 'Valor pendiente';
        campo('vista-radio').textContent = campo('radio').validity.valid ? `${campo('radio').value} km` : 'Valor pendiente';
        campo('vista-tiempo').textContent = campo('tiempo').validity.valid ? `${campo('tiempo').value} minutos` : 'Valor pendiente';
    }

    form.addEventListener('input', actualizar);
    form.addEventListener('change', actualizar);
    actualizar();
}
