// Categorías del admin (admin/categorias.twig y admin/categoria.twig): listas que se reordenan desde la manija
// (con el mouse, el dedo o las flechas), «Ordenar» en el celular, Subcategorías que se abren y se agregan,
// y el recorte 5:2 de la imagen. Sin JS la Categoría igual se guarda; lo que no anda es ordenar y recortar.
(() => {
  const filas = (lista) => [...lista.children].filter((el) => el.matches('[data-fila]'));

  // Reordenar: se arrastra con pointer events (no drag and drop, que no anda con el dedo)
  const ordenable = (lista, alCambiar) => {
    let arrastrada = null;

    lista.addEventListener('pointerdown', (e) => {
      const agarre = e.target.closest('[data-mover]');
      if (!agarre || e.button !== 0) return;
      e.preventDefault();
      arrastrada = agarre.closest('[data-fila]');
      arrastrada.classList.add('arrastrando');
      agarre.setPointerCapture(e.pointerId);
      agarre.focus();
    });

    lista.addEventListener('pointermove', (e) => {
      if (!arrastrada) return;
      const otras = filas(lista).filter((fila) => fila !== arrastrada);
      const antesDe = otras.find((fila) => {
        const { top, height } = fila.getBoundingClientRect();
        return e.clientY < top + height / 2;
      });
      if (antesDe !== arrastrada.nextElementSibling) lista.insertBefore(arrastrada, antesDe ?? null);
    });

    const soltar = () => {
      if (!arrastrada) return;
      arrastrada.classList.remove('arrastrando');
      arrastrada = null;
      alCambiar();
    };
    lista.addEventListener('pointerup', soltar);
    lista.addEventListener('pointercancel', soltar);

    lista.addEventListener('keydown', (e) => {
      const agarre = e.target.closest('[data-mover]');
      if (!agarre || !['ArrowUp', 'ArrowDown'].includes(e.key)) return;
      e.preventDefault();
      const fila = agarre.closest('[data-fila]');
      const hermanas = filas(lista);
      const i = hermanas.indexOf(fila);
      if (e.key === 'ArrowUp' && i > 0) lista.insertBefore(fila, hermanas[i - 1]);
      else if (e.key === 'ArrowDown' && i < hermanas.length - 1) lista.insertBefore(fila, hermanas[i + 1].nextSibling);
      else return;
      agarre.focus();
      alCambiar();
    });
  };

  // «Ordenar» (celular): muestra las manijas, así no se arrastra sin querer al hacer scroll
  document.querySelectorAll('[data-ordenar]').forEach((boton) => {
    const lista = document.getElementById(boton.dataset.ordenar);
    boton.hidden = false;
    boton.addEventListener('click', () => {
      const ordenando = lista.classList.toggle('ordenando');
      boton.setAttribute('aria-pressed', String(ordenando));
      boton.textContent = ordenando ? 'Listo' : 'Ordenar';
    });
  });

  // Listado: el orden se guarda solo, un momento después de soltar
  const orden = document.getElementById('orden');
  if (orden) {
    const estado = orden.querySelector('[data-estado-orden]');
    let espera;
    const guardar = async () => {
      try {
        const respuesta = await fetch(orden.action, { method: 'POST', body: new FormData(orden) });
        if (!respuesta.ok) throw new Error(respuesta.status);
        // 202: se guardó, pero no se pudo actualizar el sitio
        if (respuesta.status === 202) {
          const mensaje = document.createElement('div');
          mensaje.className = 'mensaje error';
          mensaje.setAttribute('role', 'alert');
          mensaje.append(Object.assign(document.createElement('p'), { textContent: await respuesta.text() }));
          document.querySelector('.mensajes').replaceChildren(mensaje);
          return;
        }
        estado.textContent = 'Se guardó el orden.';
      } catch {
        document.querySelector('.mensajes').innerHTML = '<div class="mensaje error" role="alert"><p>No se pudo guardar el orden. Recargá la página y probá de nuevo.</p></div>';
      }
    };
    ordenable(document.getElementById('lista-categorias'), () => {
      clearTimeout(espera);
      espera = setTimeout(guardar, 400);
    });
  }

  const form = document.getElementById('categoria');
  if (!form) return;

  // Subcategorías: el orden es el de la página; se guarda con Guardar
  const subcategorias = document.getElementById('lista-subcategorias');
  ordenable(subcategorias, () => {});

  const abrir = (fila, abierta) => {
    fila.classList.toggle('abierta', abierta);
    fila.querySelector('[data-abrir]').setAttribute('aria-expanded', String(abierta));
  };

  let nuevas = 0;
  form.addEventListener('click', (e) => {
    const abridor = e.target.closest('[data-abrir]');
    if (abridor) {
      abrir(abridor.closest('[data-fila]'), !abridor.closest('[data-fila]').classList.contains('abierta'));
      return;
    }
    // «Listo» de la hoja, o un toque en el velo (el ::after de la fila abierta)
    const cerrar = e.target.closest('[data-cerrar]');
    if (cerrar || e.target.matches('.fila-sub.abierta')) {
      abrir((cerrar ?? e.target).closest('[data-fila]'), false);
      return;
    }
    const agregar = e.target.closest('[data-agregar]');
    if (agregar) {
      const html = document.getElementById('plantilla-subcategoria').innerHTML.replaceAll('__i__', `n${++nuevas}`);
      subcategorias.insertAdjacentHTML('beforeend', html);
      subcategorias.lastElementChild.querySelector('input[type="text"]').focus();
    }
  });

  // El nombre que se escribe se ve en la fila y en la hoja
  form.addEventListener('input', (e) => {
    const nombre = e.target.closest('.fila-sub-edicion input[name$="[nombre]"]');
    if (nombre) {
      nombre.closest('[data-fila]').querySelectorAll('[data-nombre-sub]').forEach((el) => {
        el.textContent = nombre.value.trim() || 'Subcategoría nueva';
      });
    }
  });

  // Imagen (celular): pantalla aparte
  const panel = document.getElementById('imagen');
  form.querySelectorAll('[data-abrir-imagen]').forEach((a) => a.addEventListener('click', (e) => {
    e.preventDefault();
    panel.classList.add('abierta');
    panel.scrollTop = 0;
  }));
  form.querySelectorAll('[data-cerrar-imagen]').forEach((a) => a.addEventListener('click', (e) => {
    e.preventDefault();
    panel.classList.remove('abierta');
    if (location.hash === '#imagen') history.replaceState(null, '', location.pathname + location.search);
  }));

  // Recorte 5:2: el recuadro ocupa todo lo que puede y se mueve; se manda como fracción de la imagen
  const PROPORCION = 5 / 2;
  const recorte = form.querySelector('[data-recorte]');
  const imagen = form.querySelector('[data-recorte-imagen]');
  const recuadro = form.querySelector('[data-recorte-recuadro]');
  const campos = { x: form.querySelector('[data-recorte-x]'), y: form.querySelector('[data-recorte-y]'), ancho: form.querySelector('[data-recorte-ancho]') };
  const vistaPrevia = form.querySelector('.vista-previa');
  const avisoAncho = form.querySelector('[data-aviso-ancho]');
  const recomendado = Number(form.querySelector('[data-ancho-recomendado]').dataset.anchoRecomendado);
  let caja = null; // { x, y, ancho } en fracciones de la imagen

  const dibujar = () => {
    const ancho = imagen.clientWidth;
    const alto = imagen.clientHeight;
    const w = caja.ancho * ancho;
    const h = w / PROPORCION;
    Object.assign(recuadro.style, { left: `${caja.x * ancho}px`, top: `${caja.y * alto}px`, width: `${w}px`, height: `${h}px` });
    campos.x.value = caja.x.toFixed(5);
    campos.y.value = caja.y.toFixed(5);
    campos.ancho.value = caja.ancho.toFixed(5);

    // Así se ve: la imagen escalada para que el recuadro llene el 5:2
    const libreX = 1 - caja.ancho;
    const libreY = 1 - (h / alto);
    const vista = vistaPrevia.querySelector('[data-recorte-vista]');
    Object.assign(vista.style, {
      backgroundSize: `${100 / caja.ancho}% auto`,
      backgroundPosition: `${libreX > 0 ? (caja.x / libreX) * 100 : 0}% ${libreY > 0.0001 ? (caja.y / libreY) * 100 : 0}%`,
    });
  };

  form.querySelector('input[name="imagen"]').addEventListener('change', (e) => {
    const archivo = e.target.files[0];
    if (!archivo) return;
    const url = URL.createObjectURL(archivo);
    imagen.onload = () => {
      const { naturalWidth: ancho, naturalHeight: alto } = imagen;
      const w = Math.min(ancho, alto * PROPORCION);
      caja = { ancho: w / ancho, x: (ancho - w) / 2 / ancho, y: (alto - w / PROPORCION) / 2 / alto };
      recorte.hidden = false;
      form.querySelectorAll('[data-recorte-ayuda]').forEach((el) => { el.hidden = false; });
      vistaPrevia.innerHTML = `<div data-recorte-vista style="background-image: url('${url}')"></div>`;
      form.querySelectorAll('[data-vista-previa], [data-vista-previa-vacia]').forEach((el) => {
        if (vistaPrevia.contains(el)) return;
        el.outerHTML = `<span class="${el.className}" data-vista-previa style="background: url('${url}') center / cover"></span>`;
      });
      avisoAncho.hidden = ancho >= recomendado;
      avisoAncho.textContent = `La imagen tiene ${ancho} px de ancho: se va a ver mejor con ${recomendado} o más.`;
      form.querySelector('[data-imagen-nueva]').value = '';
      const quitar = form.querySelector('[data-quitar-imagen]');
      if (quitar) quitar.checked = false;
      dibujar();
    };
    imagen.src = url;
  });

  let agarre = null;
  recuadro.addEventListener('pointerdown', (e) => {
    e.preventDefault();
    recuadro.setPointerCapture(e.pointerId);
    agarre = { x: e.clientX, y: e.clientY, caja: { ...caja } };
  });
  recuadro.addEventListener('pointermove', (e) => {
    if (!agarre) return;
    const altoCaja = (caja.ancho * imagen.clientWidth) / PROPORCION / imagen.clientHeight;
    caja.x = Math.min(Math.max(agarre.caja.x + (e.clientX - agarre.x) / imagen.clientWidth, 0), 1 - caja.ancho);
    caja.y = Math.min(Math.max(agarre.caja.y + (e.clientY - agarre.y) / imagen.clientHeight, 0), 1 - altoCaja);
    dibujar();
  });
  const soltarRecuadro = () => { agarre = null; };
  recuadro.addEventListener('pointerup', soltarRecuadro);
  recuadro.addEventListener('pointercancel', soltarRecuadro);
  window.addEventListener('resize', () => { if (caja) dibujar(); });
})();
