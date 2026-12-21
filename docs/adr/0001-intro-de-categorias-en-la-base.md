# La Intro de cada Categoría y Subcategoría se guarda en su fila, y se elige desde Contenido del sitio

La dueña del sitio pidió redactar la Intro de cada Categoría o Subcategoría desde «Contenido del sitio» → Catálogo. Las columnas `categorias.intro` y `subcategorias.intro` ya existían (migración 002), se editaban desde la página de cada Categoría y el Catálogo ya las mostraba debajo del título. Decidimos seguir guardándolas ahí y sumar en Contenido del sitio una lista de todas las Categorías y Subcategorías (con cuáles tienen Intro) que lleva a una página propia por Intro, que se guarda sola (`IntrosController`, `Categorias::cambiarIntro`).

## Opciones consideradas

- **Guardarlas en el documento de contenido** (`landing_contenido`, sección `catalogo`), junto a los demás textos del Catálogo. Descartada: el documento identifica cosas por slug y no se entera de los cambios de Categorías (una Subcategoría borrada dejaría una Intro huérfana, una nueva no aparecería); además duplicaría las columnas que ya existen y el Catálogo, que lee la base en cada pedido, pasaría a depender del snapshot de la landing.
- **Editarlas dentro del formulario de Contenido del sitio**, con un selector y un textarea. Descartada: ese formulario es uno solo y «Guardar» publica todo el documento (y lo valida entero); mezclar en él una escritura a otras tablas haría que un error en la Feria impida guardar una Intro, o al revés.

## Consecuencias

- Hay dos lugares para editar la misma Intro: la página de la Categoría (junto con el resto de sus datos) y Contenido del sitio → Catálogo (de a una). Muestran y guardan el mismo valor.
- Guardar una Intro no publica el resto de Contenido del sitio: lo que se haya cambiado ahí sin guardar se pierde al ir a una Intro (la ayuda de la lista lo avisa).
- No hace falta regenerar el snapshot de la landing: la landing no muestra Intros.
