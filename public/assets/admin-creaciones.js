// Una Creación del admin (admin/creacion.twig): la Clasificación se reordena desde la manija (admin-ordenable.js),
// se quita con la cruz y se agrega con el selector; «Destacada en …» sigue a la Clasificación principal, y el aviso
// del Código se resalta si se cambia. Todo se guarda con Guardar. Sin JS, el selector agrega igual un lugar al final.
(() => {
  const form = document.getElementById('creacion');
  if (!form) return;
  const { filas, ordenable } = window.adminOrdenable;

  const lista = document.getElementById('lista-clasificacion');
  const agregar = form.querySelector('[data-agregar-clasificacion]');
  const principal = form.querySelector('[data-principal]');
  const sinPrincipal = principal.textContent;
  // «Accesorios › Collares» → «Collares»: lo que dice «Destacada en …»
  const corto = (texto) => texto.split(' › ').pop();

  const numerar = () => {
    filas(lista).forEach((fila, i) => { fila.querySelector('[data-numero]').textContent = i + 1; });
    const primera = filas(lista)[0];
    principal.textContent = primera ? corto(primera.querySelector('[data-texto]').textContent) : sinPrincipal;
    // Un lugar que ya está no se puede volver a elegir
    const elegidos = new Set(filas(lista).map((fila) => fila.querySelector('input').value));
    [...agregar.options].forEach((opcion) => { opcion.disabled = opcion.value !== '' && elegidos.has(opcion.value); });
  };

  ordenable(lista, numerar);

  lista.addEventListener('click', (e) => {
    const quitar = e.target.closest('[data-quitar]');
    if (!quitar) return;
    const fila = quitar.closest('[data-fila]');
    const siguiente = fila.nextElementSibling?.querySelector('[data-mover]');
    fila.remove();
    (siguiente ?? agregar).focus();
    numerar();
  });

  agregar.addEventListener('change', () => {
    const opcion = agregar.selectedOptions[0];
    if (!opcion.value) return;
    const fila = document.getElementById('plantilla-clasificacion').content.firstElementChild.cloneNode(true);
    fila.querySelector('input').value = opcion.value;
    fila.querySelector('[data-texto]').textContent = opcion.textContent;
    fila.querySelector('[data-quitar]').setAttribute('aria-label', `Quitar ${opcion.textContent}`);
    lista.append(fila);
    agregar.value = '';
    numerar();
  });

  // El Código cambiado respecto del guardado (no del que volvió en un formulario con errores): las próximas
  // Importaciones lo van a buscar con el nuevo. Una Creación nueva no tiene Código guardado.
  const codigo = form.querySelector('input[name="codigo"]');
  const aviso = form.querySelector('[data-aviso-codigo]');
  const guardado = aviso.dataset.avisoCodigo;
  const marcar = () => {
    const cambiado = guardado !== '' && codigo.value.trim() !== guardado;
    aviso.classList.toggle('campo-aviso', cambiado);
    aviso.classList.toggle('campo-ayuda', !cambiado);
  };
  codigo.addEventListener('input', marcar);
  marcar();

  numerar();
})();
