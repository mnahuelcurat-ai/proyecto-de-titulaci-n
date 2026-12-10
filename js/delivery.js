// OBTENER FORMULARIO DE CONFIGURACIÓN DE DELIVERY

const form = document.querySelector('#delivery-form');

if (form) {

    // Obtener elementos mediante su identificador
    const campo = id => document.getElementById(id);

    // Formatear montos en pesos chilenos
    const moneda = n => Number(n).toLocaleString('es-CL', {
        style: 'currency',
        currency: 'CLP'
    });


    // ACTUALIZAR VISTA PREVIA DEL DELIVERY

    function actualizar() {

        // Comprobar si el servicio de delivery está habilitado
        const activo = campo('disponible').checked;

        // Establecer el radio mínimo de cobertura
        campo('radio').min = activo ? '0.01' : '0';

        // Mostrar información según la modalidad disponible
        campo('vista-delivery').textContent = (
            activo
                ? `Delivery disponible · ` +
                  `Envío: ${moneda(campo('costo').value)} · ` +
                  `Compra mínima: ${moneda(campo('minimo').value)} · ` +
                  `Cobertura: ${campo('radio').value} km`
                : 'Solo retiro presencial'
        ) + ` · Preparación: ${campo('tiempo').value} minutos`;

    }


    // DETECTAR CAMBIOS EN EL FORMULARIO

    form.addEventListener('input', actualizar);

    // Generar vista previa inicial
    actualizar();

}