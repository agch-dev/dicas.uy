// Listas del admin que se reordenan desde la manija ([data-mover] dentro de cada [data-fila]), con el mouse, el dedo
// o las flechas. Lo usan admin-categorias.js, admin-creaciones.js y admin-medios.js, que se cargan después.
// Opciones: `grilla` (las filas van una al lado de la otra y bajan de renglón: cuenta también la posición
// horizontal, y las flechas a los costados mueven igual) y `apretar` (con el dedo, cuántos ms hay que mantener
// apretado antes de arrastrar: así la manija puede ocupar toda la fila sin trabar el scroll).
window.adminOrdenable = (() => {
  const filas = (lista) => [...lista.children].filter((el) => el.matches('[data-fila]'));

  const DURACION = 180;
  const sinMovimiento = window.matchMedia('(prefers-reduced-motion: reduce)');
  const animaciones = new WeakMap();

  // Lleva la fila a su lugar desde donde se la veía (dx, dy: a cuánto estaba)
  const deslizar = (fila, dx, dy, alTerminar) => {
    animaciones.get(fila)?.cancel();
    if (sinMovimiento.matches || (!dx && !dy)) {
      alTerminar?.();
      return;
    }
    const animacion = fila.animate([{ transform: `translate(${dx}px, ${dy}px)` }, { transform: 'none' }], { duration: DURACION, easing: 'ease-out' });
    if (alTerminar) animacion.onfinish = animacion.oncancel = alTerminar;
    animaciones.set(fila, animacion);
  };

  // Mueve la fila en la lista y desliza las que le hacen lugar (`quieta`: la que se arrastra, que sigue al puntero)
  const mover = (lista, fila, siguiente, quieta = null) => {
    const movidas = filas(lista).filter((otra) => otra !== quieta);
    const antes = movidas.map((otra) => otra.getBoundingClientRect());
    movidas.forEach((otra) => animaciones.get(otra)?.cancel());
    lista.insertBefore(fila, siguiente);
    const despues = movidas.map((otra) => otra.getBoundingClientRect());
    movidas.forEach((otra, i) => deslizar(otra, antes[i].left - despues[i].left, antes[i].top - despues[i].top));
  };

  // Reordenar: se arrastra con pointer events (no drag and drop, que no anda con el dedo)
  const ordenable = (lista, alCambiar, { grilla = false, apretar = 0 } = {}) => {
    let arrastrada = null;
    let puntero = null;
    let agarrada = null; // de dónde se agarró la fila: del puntero a su esquina
    let corrida = { x: 0, y: 0 }; // a cuánto de su lugar en la lista se ve la fila
    let espera = null;
    let inicio = null;

    // El puntero en las coordenadas de offsetLeft y offsetTop, que no cuentan las animaciones en curso. Se miden desde
    // el offsetParent de las filas y no desde la lista, que en los medios no tiene caja (display: contents)
    const enLista = (e) => {
      const marco = arrastrada.offsetParent;
      const { left, top } = marco.getBoundingClientRect();
      return { x: e.clientX - left - marco.clientLeft + marco.scrollLeft, y: e.clientY - top - marco.clientTop + marco.scrollTop };
    };

    // Si la arrastrada va antes de la otra fila. En la grilla decide el puntero: más arriba, o en su renglón y a la
    // izquierda de su mitad. En una lista, el borde de la arrastrada que se acerca a la otra: si pasó su mitad.
    const antesDe = (otra, { x, y }) => {
      const { offsetTop: top, offsetLeft: left, offsetWidth: width, offsetHeight: height } = otra;
      if (grilla) return y < top || (y < top + height && x < left + width / 2);
      const arriba = y - agarrada.y;
      const mitad = top + height / 2;
      const vieneAntes = otra.compareDocumentPosition(arrastrada) & Node.DOCUMENT_POSITION_FOLLOWING;
      return vieneAntes ? arriba < mitad : arriba + arrastrada.offsetHeight <= mitad;
    };

    const empezar = (agarre, e) => {
      // Captura la lista y no la manija: mover la fila en el DOM suelta la captura de lo que tiene adentro,
      // y al soltar afuera de la lista la fila quedaba agarrada
      try { lista.setPointerCapture(e.pointerId); } catch { return; /* el dedo ya se levantó */ }
      puntero = e.pointerId;
      arrastrada = agarre.closest('[data-fila]');
      animaciones.get(arrastrada)?.cancel();
      const { x, y } = enLista(e);
      agarrada = { x: x - arrastrada.offsetLeft, y: y - arrastrada.offsetTop };
      corrida = { x: 0, y: 0 };
      arrastrada.classList.add('arrastrando');
      agarre.focus({ preventScroll: true });
    };

    // La fila sigue al puntero; en una lista, solo para arriba y para abajo y sin salirse
    const seguir = ({ x, y }) => {
      corrida = { x: grilla ? x - agarrada.x - arrastrada.offsetLeft : 0, y: y - agarrada.y - arrastrada.offsetTop };
      if (!grilla) {
        const todas = filas(lista);
        const ultima = todas.at(-1);
        const arriba = todas[0].offsetTop - arrastrada.offsetTop;
        const abajo = ultima.offsetTop + ultima.offsetHeight - arrastrada.offsetHeight - arrastrada.offsetTop;
        corrida.y = Math.min(Math.max(corrida.y, arriba), abajo);
      }
      arrastrada.style.transform = `translate(${corrida.x}px, ${corrida.y}px)`;
    };

    const cancelarEspera = () => {
      clearTimeout(espera);
      espera = null;
    };

    lista.addEventListener('pointerdown', (e) => {
      const agarre = e.target.closest('[data-mover]');
      if (!agarre || e.button !== 0 || arrastrada) return;
      if (e.pointerType === 'touch' && apretar) {
        inicio = { x: e.clientX, y: e.clientY };
        espera = setTimeout(() => {
          espera = null;
          navigator.vibrate?.(10);
          empezar(agarre, e);
        }, apretar);
        return;
      }
      e.preventDefault();
      empezar(agarre, e);
    });

    // Mientras se arrastra con el dedo, la página no se desplaza
    lista.addEventListener('touchmove', (e) => { if (arrastrada) e.preventDefault(); }, { passive: false });
    lista.addEventListener('contextmenu', (e) => { if (espera || arrastrada) e.preventDefault(); });

    lista.addEventListener('pointermove', (e) => {
      // Se movió antes de tiempo: es un scroll, no un arrastre
      if (espera && Math.hypot(e.clientX - inicio.x, e.clientY - inicio.y) > 8) cancelarEspera();
      if (!arrastrada || e.pointerId !== puntero) return;
      const donde = enLista(e);
      const otras = filas(lista).filter((fila) => fila !== arrastrada);
      const siguiente = otras.find((fila) => antesDe(fila, donde)) ?? null;
      if (siguiente !== arrastrada.nextElementSibling) mover(lista, arrastrada, siguiente, arrastrada);
      seguir(donde);
    });

    const soltar = (e) => {
      cancelarEspera();
      if (!arrastrada || e.pointerId !== puntero) return;
      const fila = arrastrada;
      arrastrada = null;
      fila.style.transform = '';
      // Sigue por encima de las demás hasta llegar a su lugar, salvo que la vuelvan a agarrar antes
      deslizar(fila, corrida.x, corrida.y, () => { if (fila !== arrastrada) fila.classList.remove('arrastrando'); });
      fila.querySelector('[data-mover]').focus({ preventScroll: true }); // al moverla en el DOM pierde el foco
      alCambiar();
    };
    lista.addEventListener('pointerup', soltar);
    lista.addEventListener('pointercancel', soltar);
    lista.addEventListener('lostpointercapture', soltar);

    const atras = grilla ? ['ArrowUp', 'ArrowLeft'] : ['ArrowUp'];
    const adelante = grilla ? ['ArrowDown', 'ArrowRight'] : ['ArrowDown'];
    lista.addEventListener('keydown', (e) => {
      const agarre = e.target.closest('[data-mover]');
      if (!agarre || ![...atras, ...adelante].includes(e.key)) return;
      e.preventDefault();
      const fila = agarre.closest('[data-fila]');
      const hermanas = filas(lista);
      const i = hermanas.indexOf(fila);
      if (atras.includes(e.key) && i > 0) mover(lista, fila, hermanas[i - 1]);
      else if (adelante.includes(e.key) && i < hermanas.length - 1) mover(lista, fila, hermanas[i + 1].nextSibling);
      else return;
      agarre.focus();
      alCambiar();
    });
  };

  return { filas, ordenable };
})();
