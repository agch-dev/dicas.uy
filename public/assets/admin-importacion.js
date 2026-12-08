// Vista previa de la Importación (admin/importacion/vista-previa.twig): cada casilla y cada elección de una
// Discrepancia se guarda en el momento en la Importación pendiente (marcar[], desmarcar[], tomar[], mantener[]),
// y se actualizan las seleccionadas. La casilla de arriba elige todas las que deja ver el filtro.
// «Aplicar» espera a que se guarde todo.
(() => {
  const lista = document.querySelector('[data-seleccion]');
  if (!lista) return;
  const todas = document.querySelector('[data-todas]');
  const error = document.querySelector('[data-error-seleccion]');
  const estado = document.querySelector('[data-estado-seleccion]');
  const casillas = () => [...lista.querySelectorAll('input[name="elegidas[]"]')];
  const codigo = (el) => el.closest('[data-codigo]').dataset.codigo;

  const actualizarTodas = () => {
    if (!todas) return;
    const marcadas = casillas().filter((c) => c.checked).length;
    todas.checked = marcadas > 0 && marcadas === casillas().length;
    todas.indeterminate = marcadas > 0 && marcadas < casillas().length;
  };

  const mostrar = ({ seleccionadas }) => {
    document.querySelectorAll('[data-seleccionadas]').forEach((el) => { el.textContent = seleccionadas; });
    document.querySelectorAll('[data-creaciones]').forEach((el) => { el.textContent = seleccionadas === 1 ? 'Creación' : 'Creaciones'; });
    const aplicar = document.querySelector('[data-aplicar]');
    if (aplicar?.hasAttribute('data-cerrada')) aplicar.disabled = seleccionadas === 0;
  };

  // Los pedidos van en fila: así el último que llega es el último que se hizo
  let cola = Promise.resolve();
  const guardar = (campos) => {
    const datos = new URLSearchParams({ _csrf: lista.dataset.csrf });
    for (const [campo, codigos] of Object.entries(campos)) codigos.forEach((c) => datos.append(`${campo}[]`, c));
    cola = cola.then(async () => {
      try {
        const respuesta = await fetch(lista.dataset.seleccion, { method: 'POST', body: datos, headers: { Accept: 'application/json' } });
        const json = await respuesta.json().catch(() => ({}));
        if (!respuesta.ok) throw new Error(json.error ?? 'No se pudo guardar lo que elegiste. Recargá la página y probá de nuevo.');
        mostrar(json);
        error.hidden = true;
        estado.textContent = 'Se guardó.';
      } catch (e) {
        error.textContent = e instanceof TypeError ? 'No se pudo guardar lo que elegiste: revisá la conexión y probá de nuevo.' : e.message;
        error.hidden = false;
      }
    });
  };

  lista.addEventListener('change', (e) => {
    if (e.target.name === 'elegidas[]') {
      guardar({ [e.target.checked ? 'marcar' : 'desmarcar']: [e.target.value] });
      actualizarTodas();
    } else if (e.target.type === 'radio') {
      guardar({ [e.target.value === 'fuente' ? 'tomar' : 'mantener']: [codigo(e.target)] });
    }
  });

  todas?.addEventListener('change', () => {
    const cambian = casillas().filter((c) => c.checked !== todas.checked);
    cambian.forEach((c) => { c.checked = todas.checked; });
    if (cambian.length) guardar({ [todas.checked ? 'marcar' : 'desmarcar']: cambian.map((c) => c.value) });
  });

  document.querySelectorAll('[data-todas-eleccion]').forEach((boton) => boton.addEventListener('click', () => {
    const valor = boton.dataset.todasEleccion;
    const radios = [...lista.querySelectorAll(`input[type="radio"][value="${valor}"]`)];
    radios.forEach((r) => { r.checked = true; });
    if (radios.length) guardar({ [valor === 'fuente' ? 'tomar' : 'mantener']: radios.map(codigo) });
  }));

  // «Aplicar» usa la selección guardada: antes de mandarlo, se espera a que terminen de guardarse las últimas
  // casillas y elecciones. Si alguna no se pudo guardar, no se aplica.
  const aplicar = document.getElementById('aplicar');
  aplicar?.addEventListener('submit', async (e) => {
    e.preventDefault();
    const boton = document.querySelector('[data-aplicar]');
    boton.disabled = true;
    await cola;
    if (error.hidden) aplicar.submit();
    else boton.disabled = false;
  });

  actualizarTodas();
})();
