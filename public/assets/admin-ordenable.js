// Listas del admin que se reordenan desde la manija ([data-mover] dentro de cada [data-fila]), con el mouse, el dedo
// o las flechas. Lo usan admin-categorias.js y admin-creaciones.js, que se cargan después.
window.adminOrdenable = (() => {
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

  return { filas, ordenable };
})();
