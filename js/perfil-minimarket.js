// Actualizar la vista previa sin guardar cambios en el servidor.
for (const [campo, defecto] of [['nombre', 'Nombre comercial'], ['descripcion', 'Sin descripción'], ['telefono', 'Sin teléfono']]) {
    const entrada = document.getElementById(campo);
    entrada.addEventListener('input', () => {
        document.getElementById('preview-' + campo).textContent = entrada.value.trim() || defecto;
    });
}
const entradaFoto = document.getElementById('imagen');
const foto = document.getElementById('preview-foto');
const vacio = document.getElementById('preview-vacio');
const original = foto.getAttribute('src');
let url = null;
entradaFoto.addEventListener('change', () => {
    if (url) URL.revokeObjectURL(url);
    url = null;
    const archivo = entradaFoto.files[0];
    entradaFoto.setCustomValidity('');
    if (archivo && (!['image/jpeg', 'image/png', 'image/webp'].includes(archivo.type) || archivo.size > 2 * 1024 * 1024)) {
        entradaFoto.setCustomValidity('Selecciona una imagen JPG, PNG o WEBP de hasta 2 MB.');
        entradaFoto.reportValidity();
    } else if (archivo) {
        url = URL.createObjectURL(archivo);
    }
    const fuente = url || original;
    if (fuente) foto.src = fuente;
    else foto.removeAttribute('src');
    foto.hidden = !fuente;
    vacio.hidden = !!fuente;
});
