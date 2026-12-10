// INICIALIZAR SISTEMA DE NOTIFICACIONES

window.MK = window.MK || {};

MK.notificar = function(tipo, titulo, mensaje) {

    // Obtener contenedor de notificaciones
    const zona = document.querySelector('#mk-notificaciones');

    if (!zona) {
        return;
    }

    // Validar tipo de notificación
    const tipoValido = ['exito', 'error', 'aviso', 'info'].includes(tipo)
        ? tipo
        : 'info';


    // CREAR CONTENEDOR DE LA NOTIFICACIÓN

    const aviso = document.createElement('div');

    aviso.className = 'mk-notice';
    aviso.dataset.type = tipoValido;

    // Establecer rol de accesibilidad
    aviso.setAttribute(
        'role',
        ['error', 'aviso'].includes(tipoValido) ? 'alert' : 'status'
    );


    // CONFIGURAR ICONO SVG

    const ns = 'http://www.w3.org/2000/svg';
    const icono = document.createElementNS(ns, 'svg');

    icono.setAttribute('viewBox', '0 0 24 24');
    icono.setAttribute('fill', 'none');
    icono.setAttribute('stroke', 'currentColor');
    icono.setAttribute('stroke-width', '2');
    icono.setAttribute('stroke-linecap', 'round');
    icono.setAttribute('stroke-linejoin', 'round');
    icono.setAttribute('aria-hidden', 'true');
    icono.setAttribute('class', 'mk-notice-icon');

    // Definir trazos según el tipo de notificación
    const trazos = {

        exito: [
            'M22 12a10 10 0 1 1-6-9.2',
            'm8 11 4 4L22 6'
        ],

        error: [
            'M12 2a10 10 0 1 0 0 20 10 10 0 0 0 0-20',
            'm9 9 6 6m0-6-6 6'
        ],

        aviso: [
            'M12 3 2 21h20L12 3Z',
            'M12 9v5m0 3h.01'
        ],

        info: [
            'M12 2a10 10 0 1 0 0 20 10 10 0 0 0 0-20',
            'M12 11v6m0-10h.01'
        ]

    };

    // Incorporar trazos al icono
    trazos[tipoValido].forEach(d => {

        const p = document.createElementNS(ns, 'path');

        p.setAttribute('d', d);

        icono.append(p);

    });


    // CREAR CONTENIDO DE LA NOTIFICACIÓN

    const contenido = document.createElement('div');
    const t = document.createElement('strong');
    const p = document.createElement('p');
    const b = document.createElement('button');

    // Asignar título y mensaje
    t.textContent = titulo;
    p.textContent = mensaje;

    // Configurar botón de cierre
    b.type = 'button';
    b.textContent = '×';

    b.setAttribute('aria-label', 'Cerrar notificación');

    // Incorporar elementos al contenedor
    contenido.append(t, p);

    aviso.append(icono, contenido, b);


    // CREAR BARRA DE PROGRESO

    const barra = document.createElement('span');

    barra.className = 'mk-notice-progress';

    barra.setAttribute('aria-hidden', 'true');

    aviso.append(barra);

    // Mostrar notificación
    zona.append(aviso);


    // CONFIGURAR DURACIÓN DE LA NOTIFICACIÓN

    // Duración expresada en milisegundos
    const duracion = {
        exito: 4000,
        error: 8000,
        aviso: 6000,
        info: 5000
    }[tipoValido];

    // Variables de control
    let restante = duracion;
    let anterior = null;
    let frame = 0;
    let cerrado = false;
    let hover = false;
    let foco = false;


    // CERRAR NOTIFICACIÓN

    function cerrar() {

        // Evitar ejecutar el cierre más de una vez
        if (cerrado) {
            return;
        }

        cerrado = true;

        cancelAnimationFrame(frame);

        // Aplicar animación de salida
        aviso.classList.add('mk-notice-exit');

        // Eliminar notificación después de la animación
        setTimeout(() => aviso.remove(), 220);

    }


    // ACTUALIZAR BARRA DE PROGRESO

    function tick(ahora) {

        if (cerrado) {
            return;
        }

        // Descontar tiempo si la notificación no está pausada
        if (
            anterior !== null &&
            !hover &&
            !foco &&
            !document.hidden
        ) {

            restante -= Math.min(ahora - anterior, 100);

        }

        anterior = ahora;

        // Actualizar tamaño de la barra de progreso
        barra.style.transform =
            `scaleX(${Math.max(0, restante / duracion)})`;

        // Cerrar notificación cuando termine el tiempo
        if (restante <= 0) {

            cerrar();

        } else {

            frame = requestAnimationFrame(tick);

        }

    }


    // CONTROLAR PAUSA MEDIANTE EL CURSOR

    aviso.addEventListener('mouseenter', () => hover = true);

    aviso.addEventListener('mouseleave', () => hover = false);


    // CONTROLAR PAUSA MEDIANTE EL FOCO

    aviso.addEventListener('focusin', () => foco = true);

    aviso.addEventListener('focusout', e => {

        foco = aviso.contains(e.relatedTarget);

    });


    // CONTROLAR CIERRE MANUAL

    b.addEventListener('click', cerrar);


    // INICIAR ANIMACIÓN DE LA BARRA DE PROGRESO

    frame = requestAnimationFrame(tick);

};


// CARGAR NOTIFICACIONES FLASH

function cargarFlash() {

    document.querySelectorAll('[data-mk-flash]').forEach(el => {

        // Mostrar notificación almacenada
        MK.notificar(
            el.dataset.tipo,
            el.dataset.titulo,
            el.dataset.mensaje
        );

        // Eliminar elemento para evitar mostrarlo nuevamente
        el.remove();

    });

}


// INICIALIZAR NOTIFICACIONES AL CARGAR LA PÁGINA

if (document.readyState === 'loading') {

    document.addEventListener('DOMContentLoaded', cargarFlash);

} else {

    cargarFlash();

}