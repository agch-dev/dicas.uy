// Listas del admin que se reordenan desde la manija ([data-mover] dentro de cada [data-fila]), con el mouse, el dedo
// o las flechas. Lo usan admin-categorias.js, admin-creaciones.js y admin-medios.js, que se cargan después.
// Opciones: `grilla` (las filas van una al lado de la otra y bajan de renglón: cuenta también la posición
// horizontal, y las flechas a los costados mueven igual) y `apretar` (con el dedo, cuántos ms hay que mantener
// apretado antes de arrastrar: así la manija puede ocupar toda la fila sin trabar el scroll).
window.adminOrdenable = (() => {
  const filas = (lista) => [...lista.children].filter((el) => el.matches('[data-fila]'));

  // Reordenar: se arrastra con pointer events (no drag and drop, que no anda con el dedo)
  const ordenable = (lista, alCambiar, { grilla = false, apretar = 0 } = {}) => {
    let arrastrada = null;
    let espera = null;
    let inicio = null;

    // Si el puntero está antes de la fila: más arriba o, en la grilla, en su renglón y a la izquierda de su mitad
    const antesDe = (fila, e) => {
      const { top, bottom, left, width, height } = fila.getBoundingClientRect();
      if (!grilla) return e.clientY < top + height / 2;
      return e.clientY < top || (e.clientY < bottom && e.clientX < left + width / 2);
    };

    const empezar = (agarre, pointerId) => {
      arrastrada = agarre.closest('[data-fila]');
      arrastrada.classList.add('arrastrando');
      try { agarre.setPointerCapture(pointerId); } catch { /* el dedo ya se levantó */ }
      agarre.focus({ preventScroll: true });
    };

    const cancelarEspera = () => {
      clearTimeout(espera);
      espera = null;
    };

    lista.addEventListener('pointerdown', (e) => {
      const agarre = e.target.closest('[data-mover]');
      if (!agarre || e.button !== 0) return;
      if (e.pointerType === 'touch' && apretar) {
        inicio = { x: e.clientX, y: e.clientY };
        espera = setTimeout(() => {
          espera = null;
          navigator.vibrate?.(10);
          empezar(agarre, e.pointerId);
        }, apretar);
        return;
      }
      e.preventDefault();
      empezar(agarre, e.pointerId);
    });

    // Mientras se arrastra con el dedo, la página no se desplaza
    lista.addEventListener('touchmove', (e) => { if (arrastrada) e.preventDefault(); }, { passive: false });
    lista.addEventListener('contextmenu', (e) => { if (espera || arrastrada) e.preventDefault(); });

    lista.addEventListener('pointermove', (e) => {
      // Se movió antes de tiempo: es un scroll, no un arrastre
      if (espera && Math.hypot(e.clientX - inicio.x, e.clientY - inicio.y) > 8) cancelarEspera();
      if (!arrastrada) return;
      const otras = filas(lista).filter((fila) => fila !== arrastrada);
      const siguiente = otras.find((fila) => antesDe(fila, e));
      if (siguiente !== arrastrada.nextElementSibling) lista.insertBefore(arrastrada, siguiente ?? null);
    });

    const soltar = () => {
      cancelarEspera();
      if (!arrastrada) return;
      arrastrada.classList.remove('arrastrando');
      arrastrada = null;
      alCambiar();
    };
    lista.addEventListener('pointerup', soltar);
    lista.addEventListener('pointercancel', soltar);

    const atras = grilla ? ['ArrowUp', 'ArrowLeft'] : ['ArrowUp'];
    const adelante = grilla ? ['ArrowDown', 'ArrowRight'] : ['ArrowDown'];
    lista.addEventListener('keydown', (e) => {
      const agarre = e.target.closest('[data-mover]');
      if (!agarre || ![...atras, ...adelante].includes(e.key)) return;
      e.preventDefault();
      const fila = agarre.closest('[data-fila]');
      const hermanas = filas(lista);
      const i = hermanas.indexOf(fila);
      if (atras.includes(e.key) && i > 0) lista.insertBefore(fila, hermanas[i - 1]);
      else if (adelante.includes(e.key) && i < hermanas.length - 1) lista.insertBefore(fila, hermanas[i + 1].nextSibling);
      else return;
      agarre.focus();
      alCambiar();
    });
  };

  return { filas, ordenable };
})();
