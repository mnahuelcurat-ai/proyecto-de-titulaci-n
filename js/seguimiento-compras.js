(() => {
    const vista = document.querySelector('[data-compra]');
    const aviso = document.getElementById('hc-conexion');
    if (!vista || !aviso) return;
    document.querySelectorAll('[data-cancelar]').forEach(form => {
        form.addEventListener('submit', event => {
            if (!window.confirm('¿Cancelar este pedido? Se devolverán sus productos al inventario.')) event.preventDefault();
        });
    });
    let ocupado = false, detenido = false;
    async function actualizar() {
        if (ocupado || detenido || document.hidden) return;
        ocupado = true;
        const control = new AbortController();
        const limite = setTimeout(() => control.abort(), 10000);
        try {
            const respuesta = await fetch('seguimiento.php?id=' + encodeURIComponent(vista.dataset.compra), {cache:'no-store', credentials:'same-origin', signal:control.signal});
            if (respuesta.redirected || [401,403,404].includes(respuesta.status)) {
                detenido = true;
                aviso.textContent = 'Seguimiento detenido. Vuelve a iniciar sesión o consulta Mis compras.';
                return;
            }
            if (!respuesta.ok) throw new Error('Consulta fallida');
            const datos = await respuesta.json();
            for (const pedido of datos.pedidos) {
                const tarjeta = vista.querySelector('[data-pedido="' + Number(pedido.id) + '"]');
                if (!tarjeta) continue;
                const estado = tarjeta.querySelector('.hc-estado');
                if (estado.dataset.estado !== pedido.estado) {
                    window.location.reload();
                    return;
                }
                estado.textContent = pedido.texto;
                estado.dataset.estado = pedido.estado;
                const lista = tarjeta.querySelector('.hc-progreso');
                lista.replaceChildren(...pedido.pasos.map(paso => {
                    const li = document.createElement('li');
                    li.textContent = paso.texto;
                    li.className = paso.clase;
                    if (paso.clase === 'actual') li.setAttribute('aria-current','step');
                    return li;
                }));
                lista.hidden = pedido.estado === 'cancelado';
                tarjeta.querySelector('.hc-cancelado').hidden = pedido.estado !== 'cancelado';
            }
            aviso.textContent = 'Seguimiento actualizado a las ' + new Date().toLocaleTimeString('es-CL') + '. Próxima consulta en 15 segundos.';
        } catch (error) {
            aviso.textContent = 'No se pudo actualizar. Se conserva el último estado conocido; reintentaremos automáticamente.';
        } finally { clearTimeout(limite); ocupado = false; }
    }
    setInterval(actualizar,15000);
    document.addEventListener('visibilitychange',actualizar);
    actualizar();
})();
