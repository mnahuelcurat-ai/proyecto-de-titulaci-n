// MOSTRAR Y OCULTAR CONTRASEÑAS

document.querySelectorAll('[data-password]').forEach(button => {

    button.addEventListener('click', () => {

        // Obtener el campo de contraseña asociado al botón
        const input = document.getElementById(button.dataset.password);

        if (!input) {
            return;
        }

        // Comprobar si la contraseña está oculta
        const show = input.type === 'password';

        // Cambiar la visibilidad de la contraseña
        input.type = show ? 'text' : 'password';

        // Actualizar el texto del botón
        button.textContent = show ? 'Ocultar' : 'Mostrar';

        // Actualizar el atributo de accesibilidad
        button.setAttribute('aria-pressed', String(show));

    });

});