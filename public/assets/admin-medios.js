// Las fotos y los Reels de una Creación (admin/creacion/medios.twig): las fotos y los Reels se ordenan por separado
// arrastrando la miniatura (con el dedo, después de mantenerla apretada), se borran con el tacho y las fotos nuevas se
// procesan en el servidor apenas se eligen. Nada cambia hasta guardar (Guardar en la edición, Listo en el celular):
// el número de orden y la Portada siguen al orden de la página.
(() => {
  const contenedor = document.querySelector('[data-medios]');
  if (!contenedor) return;
  const form = contenedor.closest('form');
  const { filas, ordenable } = window.adminOrdenable;

  const fotos = contenedor.querySelector('[data-fotos]');
  const reels = contenedor.querySelector('[data-reels]');
  const subir = contenedor.querySelector('[data-subir]');
  const error = form.querySelector('[data-error-medios]');

  const mostrarError = (texto) => {
    error.textContent = texto;
    error.hidden = !texto;
  };

  const numerar = () => {
    [...filas(fotos), ...filas(reels)].forEach((fila, i) => { fila.querySelector('[data-numero]').textContent = i + 1; });
    filas(fotos).forEach((fila, i) => { fila.querySelector('.etiqueta-medio.portada').hidden = i !== 0; });
  };

  ordenable(fotos, numerar, { grilla: true, apretar: 350 });
  ordenable(reels, numerar, { grilla: true, apretar: 350 });

  contenedor.addEventListener('click', (e) => {
    const borrar = e.target.closest('[data-quitar]');
    if (!borrar) return;
    const fila = borrar.closest('[data-fila]');
    const siguiente = fila.nextElementSibling?.querySelector('[data-mover]');
    fila.remove();
    (siguiente ?? subir).focus();
    numerar();
  });

  // Cada foto elegida aparece al final de las fotos mientras se sube; si falla, se va y se dice por qué
  const subirFoto = async (archivo, fila) => {
    const datos = new FormData();
    datos.append('_csrf', form.querySelector('input[name="_csrf"]').value);
    datos.append('foto', archivo);
    try {
      const respuesta = await fetch(contenedor.dataset.subirUrl, { method: 'POST', body: datos });
      const texto = await respuesta.text();
      let json = null;
      try { json = JSON.parse(texto); } catch { /* el servidor respondió texto (p. ej. la sesión expiró) */ }
      if (!respuesta.ok || !json?.archivo) throw new Error(json?.error ?? (texto || 'No se pudo subir la foto.'));
      fila.querySelector('input').value = json.archivo;
      const img = fila.querySelector('img');
      img.src = json.miniatura;
      img.hidden = false;
      fila.querySelector('input').disabled = false;
      fila.classList.remove('subiendo');
    } catch (e) {
      fila.remove();
      mostrarError(`«${archivo.name}»: ${e.message}`);
    }
    numerar();
  };

  subir.addEventListener('change', async () => {
    mostrarError('');
    const plantilla = contenedor.querySelector('[data-plantilla-foto]').content.firstElementChild;
    const pendientes = [...subir.files].map((archivo) => {
      const fila = plantilla.cloneNode(true);
      fila.classList.add('subiendo');
      fila.querySelector('input').disabled = true;
      fotos.append(fila);
      return [archivo, fila];
    });
    subir.value = '';
    numerar();
    // De a una: el servidor procesa cada foto en memoria
    for (const [archivo, fila] of pendientes) await subirFoto(archivo, fila);
  });

  form.addEventListener('submit', (e) => {
    if (!contenedor.querySelector('.subiendo')) return;
    e.preventDefault();
    mostrarError('Esperá a que terminen de subir las fotos.');
  });
})();
