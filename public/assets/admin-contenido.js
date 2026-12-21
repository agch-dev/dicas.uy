// Contenido del sitio (admin/contenido.twig): listas que se agregan, quitan y reordenan, selector de ícono,
// miniatura de la imagen elegida, vista previa de las plantillas de WhatsApp e índice de secciones. Sin JS el formulario igual guarda lo que muestra.
(() => {
  const form = document.getElementById('contenido');
  let nuevas = 0;

  const filas = (lista) => [...lista.children].filter((el) => el.matches('[data-fila]'));

  // Los errores de una fila van justo después de ella: se mueven y se quitan con la fila
  const conSusErrores = (fila) => {
    const nodos = [fila];
    for (let el = fila.nextElementSibling; el?.matches('.campo-error'); el = el.nextElementSibling) nodos.push(el);
    return nodos;
  };

  const actualizar = (lista) => {
    const maximo = Number(lista.dataset.maximo || Infinity);
    lista.querySelector(':scope > [data-agregar]').hidden = filas(lista).length >= maximo;
  };

  document.querySelectorAll('[data-lista]').forEach((lista) => {
    if (lista.querySelector(':scope > [data-agregar]')) actualizar(lista);
  });

  form.addEventListener('click', (e) => {
    const agregar = e.target.closest('[data-agregar]');
    if (agregar) {
      const lista = agregar.closest('[data-lista]');
      // Una clave que no choque con las de las filas existentes: el servidor respeta el orden, no la clave
      const html = lista.querySelector(':scope > template').innerHTML.replaceAll('__i__', `n${++nuevas}`);
      agregar.insertAdjacentHTML('beforebegin', html);
      const fila = agregar.previousElementSibling;
      (fila.querySelector('select[name$="[categoria]"]') ?? fila.querySelector('input'))?.focus();
      actualizar(lista);
      return;
    }

    const quitar = e.target.closest('[data-quitar]');
    if (quitar) {
      const fila = quitar.closest('[data-fila]');
      const lista = fila.closest('[data-lista]');
      conSusErrores(fila).forEach((el) => el.remove());
      if (lista.querySelector(':scope > [data-agregar]')) actualizar(lista);
    }
  });

  // Reordenar: arrastrando desde el agarre, o con las flechas cuando el agarre tiene el foco
  const mover = (fila, antesDe) => {
    const nodos = conSusErrores(fila);
    nodos.forEach((el) => fila.parentElement.insertBefore(el, antesDe));
  };

  form.addEventListener('keydown', (e) => {
    const agarre = e.target.closest('[data-mover]');
    if (!agarre || !['ArrowUp', 'ArrowDown'].includes(e.key)) return;
    e.preventDefault();
    const fila = agarre.closest('[data-fila]');
    const hermanas = filas(fila.parentElement);
    const i = hermanas.indexOf(fila);
    if (e.key === 'ArrowUp' && i > 0) mover(fila, hermanas[i - 1]);
    if (e.key === 'ArrowDown' && i < hermanas.length - 1) mover(fila, conSusErrores(hermanas[i + 1]).at(-1).nextSibling);
    agarre.focus();
  });

  let arrastrada = null;
  form.addEventListener('pointerdown', (e) => {
    const agarre = e.target.closest('[data-mover]');
    if (agarre) agarre.closest('[data-fila]').draggable = true;
  });
  form.addEventListener('dragstart', (e) => {
    arrastrada = e.target.closest('[data-fila]');
    e.dataTransfer.effectAllowed = 'move';
  });
  form.addEventListener('dragover', (e) => {
    const sobre = e.target.closest('[data-fila]');
    if (!arrastrada || !sobre || sobre === arrastrada || sobre.parentElement !== arrastrada.parentElement) return;
    e.preventDefault();
    const { top, height } = sobre.getBoundingClientRect();
    mover(arrastrada, e.clientY < top + height / 2 ? sobre : conSusErrores(sobre).at(-1).nextSibling);
  });
  // Solo la fila que se agarró es arrastrable, y solo mientras: así se puede seleccionar texto en sus campos
  const soltar = () => {
    form.querySelectorAll('[data-fila][draggable="true"]').forEach((fila) => { fila.draggable = false; });
    arrastrada = null;
  };
  form.addEventListener('dragend', soltar);
  form.addEventListener('pointerup', soltar);

  // Selector de ícono: se ve el elegido
  form.addEventListener('change', (e) => {
    const select = e.target.closest('.selector-icono select');
    if (select) {
      select.parentElement.querySelectorAll('[data-icono]').forEach((el) => { el.hidden = el.dataset.icono !== select.value; });
      return;
    }

    // Tarjeta de Creaciones: la miniatura es la imagen de la Categoría elegida, o «Sin imagen»
    const categoria = e.target.closest('[data-fila] select[name$="[categoria]"]');
    if (categoria) {
      const imagen = categoria.selectedOptions[0]?.dataset.imagen ?? '';
      const [img, sinImagen] = categoria.closest('[data-fila]').querySelector('[data-miniatura-categoria]').children;
      img.src = imagen;
      img.hidden = imagen === '';
      sinImagen.hidden = imagen !== '';
      return;
    }

    // Imagen: la miniatura muestra la elegida antes de guardar
    const archivo = e.target.closest('.campo-imagen input[type="file"]');
    if (archivo?.files[0]) {
      archivo.closest('.campo-imagen').querySelector('.miniatura').innerHTML = `<img src="${URL.createObjectURL(archivo.files[0])}" alt="">`;
    }
  });

  // Un día de la Feria: un campo de fecha u hora vacío se atenúa (Safari muestra hoy aunque esté vacío)
  ['input', 'change'].forEach((tipo) => form.addEventListener(tipo, (e) => {
    const dato = e.target.closest('.chip-dia input');
    if (dato) dato.classList.toggle('vacio', dato.value === '');
  }));

  // Modo: sin Feria, la tarjeta Feria avisa que no hace falta completarla
  form.addEventListener('change', (e) => {
    if (e.target.name !== 'modo') return;
    document.querySelector('[data-solo-sin-feria]').hidden = e.target.value !== 'sin feria';
  });

  // Plantillas de WhatsApp: la vista previa con la Creación de ejemplo, de una pasada como TextosDelCatalogo::mensaje
  form.addEventListener('input', (e) => {
    const plantilla = e.target.closest('[data-plantilla] textarea');
    if (!plantilla) return;
    const { ejemplo, marcadores } = plantilla.closest('[data-ejemplo]').dataset;
    const valores = JSON.parse(ejemplo);
    // Los marcadores vienen de TextosDelCatalogo::MARCADORES; uno que no existe queda tal cual
    const patron = new RegExp(`\\{(${JSON.parse(marcadores).join('|')})\\}`, 'g');
    plantilla.closest('[data-plantilla]').querySelector('output').value = plantilla.value.replace(patron, (_, marcador) => valores[marcador]);
  });

  // Índice: un click abre la tarjeta. La sección marcada es la última tarjeta que se abrió (no se usa el evento
  // toggle porque también llega al cargar, por las que ya vienen abiertas, y pisaría la marca del servidor)
  const items = document.querySelectorAll('.indice-item');
  const marcar = (id) => items.forEach((item) => {
    if (item.hash === `#${id}`) item.setAttribute('aria-current', 'true');
    else item.removeAttribute('aria-current');
  });
  items.forEach((item) => item.addEventListener('click', () => {
    document.querySelector(item.hash).open = true;
    marcar(item.hash.slice(1));
  }));
  document.querySelectorAll('.tarjeta-plegable > summary').forEach((resumen) => resumen.addEventListener('click', () => {
    if (!resumen.parentElement.open) marcar(resumen.parentElement.id);
  }));

  // Al llegar a algo de una tarjeta (#intros, como después de guardar una intro), la tarjeta se abre
  const destino = location.hash && document.getElementById(decodeURIComponent(location.hash.slice(1)));
  const tarjeta = destino?.closest('.tarjeta-plegable');
  if (tarjeta) {
    tarjeta.open = true;
    marcar(tarjeta.id);
    // Después de la carga: el navegador ya saltó al #hash cuando la tarjeta estaba cerrada
    window.addEventListener('load', () => destino.scrollIntoView(), { once: true });
  }
})();
