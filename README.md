# Galería (POC)

Catálogo con admin. PHP 8.4 (Slim 4 + Twig), MariaDB, Tailwind v4 y Alpine.js. Se publica por FTP con GitHub Actions en cada push a `main`.

## Desarrollo local

```sh
cp app/config.example.php app/config.php
docker compose up -d
docker compose exec php composer install
docker compose exec php php app/bin/migrate.php
```

- Landing: http://localhost:8080/ (con sesión de admin, `/?modo=feria` y `/?modo=sin-feria` muestran cada versión)
- Catálogo: http://localhost:8080/catalogo
- Admin: http://localhost:8080/admin (clave `admin`)
- MariaDB desde tu máquina: `localhost:3307`, usuario/clave `galeria`/`galeria`
- El CSS se regenera solo al editar templates (contenedor `tailwind`).
- Si el contenedor `php` es anterior a la extensión `zip` (la usa el lector de `catalogo.ods`), reconstruirlo una vez: `docker compose up -d --build php`.

## Tests

```sh
docker compose exec php composer test
```

Usan la base `galeria_test`, que cada test vacía y vuelve a migrar. Se crea sola con un volumen nuevo de MariaDB. Con un volumen anterior, crearla una vez:

```sh
docker compose exec -T db mariadb -uroot -proot < docker/db/test.sql
```

Cambios de base de datos: agregar `app/migrations/NNN_descripcion.sql` y correr `migrate.php`. En producción se aplican solos al final del deploy.

### Contenido de la landing

Se guarda en la tabla `landing_contenido` y se publica en `app/var/landing.php` (snapshot que lee la landing; si falta, se regenera solo). La primera vez se carga desde el `contenido.php` de `dicas-landing`, que además baja las imágenes de dicas.uy a `public/uploads/landing/`:

```sh
gh api 'repos/agch-dev/dicas-landing/contents/contenido.php' --jq .content | base64 -d > contenido.php
docker compose exec php php app/bin/cargar-contenido-landing.php contenido.php
```

Sin acceso por SSH (el hosting no lo tiene), el primer contenido se carga a mano desde el admin. Primero hay que revisar **Categorías** (y sus imágenes): cada tarjeta de Creaciones de la landing elige una, y para guardar tiene que haber al menos una tarjeta. Después, sin contenido, **Contenido del sitio** abre el formulario vacío (salvo los textos que tienen un valor por defecto, como los del Catálogo y el pie) y el primer guardado válido crea la fila y el snapshot. Mientras tanto `/` responde 503 con «Sitio en preparación»; el Catálogo funciona igual.

Después se edita en el admin, en **Contenido del sitio** (`/admin/contenido`): guardar publica al instante. Las imágenes que se suben ahí también van a `public/uploads/landing/` (hasta 40 megapíxeles), y las reemplazadas se borran. Si la publicación falla, se borran las recién subidas; si el formulario vuelve con errores, se conservan para no tener que elegirlas de nuevo, así que una subida que nunca se llega a guardar queda en la carpeta sin que nada la use.

Las tarjetas de Creaciones de la landing eligen una Categoría del Catálogo cada una (sin repetir) y tienen su texto; el nombre y la imagen 5:2 son los de la Categoría. El snapshot guarda de cada tarjeta el nombre, el slug, la imagen y la cantidad de Creaciones Publicadas de su Categoría, así la landing no consulta la base. Por eso el snapshot se regenera (`Contenido::regenerar()`) también cuando cambia el Catálogo: una vez por Importación aplicada que escribió alguna Creación y al guardar una Categoría. Si la regeneración falla, lo guardado queda y el error va al log. Lo que cambie una Creación desde el admin o desde un agente tiene que llamarlo después de guardar.

El documento guardado antes de eso tenía las tarjetas con nombre y foto. Se migra una sola vez después de desplegar:

```sh
docker compose exec php php app/bin/migrar-tarjetas-de-creaciones.php
```

Cada tarjeta pasa a la Categoría que se llama como ella («Cemento» → Decoración), y su foto pasa a ser la imagen de esa Categoría (recortada al centro en 5:2 con `ImageStore::storeRecorte`, como en el admin de Categorías) si la Categoría todavía no tiene una. Si alguna tarjeta no tiene Categoría, avisa y no migra nada. Correrlo de nuevo no hace nada. La carga inicial hace lo mismo antes de guardar. Hasta que corre, las tarjetas viejas se publican tal cual al regenerar el snapshot y la landing las muestra como antes (foto, nombre y texto, sin link).

La sección `sobre` es el panel «Sobre mis creaciones» de la landing (`/#sobre`, debajo de la portada): antetítulo, título y texto. El detalle de cada Creación tiene un link a él. El menú del sitio también lo linkea, con su título. Sin texto no se muestran ni el panel ni los links. Antes el texto era `catalogo.sobre` y salía al pie de `/catalogo`: un documento guardado así se lee con ese texto en la sección nueva (`SobreMisCreaciones::completar`), y al guardar desde el admin queda en su lugar. La carga inicial lo deja vacío: lo completa la de los textos web (abajo).

Las Preguntas frecuentes (`preguntas`, al final de la landing en `/#preguntas`) son una lista de pregunta y respuesta en texto plano: se agregan, quitan y reordenan sin límite, y sin ninguna no se muestran ni la sección ni sus links desde el menú y el detalle de una Creación. Reemplazan al viejo texto «Cómo comprar»: un documento guardado antes lo muestra como primera pregunta, y queda así al volver a guardar.

El mismo documento tiene la sección `catalogo`: el antetítulo y la intro de `/catalogo`, el texto debajo de Oportunidades, los textos del detalle (las ayudas debajo del botón de WhatsApp, la entrega, la nota al pie y el aviso de Fotos con IA), las plantillas del mensaje de WhatsApp de cada Creación (`{nombre}`, `{codigo}` y `{link}`; una para Sin stock) y los de una búsqueda sin resultados. Un documento guardado antes de que existiera la sección (o alguno de sus textos) toma los valores por defecto (`TextosDelCatalogo::POR_DEFECTO`). Si todavía no hay ningún documento (ni fila ni snapshot), el Catálogo funciona igual con esos valores. `{link}` es la URL del detalle armada desde el pedido (esquema, host y subcarpeta), así en staging apunta a staging. El mensaje de WhatsApp de `app/sitio.php` queda para los botones que no son de una Creación (menú, pie y landing).

También son editables el título del sitio (`sitio.titulo`: la pestaña y lo que se ve al compartir), los títulos de los paneles Creaciones y Contacto, el antetítulo de las Preguntas frecuentes (`encabezado_preguntas`) y los textos del pie (`pie`), que sale en todas las páginas. Sus valores por defecto están en `TextosDelSitio::POR_DEFECTO` y los toman un documento guardado antes de que fueran editables y, en el pie, el sitio sin ningún documento. En las plantillas quedan fijos los textos de la interfaz (botones, etiquetas, migas, contadores) y en `app/sitio.php`, los datos de contacto.

Los textos web de la planilla (`app/seeds/textos_web.php`) se cargan una vez: las intros de Categorías y Subcategorías, el texto de «Sobre mis creaciones» y «Cómo comprar», que entra como primera Pregunta frecuente si todavía no hay ninguna. Solo llena lo vacío y se puede correr de nuevo sin cambiar nada:

```sh
docker compose exec php php app/bin/cargar-textos-web.php
```

Si todavía no hay contenido de la landing, carga las intros y avisa que falta correrlo otra vez cuando lo haya.

El hosting no tiene consola: ahí se corre una vez, después del deploy, con el token de las migraciones. Devuelve el mismo informe en JSON:

```sh
curl -X POST -H "X-Migrate-Token: $MIGRATE_TOKEN" "$SITE_URL/_textos-web"
```

### Creaciones

Se editan en el admin, en **Creaciones** (`/admin/creaciones`): el listado se busca por nombre o Código y se filtra por Categoría, Disponibilidad y los chips (Publicadas, Ocultas, Destacadas, «Sin stock y Publicadas» y «Publicadas sin fotos»). Cada Creación tiene su página por id (`/admin/creaciones/{id}`), porque el Código se puede cambiar; «Nueva Creación» abre la misma página vacía. No se borran: se ocultan. El precio es texto libre de una o varias líneas («1 x $300», «5 x $250 c/u»): el detalle las muestra como están y las listas (tarjetas, listado del admin) en una sola, separadas con « / » (filtro `en_una_linea`). Cada guardado registra un Cambio de origen admin (`App\Creaciones`, en la misma transacción) y después regenera el snapshot de la landing, que cuenta las Publicadas de cada Categoría. La pestaña Historial (`/admin/creaciones/{id}/historial`) muestra sus Cambios del más nuevo al más viejo, con su origen (y el link a la Importación de la que vinieron) y cada valor anterior y nuevo, legible: la Clasificación como lista y los medios como miniaturas. Es solo lectura. En la tarjeta Fotos y Reels, «Hay fotos hechas con IA» (apagado por defecto) muestra un aviso debajo de las fotos en el detalle.

### Fotos y miniaturas

De cada foto se guardan dos WebP en `public/uploads/`, las dos con la foto entera: `{nombre}.webp` (lado mayor hasta 1600 px) y `{nombre}-thumb.webp` (la que entra en 600×800). No se recortan, no se rellenan ni se agrandan. El marco 3:4 del listado y del detalle, y el color de lo que sobra (`papel`), los pone el CSS. Solo los recuadros chicos de referencia (miniaturas de la galería, Subcategorías, admin) se llenan recortando.

Las miniaturas de antes eran un recorte 3:4 hecho en el archivo. Se rehacen desde `{nombre}.webp` con `POST /_miniaturas`, protegido con `X-Migrate-Token` como las migraciones. **El deploy lo corre solo**, después de las migraciones: no hay que hacer nada a mano.

- Va por tandas de unos 10 segundos: cada respuesta trae `regeneradas`, `al_dia`, `fallidas` y `siguiente`, que se manda en `?desde=` hasta que da `null`.
- Se puede repetir: una miniatura que ya es la foto entera se reconoce por sus medidas y no se toca. Si se corta, se vuelve a correr y sigue con las que faltan. Cada una se reemplaza de una sola vez.
- Si una foto falla (falta la grande o está rota), conserva su miniatura, sale en `fallidas` y como aviso en el deploy, y las demás siguen.
- Solo mira las fotos de las Creaciones: no toca los Reels ni las imágenes de la landing o de las Categorías.
- Las páginas del Catálogo piden cada miniatura con la fecha del archivo (`?v=…`, función `miniatura()` de Twig), así el navegador no muestra la anterior de su caché.

Para volver a correrlo sin cambios de código: Actions → «Deploy por FTP» → Run workflow. Hace falta, por ejemplo, si después del deploy se aplica una Importación de fotos que se había subido con el script anterior (sus miniaturas llegan recortadas). En local:

```sh
curl -X POST -H 'X-Migrate-Token: dev-token' 'http://localhost:8080/_miniaturas?desde=0'
```

### Buscador del Catálogo

El menú de todo el sitio tiene un buscador, sin JS: un formulario GET a `/catalogo/buscar?q=…`. Encuentra las Creaciones Publicadas que tienen todas las palabras en su nombre, Código, descripciones o los nombres de sus Categorías y Subcategorías (no las ocultas), sin importar tildes, mayúsculas ni plurales (`App\Busqueda`, `Catalogo::buscar`). Primero van las que coinciden en el nombre o el Código. Si la búsqueda coincide con una Categoría o Subcategoría, también la linkea. Sin resultados, invita a un Encargo por WhatsApp y a mirar por Categoría.

### Categorías

Se editan en el admin, en **Categorías** (`/admin/categorias`): nombre, intro, orden, Subcategorías e imagen. El slug se genera al crear y no cambia al renombrar. La imagen se sube con su recorte 5:2 y se guarda en `public/uploads/categorias/` como `{nombre}.webp` (hasta 1600 px de ancho) y `{nombre}-chica.webp` (800 px, para el celular), que en las vistas se piden con `imagen_categoria(nombre)` e `imagen_categoria(nombre, 'chica')`. Al guardar se regenera el snapshot de la landing. En el Catálogo, Oportunidades va siempre última y las Subcategorías ocultas no aparecen.

### Importación

Se entra desde Creaciones («Importar…»; en el celular, el «⋯»): `/admin/creaciones/importacion`. Hay una Importación pendiente por fuente (Planilla o Fotos (Takeout)), que vence a las 24 horas. La planilla se sube ahí mismo (`.ods`, hasta 10 MB); la del Takeout la sube el script (ver abajo) y se puede aplicar recién cuando el script la cierra.

La hoja Productos puede tener una columna «Fotos con IA» (`si` o `no`; vacía es `no`). Es opcional: sin ella, la Importación no toca ese valor.

En la vista previa empiezan elegidas todas las Creaciones que al aplicar hacen algo (nuevas, con cambios y en Discrepancia), y en cada Discrepancia se mantiene lo actual. Cada casilla y cada elección se guarda en el momento (`public/assets/admin-importacion.js`), así que se puede salir y seguir después: arriba de Creaciones queda el aviso de la pendiente, con «Continuar». «Aplicar» espera a que se termine de guardar, usa lo guardado (lo lee el motor con la Importación bloqueada) y después muestra el resumen con las Creaciones salteadas y por qué. «Anteriores» lista las aplicadas, descartadas y vencidas.

Las miniaturas de lo que subió el Takeout, que espera fuera de `public/`, las sirve el admin en `/admin/creaciones/importacion/{id}/medios/{codigo}/{posicion}`: solo lo anotado en `takeout_subidas` para esa Importación.

### API del Takeout

El script local de la Importación de fotos llama a `/admin/api/importaciones/takeout` con `X-Takeout-Token: <takeoutToken>` (de `config.php`; en local, `dev-takeout`). Sin sesión ni CSRF. Responde JSON y los errores van en `error`.

| Pedido | Qué hace |
|---|---|
| `POST /admin/api/importaciones/takeout` | Abre la Importación (descarta la pendiente anterior y sus archivos). Devuelve `{"id"}` con 201. |
| `GET …/hashes` | Los hashes que ya tiene cada Código, para no volver a procesar ni subir esos medios. |
| `POST …/{id}/creaciones/{codigo}` | El conjunto completo de la Creación, en orden (fotos y después Reels), como multipart: `medios[i][tipo]` (`foto` o `reel`), `medios[i][hash]` (sha256 del original) y, solo si el servidor no tiene ese medio, sus archivos: `medios[i][grande]` y `medios[i][miniatura]` (WebP) o `medios[i][mp4]` (MP4) y `medios[i][poster]` (WebP). Hasta 20 MB por archivo y 100 archivos por pedido (`max_file_uploads`). Volver a subir un Código reemplaza su conjunto. |
| `POST …/{id}/cerrar` | Arma el plan con el motor y la deja lista para la vista previa del admin. La Importación queda cerrada: ya no recibe subidas (409). Devuelve el tipo de cada Creación en el plan y sus errores. |

Los archivos nuevos esperan en `app/var/takeout/<id>/` hasta que el admin aplica la Importación (pasan a `public/uploads/` antes de escribir cada Creación) o la descarta o vence (se borran).

`config.php` necesita la clave `takeoutToken` (ver `config.example.php`): un `config.php` local anterior no arranca sin ella.

### Script de la Importación de fotos

`app/bin/importar-takeout.php` corre en la computadora, no en el servidor ni en Docker: lee la carpeta descomprimida del Takeout (la que tiene `Google Fotos`, o su carpeta `Takeout/`), procesa solo lo que el servidor no tiene y sube cada Creación a la API de arriba. Al final cierra la Importación, que queda para revisar y aplicar en el admin.

Necesita PHP 8.4 o más con `gd` (con WebP), `exif`, `curl` e `intl`, `ffmpeg` y `ffprobe` (en macOS: `brew install php ffmpeg`) y las dependencias instaladas (`composer install`, o el de Docker, que escribe la misma `app/vendor/`).

```sh
# Solo lee, valida e informa: no contacta al servidor ni procesa nada
php app/bin/importar-takeout.php --simular ~/Descargas/Takeout

# Contra el Docker local (token de config.example.php)
TAKEOUT_URL=http://localhost:8080 TAKEOUT_TOKEN=dev-takeout php app/bin/importar-takeout.php ~/Descargas/Takeout
```

- Solo cuentan los álbumes `CAT_<Código>` y, en ellos, los archivos con `f<n>` (foto) o `r<n>` (Reel) en la descripción. Un índice repetido o un álbum sin archivos con descripción dejan esa Creación sin tocar, con el error en el informe.
- Si el álbum trae la versión editada en Google Photos de una foto (`…-editado.jpg`, también con otra extensión que la original), se usa esa, y su hash es el de la editada: cuenta como una foto nueva. Si hay varias, se usa la original con un aviso. Las HEIC se pasan a JPG con `sips` (macOS) o `ffmpeg`.
- En una Live Photo (foto y video con el mismo nombre), `f<n>` toma la foto y `r<n>` el video.
- Fotos: WebP de 1600 px y miniatura de hasta 600×800, las dos con la foto entera (sin recortar, rellenar ni agrandar). Reels: 720p por debajo de 15 MB, con póster; el que no entra se saltea con un aviso.
- Una Creación que no entra en un pedido (64 MB o 100 archivos) se sube en varios.
- Si el servidor rechaza el conjunto de una Creación (422), queda como error de ese álbum y sigue. Cualquier otro error de la API (token, Importación cerrada, red) corta el script ahí; abrir, pedir los hashes y cerrar se reintentan hasta 3 veces si no hay respuesta o es un 5xx.

## Estructura

```
public/            → raíz web: index.php, .htaccess, logo, favicon, assets/ (fuentes, arpillera), uploads/ (fotos, no van a git)
app/               → todo lo del servidor; en el hosting se sube dentro de la carpeta pública
  routes.php       → todas las URLs de la app
  sitio.php        → identidad y contacto de DICAS (menú y pie del sitio público)
  src/             → controllers, middleware, Catalogo (Creaciones y Categorías), Categorias (edición de Categorías y Subcategorías), Cambios (historial), Importacion (motor de la Importación,
                     lector de la planilla y lado servidor del Takeout), Admin/ (navegación y mensajes del admin), procesado de fotos
  templates/       → Twig (layouts/sitio.twig + sitio/ = menú, arpillera y pie del sitio público;
                     layouts/admin.twig + admin/marco/ = sidebar, barra y panel del admin;
                     admin/componentes.twig = componentes del admin; landing/ = una sección por parcial;
                     components/ = piezas reutilizables; iconos/ = SVG de Tabler para icono())
  migrations/      → SQL versionado
  var/             → archivos que genera la app (snapshot de la landing, área temporal del Takeout; no van a git)
resources/css/     → entrada de Tailwind (tokens de colores y tipografía en @theme)
tests/             → PHPUnit, contra MariaDB
```

## Admin: cómo se arma una pantalla

Una pantalla nueva son dos cosas: **la ruta con nombre** y **la plantilla**.

1. En `app/routes.php`, dentro del grupo privado (pide login y CSRF), con nombre `admin.<algo>`:

   ```php
   // Sin datos propios: AdminController::pantalla dibuja admin/<algo>.twig (los puntos del nombre son carpetas)
   $private->get('/creaciones', [AdminController::class, 'pantalla'])->setName('admin.creaciones');
   // Con datos: su propio controller
   $private->get('/creaciones/{id:[0-9]+}', [CreacionesController::class, 'editar'])->setName('admin.creaciones.editar');
   ```

   El nombre decide el ítem activo de la navegación: `admin.creaciones` y todo lo que cuelga de él (`admin.creaciones.editar`) marca Creaciones. Los ítems de la sidebar están en `App\Admin\Navegacion` y sus links salen de las rutas: solo se toca ahí para agregar un ítem nuevo.

2. La plantilla extiende `layouts/admin.twig`, que pone la sidebar (computadora, `lg` = 992 px o más), la barra superior con el menú (celular), el encabezado y los mensajes:

   ```twig
   {% extends 'layouts/admin.twig' %}
   {% import 'admin/componentes.twig' as ui %}

   {% set titulo = 'Creaciones' %}             {# <title>, encabezado y barra del celular #}
   {% set bajada = '156 en total' %}           {# opcional #}

   {% block acciones %}                        {# a la derecha del título en computadora, debajo en el celular #}
     <a href="…" class="boton boton-secundario">{{ icono('file-upload') }}Importar…</a>
     <a href="…" class="boton boton-primario">{{ icono('plus') }}Nueva Creación</a>
   {% endblock %}

   {% block content %}
     {{ ui.chip({ texto: 'Ocultas', cantidad: 14, href: '?filtro=ocultas' }) }}
     <div class="tabla-contenedor"><table class="tabla">…</table></div>
   {% endblock %}
   ```

- **Pantallas de edición:** `{% set volver = { href: base ~ '/admin/creaciones', texto: 'Creaciones' } %}` y `{% set accion = { texto: 'Guardar', form: 'creacion' } %}` (o `{ texto: 'Listo', href: … }`). En el celular la barra pasa a «‹ Volver» + la acción y el título baja al encabezado; en computadora aparece «← Creaciones» arriba del título.
- **Junto al título:** el bloque `encabezado_inicio` va antes (la Portada) y `encabezado_extra` debajo (Código, Estado, último Cambio).
- **Íconos extra en la barra del celular** (el «⋯» de Creaciones): bloque `acciones_barra`.
- **Componentes** (`admin/componentes.twig`): `ui.campo()` (label y error; `error: null` = sin error), `ui.segmentado()`, `ui.pill()` (el tono sale del estado), `ui.chip()` (filtro con contador), `ui.contadores()` (los contadores-filtro de la Importación) y `ui.pestanas()`. Los que son solo estilo van como clases: `.boton` + `.boton-primario`/`.boton-secundario`, `.tarjeta` + `.tarjeta-titulo`, `.tabla` dentro de `.tabla-contenedor`. Los colores salen de los tokens de `@theme` (`exito`, `error`, `aviso`, `blanco`…).
- **Muestrario:** `/admin/muestrario` (y `?edicion`) es una ayuda de desarrollo con todos los componentes y datos de ejemplo. No está en la navegación.
- **Mensajes:** después de guardar, `Mensajes::exito('Se guardó «…».')` o `Mensajes::error('…')` y redirigir; el marco los muestra una vez, arriba del contenido. Si la pantalla se vuelve a mostrar sin redirigir, pasarle `error` a la vista.
- **Lo del admin no llega al sitio público:** `navegacion` y `mensajes()` los agrega el middleware `MarcoAdmin` del grupo `/admin`. Mientras no exista la Importación (#33), nunca hay una pendiente (`bootstrap.php`).

## Deploy

En GitHub → Settings → Secrets and variables → Actions:

| Secret | Ejemplo |
|---|---|
| `FTP_SERVER` | `ftp.midominio.com` |
| `FTP_USERNAME` / `FTP_PASSWORD` | |
| `FTP_SERVER_DIR` | `/public_html/galeria/` (con `/` final) |
| `DB_HOST` / `DB_PORT` / `DB_NAME` / `DB_USER` / `DB_PASSWORD` | datos de MariaDB del hosting (`DB_PORT` opcional) |
| `ADMIN_PASSWORD_HASH` | correr `php -r 'echo password_hash(rtrim(fgets(STDIN)), PASSWORD_DEFAULT), PHP_EOL;'`, escribir la clave + Enter y copiar la línea que empieza con `$2y$` |
| `MIGRATE_TOKEN` | cualquier texto largo al azar, p.ej. `openssl rand -hex 32` |
| `TAKEOUT_TOKEN` | opcional: otro texto largo al azar, el que usa el script del Takeout (sin él, su API queda cerrada) |

| Variable | Ejemplo |
|---|---|
| `SITE_URL` | `https://midominio.com/galeria` (sin `/` final) |
| `FTP_PROTOCOL` | opcional: `ftp`, `ftps` (default) o `ftps-legacy` |
