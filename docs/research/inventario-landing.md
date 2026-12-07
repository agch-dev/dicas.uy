# Inventario de la Landing actual (`dicas-landing`)

Investigación para #7 (parte del mapa #4). Solo hechos: no decide cómo se porta.

**Fuentes primarias**

- Repo `agch-dev/dicas-landing`, commit `ef08892` (2026-10-28): `index.php`, `contenido.php`, `agendar.php`, `inc/funciones.php`, `css/landing.css`, `iconos/*.svg`, `README.md`, `COMO-EDITAR.md`, `GLOSSARY.md`, `.gitignore`. Las citas son `archivo:línea`.
- Sitio en vivo `https://dicas.uy`, consultado el 2026-12-07 con `curl`. Hoy muestra la versión **sin Feria** (la Feria Navideña 2026 terminó el 22/11). El `css/landing.css` publicado es idéntico byte a byte al del repo.
- Este repo (POC): `resources/css/app.css`, `app/routes.php`.

---

## 1. Stack actual

- PHP 8.3 en Apache, sin JavaScript propio ni dependencias (`README.md`). El servidor responde `Server: Apache`.
- Bootstrap 3.3.5 (Bootswatch Flatly), servido desde `/ew30/css/bootstrap.css` (155 KB), que ya estaba en el servidor. Lo confirma la cabecera del archivo en vivo.
- Todo el diseño está en `css/landing.css`, con clases `dc-*`. Primero se escribe para celular y después hay un único `@media (min-width: 992px)` (`landing.css:5-23`).
- `contenido.php` devuelve un array PHP. `index.php` y `agendar.php` lo cargan con `require` (`index.php:14-15`, `agendar.php:13-14`).

## 2. `index.php`: secciones en orden

`$con_feria = hay_feria($c)` (`index.php:17`) elige la versión. `$portada` toma `portada_feria` o `portada_sin_feria` (`:21`).

| # | Sección (clase / ancla) | Con Feria | Sin Feria | Claves que usa |
|---|---|---|---|---|
| 0 | `<head>` | `og:image` = `feria.folleto`. JSON-LD con `LocalBusiness` y `Event` | `og:image` = `sitio.foto_compartir`. JSON-LD solo con `LocalBusiness` | `sitio.*`, `feria.*` (`:26-61`) |
| 1 | **Menú** `header.dc-nav`. Hay dos bloques: escritorio (`hidden-xs hidden-sm`) y celular (`hidden-md hidden-lg`) | Links Creaciones · **Feria** · Contacto | Links Creaciones · Contacto | `menu.*`, `contacto.instagram`, `contacto.telefono_visible` (`:69-105`) |
| 1a | Escritorio: links a la izquierda, logo 148 px en el centro, Instagram y WhatsApp con texto a la derecha | igual | igual | (`:71-86`) |
| 1b | Celular: botón redondo de Instagram, logo 88 px, botón redondo de WhatsApp y, abajo, una fila de links | igual | igual | (`:89-104`) |
| 2 | Tira `dc-borde-arpillera` (18 px) | sí | sí | — (`:106`) |
| 3 | **Portada** `section.dc-portada`: grilla de 2 columnas `col-md-6` | Etiqueta con ícono `star` (si no está vacía), h1, bajada | igual (la etiqueta está vacía hoy) | `portada_*.etiqueta/titulo/bajada` (`:113-121`) |
| 3a | Botones de la Portada | Principal → `#feria`. Secundario → `#creaciones` | Principal → `#creaciones`. Secundario → WhatsApp (con ícono) | `boton_principal`, `boton_secundario` (`:122-130`) |
| 3b | Lista `dc-datos` (ícono en círculo, texto en negrita y texto secundario) | 2 ítems | 2 ítems | `portada_*.datos[]` (`:132-139`) |
| 3c | Imagen de la Portada sobre arpillera | **Folleto** (1092×1440, rotado 3°) + **nota a mano** opcional | **3 polaroids** (foto + texto a mano) | `feria.folleto`, `folleto_texto`, `nota_a_mano` / `portada_sin_feria.polaroids[]` (`:142-160`) |
| 4 | **Franja "la Feria vuelve"** `p.dc-aviso-feria` | — | Ícono `calendar-heart`, texto en negrita, bajada y link a @instagram | `aviso_feria`, `aviso_feria_bajada` (`:164-172`) |
| 5 | Contenedor `div.dc-fondo-arpillera` (envuelve 6-8) | sí | sí | (`:175`) |
| 6 | **Creaciones** `section#creaciones.dc-panel`: antetítulo, h2, intro, `<hr>` | sí | sí | `creaciones.antetitulo/titulo/intro` (`:180-184`) |
| 6a | Grilla de Categorías `col-sm-6` (2 por fila desde 768 px): foto 632×250 con `loading=lazy`, h3, texto | sí | sí | `creaciones.categorias[]` (`:186-194`) |
| 6b | Cierre **"…y hay mucho más"** `dc-catalogo`: texto + botón a **Instagram** ("Ver catálogo completo") + "en @dicas.uy" | sí | sí | `mas_antetitulo`, `mas_texto`, `mas_boton` (`:196-207`) |
| 7 | **Feria** `section#feria.dc-panel`: antetítulo y h2 | sí | **no se muestra** | `feria.antetitulo/titulo` (`:210-217`) |
| 7a | Horarios `dc-horarios` (`col-md-7`): número de día grande, nombre del día, mes, ícono `clock` y horario | sí | — | `dias_de_feria()` (`:219-229`) |
| 7b | Recuadro "Dónde" `dc-donde` (`col-md-5`): ícono `map-pin` + "Dónde" (fijo en el HTML), dirección, barrio, botón **Abrir en Google Maps** (`navigation`), botón **Agendar** (`calendar-plus`, `href="/agendar.php" download`) | sí | — | `direccion`, `barrio`, `boton_mapa`, `boton_agendar` (`:231-240`) |
| 7c | Extras `dc-extras`: ícono, título y texto. Los `@usuario` se convierten en links | sí | — | `feria.extras[]` (`:242-249`) |
| 8 | **Cuadro de contacto** `section#contacto.dc-panel.dc-cuadro-contacto`: antetítulo **distinto según haya Feria o no**, h2, texto, botón WhatsApp (texto del botón + teléfono) y botón Instagram | "¿No podés venir a la feria?" | "¿No pudiste venir a la feria?" | `cuadro_contacto.*` (`:258-268`) |
| 9 | Tira `dc-borde-arpillera` | sí | sí | (`:276`) |
| 10 | **Pie** `footer.dc-pie`: logo 72 px, frase en negrita, lugar, links (Instagram, WhatsApp, `map-pin` + zona) y "© {año} {derechos}" | sí | sí | `pie.*`, `contacto.zona` (`:277-290`) |

Textos fijos en el HTML, que hoy no se editan desde `contenido.php`: "Dónde" (`:233`), "en @" antes del Instagram en el cierre del Catálogo (`:205`), el `alt="DICAS"` de los logos y el año del pie (`date('Y')`).

## 3. `contenido.php`: cada clave

**Frecuencia** (estimada a partir de los comentarios y de `COMO-EDITAR.md` § "Preparar la feria del año que viene"):

- **F** = cambia con cada Feria.
- **R** = cambia rara vez (temporada, catálogo, ajustes de texto).
- **N** = casi nunca (identidad, contacto).

| Clave | Tipo | Frec. | Notas |
|---|---|---|---|
| `modo` | enum `'auto'`/`'feria'`/`'sin feria'` | R | `auto` es lo normal (`:30-35`) |
| `sitio.url` | texto (URL) | N | se usa en canonical, og:url y para armar URLs absolutas |
| `sitio.nombre` | texto | N | `og:site_name`, schema `name` |
| `sitio.titulo` | texto | N | `<title>`, `og:title` |
| `sitio.descripcion` | texto | R | meta description, og y schema. Menciona "cemento" |
| `sitio.foto_compartir` | ruta de imagen | R | og:image sin Feria y schema `image` (`/fotos/ban_flor.jpg`) |
| `contacto.instagram` | texto (usuario sin @) | N | `dicas.uy` |
| `contacto.whatsapp_numero` | texto (598…, sin +) | N | `wa.me`, schema `telephone` |
| `contacto.telefono_visible` | texto | N | `098 796918` |
| `contacto.whatsapp_mensaje` | texto | R | texto precargado en `wa.me?text=` |
| `contacto.zona` | texto | N | pie: "Malvín, Montevideo" |
| `menu.creaciones` | texto | N | |
| `menu.feria` | texto | **F** | "Feria 2026": hay que cambiar el año a mano (`COMO-EDITAR.md` paso 7) |
| `menu.contacto` | texto | N | |
| `feria.nombre` | texto | **F** | X-WR-CALNAME y SUMMARY del .ics, schema Event `name` |
| `feria.dias[]` | lista de `{fecha 'Y-m-d', abre 'HH:MM', cierra 'HH:MM'}` | **F** | cantidad de días variable. Decide el modo auto |
| `feria.direccion` | texto | F/R | |
| `feria.barrio` | texto | F/R | |
| `feria.mapa_url` | texto (URL, opcional) | F/R | si está vacío, se arma una búsqueda de Google Maps |
| `feria.folleto` | ruta de imagen | **F** | `/fotos/Feria2026_posteo.png` (1092×1440, 1,7 MB) |
| `feria.folleto_texto` | texto (alt) | **F** | |
| `feria.nota_a_mano` | texto (opcional) | **F** | "¡hay sorteo! ★". Si está vacío no se muestra |
| `feria.antetitulo` | texto | R | "Próximo encuentro" |
| `feria.titulo` | texto | **F** | "Feria Navideña 2026" (repite `nombre`) |
| `feria.boton_mapa` | texto | N | |
| `feria.boton_agendar` | texto | N | |
| `feria.extras[]` | lista de `{icono, titulo, texto}` | **F** | admite `@usuario` en el título y el texto. Hoy: pagos, Sorteo, Artesana invitada |
| `portada_feria.etiqueta` | texto (opcional) | **F** | repite las fechas a mano ("20, 21 y 22 de noviembre") |
| `portada_feria.titulo` | texto | R | |
| `portada_feria.bajada` | texto | R | también es la `description` del Event en schema |
| `portada_feria.boton_principal` | texto | N | |
| `portada_feria.boton_secundario` | texto | N | |
| `portada_feria.datos[]` | lista de `{icono, principal, secundario}` (hoy 2) | **F** | fechas y dirección escritas a mano, **no** se calculan de `dias` |
| `portada_sin_feria.etiqueta` | texto (opcional) | R | hoy está vacío |
| `portada_sin_feria.titulo` | texto | R | |
| `portada_sin_feria.bajada` | texto | R | |
| `portada_sin_feria.boton_principal` | texto | N | |
| `portada_sin_feria.boton_secundario` | texto | N | |
| `portada_sin_feria.datos[]` | lista de `{icono, principal, secundario}` | R | |
| `portada_sin_feria.polaroids[]` | lista de `{foto (ruta), texto}` (el CSS posiciona exactamente 3) | R | `nth-child(1..3)` en `landing.css:457-459` |
| `portada_sin_feria.aviso_feria` | texto | R | "La Feria Navideña vuelve en noviembre." |
| `portada_sin_feria.aviso_feria_bajada` | texto | R | |
| `creaciones.antetitulo` | texto | N | |
| `creaciones.titulo` | texto | N | |
| `creaciones.intro` | texto | R | |
| `creaciones.categorias[]` | lista de `{nombre, texto, foto (ruta 632×250)}` | R | ver §3.1 |
| `creaciones.mas_antetitulo` | texto | R | |
| `creaciones.mas_texto` | texto | R | dice "catálogo completo … está en Instagram" |
| `creaciones.mas_boton` | texto | R | "Ver catálogo completo" |
| `cuadro_contacto.antetitulo_feria` | texto | R | |
| `cuadro_contacto.antetitulo_sin_feria` | texto | R | |
| `cuadro_contacto.titulo` | texto | N | |
| `cuadro_contacto.texto` | texto | N | |
| `cuadro_contacto.boton_whatsapp` | texto | N | se le agrega el teléfono al final |
| `pie.frase` | texto | N | |
| `pie.lugar` | texto | N | |
| `pie.derechos` | texto | N | el "© año" se antepone solo |

**Íconos editables desde contenido:** solo `portada_*.datos[].icono` y `feria.extras[].icono`. Hoy se usan `calendar`, `map-pin`, `palette`, `gift`, `credit-card` y `sparkles`. El resto de los íconos está fijo en el HTML (`COMO-EDITAR.md` § Íconos).

**Duplicación que hoy se mantiene a mano en cada Feria:** las fechas aparecen en `feria.dias`, `portada_feria.etiqueta` y `portada_feria.datos[0]`. La dirección aparece en `feria.direccion` y `portada_feria.datos[1]`. El año aparece en `menu.feria`, `feria.nombre` y `feria.titulo`.

### 3.1 Categorías de la Landing vs. Categorías nuevas (GLOSSARY.md)

| Landing (`contenido.php:199-230`, en orden) | ¿Está en las Categorías nuevas? |
|---|---|
| Accesorios | sí |
| Flores | sí |
| Objetos útiles | sí |
| **Cemento** | **no**. No existe como Categoría nueva: es un material. Sus Creaciones (portavelas, floreros, adornos, topes de puerta, posavasos) probablemente se reparten entre Decoración y Mesa (sin confirmar) |
| Infantiles | sí |
| Temáticos | sí |
| — | **Decoración** (nueva, no está en la Landing) |
| — | **Mesa** (nueva, no está en la Landing) |
| — | **Oportunidades** (nueva, no está en la Landing) |

Otros desajustes de vocabulario:

- El `GLOSSARY.md` de `dicas-landing` define Categoría con la lista vieja de 6 y dice que "no es una propiedad que la artesana registre por pieza". El glosario nuevo la hace propiedad de cada Creación (Clasificación principal).
- "Cemento" también aparece en `sitio.descripcion`, en las dos `bajada` de la Portada y en la polaroid 3 (`texto: 'Cemento'`, foto `ban_cem2.jpg`).
- La Landing dice "catálogo" en minúscula para referirse a **Instagram** (`mas_texto`, `mas_boton`). Con el glosario nuevo, el Catálogo es `/catalogo`.
- La clave `creaciones` y la sección "Creaciones" coinciden con el término Creación. La Landing no usa Código ni Subcategoría.

## 4. Links al "catálogo" en Instagram

No hay ningún link a un catálogo propio. Todos los "ver más" van al perfil de Instagram, `https://www.instagram.com/dicas.uy/` (lo arma `instagram_url()`, `funciones.php:127-130`). Aparece en:

1. El menú de escritorio (`index.php:82`) y el botón redondo del celular (`:92`).
2. La franja "la Feria vuelve", solo sin Feria (`:170`).
3. **El botón "Ver catálogo completo"** del cierre de Creaciones (`:204`), con íconos `brand-instagram` y `arrow-up-right`. Debajo dice "en @dicas.uy" (`:205`). Es el único link explícitamente de "catálogo".
4. El botón secundario del cuadro de contacto (`:266`).
5. El pie (`:284`).
6. El schema `LocalBusiness.sameAs` (`funciones.php:171`) y el DESCRIPTION del .ics (`agendar.php:68`).

Las categorías de la grilla **no tienen link** (`<article>` sin `<a>`, `index.php:188-192`).

## 5. `agendar.php` (.ics)

- Es una URL `GET /agendar.php`. El botón usa `download` (`index.php:238`). Responde `Content-Type: text/calendar; charset=utf-8` y `Content-Disposition: attachment; filename="feria-dicas-{primera fecha}.ics"` (`agendar.php:75-78`). En vivo responde 200, 1146 bytes.
- `VCALENDAR` con `VERSION:2.0`, `PRODID:-//DICAS//Feria//ES`, `CALSCALE:GREGORIAN`, `METHOD:PUBLISH` y `X-WR-CALNAME` = `feria.nombre` (`:50-57`).
- **Un `VEVENT` por día** de `feria.dias` (`:59-72`):
  - `UID` = `feria-{Ymd}@dicas.uy`
  - `DTSTAMP` = ahora en UTC
  - `DTSTART`/`DTEND` en UTC (`Z`), convertidos desde `America/Montevideo`
  - `SUMMARY` = "{nombre} · DICAS"
  - `LOCATION` = "dirección, barrio"
  - `DESCRIPTION` = "{Día} {n}, {horario}. Instagram: @{instagram}"
  - `URL` = `mapa_url()`
- Escapa `\ ; , \n` (`texto_ics`, `:28-31`). Corta las líneas en 75 bytes sin partir caracteres UTF-8 (`linea_ics`, `:34-48`) y usa saltos CRLF.
- No depende de que haya Feria: siempre genera el calendario con los `dias` que estén cargados, aunque la Feria ya haya pasado.

## 6. Funciones de ayuda (`inc/funciones.php`)

| Función | Qué hace | Equivalente natural en Twig (solo referencia) |
|---|---|---|
| `date_default_timezone_set('America/Montevideo')` (`:10`) | zona horaria global. El comentario dice "Uruguay no tiene horario de verano: siempre UTC-3" | configuración de la app |
| `DIAS_SEMANA`, `MESES` (`:12-14`) | nombres en español; usa **"setiembre"** (no "septiembre") | — |
| `e($t)` (`:20-23`) | `htmlspecialchars` ENT_QUOTES UTF-8 | autoescape de Twig |
| `icono($nombre)` (`:34-56`) | lee `/iconos/{nombre}.svg` (con `basename`), saca el `<?xml>`, los comentarios, `width`, `height` y `class`, agrega `class="dc-icono" aria-hidden focusable=false`. Tiene caché estática. Si falta el archivo devuelve un comentario HTML | función o macro de Twig |
| `dias_de_feria($feria)` (`:63-79`) | por cada día: `nombre` (día de la semana), `numero` (`j`), `mes` ("de noviembre"), `horario` ("17 a 20 hs"), `abre` y `cierra` (DateTimeImmutable) | — |
| `hora_corta()` (`:82-85`) | `17:00` → `17`, `17:30` → `17:30` | — |
| `hay_feria($c)` (`:93-103`) | `feria` → true; `sin feria` → false; `auto` → `date('Y-m-d') <= max(fechas)`, o sea que cambia a medianoche de Montevideo después del último día | por pedido (mapa #4: "el modo auto se resuelve en cada pedido") |
| `e_con_instagram($t)` (`:112-119`) | escapa y convierte `@usuario` en un link a instagram.com. El regex no deja el punto final dentro del link e ignora los mails | filtro de Twig |
| `whatsapp_url()` (`:121-125`) | `https://wa.me/{numero}?text={rawurlencode(mensaje)}` | — |
| `instagram_url()` (`:127-130`) | `https://www.instagram.com/{usuario}/` | — |
| `mapa_url()` (`:132-139`) | `feria.mapa_url` o `google.com/maps/search/?api=1&query=dirección, barrio, Uruguay` | — |
| `url_absoluta()` (`:142-145`) | une `sitio.url` con la ruta | — |
| `datos_estructurados($c, $con_feria)` (`:151-206`) | arma el JSON-LD (§7) | — |

## 7. Metadatos: SEO, Open Graph y schema.org

`<head>` (`index.php:29-61`):

- `lang="es-UY"`, `<title>` = `sitio.titulo`, `meta description` = `sitio.descripcion`, `canonical` = `{url}/`, `icon` = `/favicon.ico` y `theme-color` = `#D6B36F`.
- OG: `og:type=website`, `og:locale=es_UY`, `og:site_name`, `og:title`, `og:description` y `og:url`. `og:image` es el folleto si hay Feria y `foto_compartir` si no, siempre en URL absoluta. `twitter:card=summary_large_image`. No hay `og:image:width/height`.
- JSON-LD `@graph` (`funciones.php:151-206`):
  - **`LocalBusiness`** (siempre): `@id` = `https://dicas.uy/#dicas`, `name`, `description`, `url`, `logo` (`/LogoDicas_blanco.png`), `image` (`foto_compartir`), `telephone` (`+598…`), `address` (`PostalAddress` con Montevideo y UY, sin calle), `areaServed` = Montevideo y `sameAs` = [Instagram].
  - **`Event`** (solo con Feria): `name` = `feria.nombre`, `description` = `portada_feria.bajada`, `startDate`/`endDate` (ISO 8601 con offset, de la apertura del primer día al cierre del último), `eventStatus` = EventScheduled, `eventAttendanceMode` = Offline, `image` = [folleto], `isAccessibleForFree` = true, `location` (`Place` con name = dirección y `PostalAddress` con streetAddress, addressLocality = barrio y UY) y `organizer` = `{@id: #dicas}`.
  - Se serializa con `JSON_UNESCAPED_UNICODE | UNESCAPED_SLASHES | PRETTY_PRINT | HEX_TAG`.
- No hay `robots.txt` ni `sitemap` en el repo.

## 8. Assets externos y del servidor

| Asset | Dónde vive hoy | ¿Está en el repo landing? | Uso | Datos | Posible lugar en la app nueva (sin decidir) |
|---|---|---|---|---|---|
| `/ew30/css/bootstrap.css` | servidor (`/ew30` es otra cosa preexistente) | no (`.gitignore`) | grilla, `hidden-*`, normalize | Bootswatch Flatly 3.3.5, 155 KB | lo reemplaza Tailwind (preflight + utilidades). El destino de `/ew30` es tema del pase a producción (#4) |
| `/LogoDicas_blanco.png` | servidor (raíz) | no | menú (148 y 88 px), pie (72 px, en CSS se ve a 60/72), schema `logo` | PNG 596×596, 25 KB, se muestra en círculo | `public/` (asset estático del sitio) |
| `/favicon.ico` | servidor (raíz) | no | `<link rel="icon">` | 15 KB | `public/favicon.ico` |
| `/fotos/ban_acc.jpg`, `ban_flor.jpg`, `ban_obj.jpg`, `ban_cem2.jpg`, `ban_ninos.jpg`, `ban_navi.jpg` | servidor `/fotos` | no | categorías, polaroids, `foto_compartir` | 632×250 JPG, 37–55 KB c/u | son contenido editable: van a donde el admin guarde las imágenes de la Landing (hoy el POC tiene `public/uploads/`) |
| `/fotos/Feria2026_posteo.png` | servidor `/fotos` | no | folleto en la Portada, og:image y schema Event `image` | 1092×1440 PNG, **1,7 MB** | contenido editable por Feria (igual que la fila anterior) |
| `/fotos/arpillera-textura.jpg` | servidor `/fotos` **y** en el repo | **sí** (la única foto versionada) | textura en `--dc-arpillera` (tiras, fondo de la Portada y fondo de los paneles) | 1325×1000 JPG, 370 KB, se repite sin cortes y se muestra a 2000 px de ancho | asset de diseño del build (no es contenido) |
| `/fotos/arpillera2.jpg` | servidor | no | **no se usa**: es el original del que se sacó la textura (`README.md`) | 1,4 MB | — |
| Google Fonts | `fonts.googleapis.com` | — | `Caveat:wght@400;600`, `DM Sans:wght@400;500;600;700`, `Fraunces:opsz,wght@9..144,400;9..144,500`, `display=swap`, con preconnect (`index.php:50-52`) | — | `<link>` en el layout de Twig o self-host. Las familias van a `--font-*` en `@theme` |
| `iconos/*.svg` (16) | repo (`/iconos`) | sí | Tabler Icons **outline**, sin modificar (24×24, `stroke="currentColor"`, stroke-width 2) | ver lista abajo | archivos en el repo de la app, que se insertan inline |
| `/agendar.php` | repo | sí | botón Agendar | — | ruta de Slim |
| `/index.html` viejo | ya **no existe** en el servidor (404 en vivo) | — | `README.md` pedía borrarlo | — | — |

**Íconos (16):**

- `arrow-down`, `arrow-right`: **están en la carpeta pero no se usan** en `index.php` ni en `contenido.php`.
- `arrow-up-right`, `brand-instagram`, `brand-whatsapp`, `calendar-heart`, `calendar-plus`, `clock`, `map-pin`, `navigation`, `star`: fijos en el HTML.
- `calendar`, `credit-card`, `gift`, `palette`, `sparkles` (y `map-pin`): se eligen desde `contenido.php`.

Rutas del POC que chocan: hoy `app/routes.php:17-18` tiene `GET /` (galería) y `GET /producto/{slug}`. El mapa decide que la Landing va en `/` y el Catálogo en `/catalogo`.

## 9. Qué se usa de Bootstrap

`landing.css:6-9` y `README.md` lo declaran, y el HTML lo confirma. Se usa **solo**:

- **Grilla:** `.row` con `col-md-6` (Portada), `col-sm-6` (Categorías), `col-md-7`/`col-md-5` (Feria). `.dc-fila-flex` la pasa a flex (`landing.css:121-139`): desactiva los clearfix `::before/::after` y el `float`, y fuerza `width:100%` debajo de 768 px (col-*) y de 992 px (col-md-*). Los gutters se redefinen con márgenes y paddings propios (`.dc-categorias` -20/20, `.dc-feria-cuerpo` -10/10 → -12/12, `.dc-portada .row` -36/36 en escritorio).
- **Visibilidad:** `hidden-xs hidden-sm` (menú de escritorio) y `hidden-md hidden-lg` (menú de celular). En la práctica es un solo corte en **992 px**.
- **Normalize y base** de Bootstrap/Flatly: `box-sizing`, márgenes, etc. Lo visual (colores, tipografías, botones) se sobrescribe todo en `landing.css`.
- No usa `.container`, componentes JS, navbar, `.btn` ni utilidades de texto.

## 10. Tokens de diseño (`css/landing.css`) → candidatos para `@theme`

**Colores** (`:31-41`):

| Variable | Valor | Uso |
|---|---|---|
| `--dc-dorado` | `#D6B36F` | menú, pie, recuadro "Dónde", `theme-color` |
| `--dc-dorado-suave` | `#EFDDB4` | etiqueta de la Portada, franja de aviso |
| `--dc-crema` | `#FBF6EC` | fondo del body y de los paneles |
| `--dc-papel` | `#F4EADA` | recuadro de horarios, círculos de íconos |
| `--dc-tinta` | `#2F261D` | texto principal |
| `--dc-tinta-suave` | `#6B5D4D` | texto secundario |
| `--dc-acento` | `#A8402B` | botón principal, letra a mano, íconos, focus |
| hover del acento (literal) | `#8F3523` | `.dc-boton-principal:hover` (`:178`) |
| `--dc-polaroid` | `#FFFDF8` | papel de las polaroids |
| `--dc-linea` | `rgba(47,38,29,.12)` | separadores |
| literales | `rgba(47,38,29,.15/.25/.7/.8)` (tinta con alfa), `rgba(42,33,25,.2/.25/.33)` (sombras), `rgba(214,179,111,.15/.2)` (velo dorado sobre la arpillera), `#fff` | |

El POC tiene hoy `--color-brand: oklch(0.45 0.12 30)` y `--color-brand-dark: oklch(0.37 0.11 30)` (`resources/css/app.css:6-9`). Son un rojo terroso cercano a `--dc-acento`/`#8F3523`, pero con otros valores.

**Tipografías** (`:43-45`):

- `--dc-letra-titulos`: `"Fraunces", Georgia, serif`. Usada en h1-h3, el número del día, la dirección y la frase del pie. Pesos 400/500.
- `--dc-letra-texto`: `"DM Sans", "Helvetica Neue", Arial, sans-serif`. Usada en el body. Pesos 400/500/600/700.
- `--dc-letra-mano`: `"Caveat", "Comic Sans MS", cursive`. Usada en antetítulos, la nota a mano y los textos de las polaroids. Pesos 400/600.
- El POC tiene `--font-sans: system-ui…`.

**Medidas y layout:**

- `--dc-ancho-max: 1280px`.
- `--dc-margen`: `20px` en celular y `clamp(40px, 5.5vw, 80px)` desde 992 px (`:765`).
- `--dc-sombra-panel: 0 24px 60px rgba(42,33,25,.25)`.
- Radios: 999px (botones, etiqueta), 8px (paneles, fotos de categorías), 6px (recuadros), 2px (folleto, nota) y 50% (logo, círculos).
- Textura: `--dc-arpillera: url("/fotos/arpillera-textura.jpg")`, `--dc-arpillera-tamano: 2000px auto`.

**Breakpoints:**

- El CSS propio usa **un solo** `min-width: 992px` (equivale a `lg` de Bootstrap 3 → hay que mapearlo a un breakpoint de Tailwind; el `lg` por defecto de Tailwind es 1024px, no 992).
- Además están `max-width: 767px` y `max-width: 991px` para la grilla flex, y el `col-sm-6` de Bootstrap actúa desde **768 px**.

**Escala tipográfica** (celular → escritorio):

| Elemento | Celular | Escritorio |
|---|---|---|
| h1 de la Portada | 42px | `clamp(48px, 4.7vw, 68px)` |
| h2 de sección | 34px | `clamp(40px, 3.9vw, 56px)` |
| h2 del cuadro de contacto | 28px | 38px |
| antetítulo (Caveat) | 26px | 32px |
| h3 de Categoría | 24px | 26px |
| número de día | 40px | 56px |
| bajada | 17px | 19px |
| body | 16px | 16px |
| etiqueta (uppercase, +1.2px) | 11px | 13px |

**Detalles que no son tokens pero hay que reproducir:**

- Container queries: `.dc-portada-imagen { container-type: inline-size }`, con `cqw` en `clamp()` para la nota y las polaroids.
- Posiciones y rotaciones en % del folleto (3°), de la nota (-6°) y de las 3 polaroids (-4°, 3°, -2.5°). Cambian en escritorio.
- `aspect-ratio`: 350/420 y 350/470 en celular, 560/640 en escritorio, 632/250 en categorías, 34/15 en polaroids.
- `scroll-behavior: smooth` y `section[id] { scroll-margin-top:16px }`.
- `a:focus-visible` con outline de 2px en el color de acento.
- Botón secundario con `box-shadow: inset 0 0 0 1.5px` en lugar de borde.

## 11. Comportamiento sin JavaScript

La Landing no tiene ningún `<script>` salvo el JSON-LD. La única "interacción" son los links con ancla (`#creaciones`, `#feria`, `#contacto`) y el scroll suave por CSS. La versión con o sin Feria se decide en el servidor en cada pedido.
