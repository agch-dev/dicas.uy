# Qué exporta Google Takeout de un álbum de Google Photos

Investigación para [#6](https://github.com/agch-dev/dicas.uy/issues/6) (parte del mapa [#4](https://github.com/agch-dev/dicas.uy/issues/4)).
Fecha: diciembre 2026.

**Contexto.** La creadora arma un álbum de Google Photos por Creación (unas 20 fotos) y escribe la metadata (Código, orden...) en la descripción de las fotos que tienen que aparecer en el Catálogo. Las fotos sin descripción se ignoran. Un script va a leer un export de Takeout para saber qué foto va con qué Creación y en qué orden.

## Cómo leer las fuentes

Google **no documenta** el formato interno de Takeout para Google Photos. Lo oficial cubre solo cómo pedir el export (zip/tgz, tamaño de los archivos, vencimiento) y las APIs. Todo lo que sigue sobre carpetas, nombres de JSON y campos sale de herramientas de la comunidad que leen Takeout a diario y lo documentan en su código y en sus tests. Cada afirmación lleva su etiqueta:

- **[Oficial]**: documentación de Google.
- **[Comunidad]**: código fuente o documentación de proyectos que procesan Takeout: [immich-go](https://github.com/simulot/immich-go), [GooglePhotosTakeoutHelper (GPTH)](https://github.com/TheLastGimbus/GooglePhotosTakeoutHelper) y su fork mantenido [GPTH Neo](https://github.com/Xentraxx/GooglePhotosTakeoutHelper_Neo), [PhotoStructure](https://photostructure.com/guide/albums/), [timeliner](https://github.com/mholt/timeliner/wiki/Data-Source:-Google-Photos).
- **[Sin confirmar]**: reportes sueltos o cosas que no pude verificar. Conviene probarlas con un export real.

Como el formato no está documentado, Google lo puede cambiar sin aviso, y ya lo hizo con los nombres de los JSON en 2024 ([timeliner](https://github.com/mholt/timeliner/wiki/Data-Source:-Google-Photos): "Google can change the Takeout archive format at any time").

## Resumen

1. **Cada álbum es una carpeta** con el nombre del álbum, dentro de `Takeout/Google Fotos/` (el nombre depende del idioma de la cuenta). Además hay carpetas por año (`Fotos de 2024` o similar) donde aparece la misma foto otra vez. [Comunidad]
2. **Cada foto trae un JSON al lado** con `title` (nombre original), `description` (la descripción que escribe la creadora), `photoTakenTime`, `creationTime`, GPS y más. El nombre de ese JSON es inestable: `foto.jpg.json`, `foto.jpg.supplemental-metadata.json`, versiones recortadas y números `(1)` en lugares raros. [Comunidad]
3. **El orden del álbum no se exporta.** Ningún JSON (ni el de la foto ni el del álbum) tiene posición dentro del álbum. Si el orden importa, tiene que estar escrito en la descripción. [Comunidad, por ausencia en todos los esquemas revisados]
4. **Las fotos editadas salen como un archivo extra** con sufijo localizado (`-editado`, `-editada`, `-ha editado`...), muchas veces sin JSON propio. La descripción queda en el JSON de la original. [Comunidad]
5. **El export se parte en varios zip** según el tamaño que elijas (hasta 50 GB). La foto y su JSON pueden quedar en zips distintos: hay que descomprimir todo junto antes de procesar. [Oficial + Comunidad]
6. **No hay alternativa por API para leer descripciones de la biblioteca.** Desde el 31 de marzo de 2025 la Library API solo deja leer lo que creó la propia app, y la Picker API no devuelve la descripción. [Oficial]

## 1. Estructura de carpetas

**[Comunidad]** Según la [documentación de immich-go](https://github.com/simulot/immich-go/blob/main/docs/misc/google-takeout.md):

- Las carpetas por año contienen todas las fotos de ese año.
- Cada álbum es una carpeta con el nombre del álbum. Adentro hay un JSON del álbum con su título (que puede estar vacío) y, "la mayoría de las veces", todas sus fotos.
- Las fotos de un álbum también aparecen en la carpeta del año.
- La papelera, la carpeta de Google Photos y los álbumes sin título tienen nombres en el idioma de la cuenta (`Sin título`, por ejemplo). Todos los álbumes sin título pueden caer en la misma carpeta, y ahí se pierde qué foto era de qué álbum.

Ejemplo real de un export (carpetas `1 anno fa`, `Photos from 2022` y el álbum `Amsterdam 2022` en una cuenta en italiano): la misma foto y su JSON aparecen en tres carpetas y repartidos en cinco zips distintos ([immich-go #380](https://github.com/simulot/immich-go/issues/380), citado en la misma doc).

**[Comunidad] Carpetas de álbum que solo tienen JSON.** GPTH Neo documenta que Takeout a veces exporta carpetas de álbum con los JSON pero sin las fotos, porque las fotos quedaron solo en la carpeta del año ([GPTH Neo #133](https://github.com/Xentraxx/GooglePhotosTakeoutHelper_Neo/issues/133); su [clasificador de carpetas](https://github.com/Xentraxx/GooglePhotosTakeoutHelper_Neo/blob/main/lib/steps/step_02_discover_media/services/takeout_folder_classifier_service.dart) trata igual como álbum una carpeta con solo JSON). El script tiene que poder buscar el archivo en las carpetas por año a partir del JSON del álbum.

**[Comunidad] Se pueden elegir álbumes.** Al pedir el export se puede seleccionar qué álbumes incluir ([timeliner](https://github.com/mholt/timeliner/wiki/Data-Source:-Google-Photos): "You can select which albums you want to include"). Así el export puede traer solo los álbumes de Creaciones. [Sin confirmar] si al elegir solo álbumes igual aparecen las carpetas por año.

### Nombres en español

| Cosa | Inglés | Español | Fuente |
| --- | --- | --- | --- |
| Carpeta raíz | `Google Photos` | `Google Fotos` | [Comunidad] GPTH Neo README ("`Google Photos`, `Google Fotos`, …") |
| Carpeta por año | `Photos from 2024` | `Fotos de 2024` o `Fotos del 2024` | [Comunidad] [constants.dart de GPTH Neo](https://github.com/Xentraxx/GooglePhotosTakeoutHelper_Neo/blob/main/lib/common/constants/constants.dart) acepta los dos |
| JSON del álbum | `metadata.json` | `metadatos.json` | [Comunidad] doc de immich-go |
| Papelera / Archivo | `Trash` / `Archive` | `Papelera` / `Archivo` | [Comunidad] constants.dart de GPTH Neo |
| Álbum sin título | `Untitled` | `Sin título` | [Comunidad] doc de immich-go |

El script no debería depender de estos nombres: mejor identificar el JSON del álbum por su contenido (tiene `title` y no tiene `photoTakenTime`, o viene envuelto en `albumData`) que por el nombre del archivo.

## 2. Nombres de los JSON de cada foto

**[Comunidad]** Son la parte más frágil. Las variantes conocidas:

| Caso | Foto | JSON |
| --- | --- | --- |
| Formato viejo | `IMG_1234.HEIC` | `IMG_1234.HEIC.json` |
| Formato nuevo (desde ~2024) | `IMG_1234.HEIC` | `IMG_1234.HEIC.supplemental-metadata.json` |
| Nombre largo, recortado | `nombre-muy-largo...jpg` | `nombre-muy-largo...jpg.supplemen.json`, `.supplemental-me.json`, `.supplementa.json`... |
| Nombre repetido en la misma carpeta | `IMG_3479(1).JPG` | `IMG_3479.JPG(1).json` o `IMG_3479.JPG.supplemental-metadata(1).json` |
| Editada | `IMG_1234-editado.jpg` | muchas veces **ninguno**; la metadata está en el JSON de la original |
| Archivo subido sin extensión | `20030616.jpg` | `20030616.json` |

Fuentes:

- **Recorte a 51 caracteres.** El nombre completo del JSON (con `.json`) se recorta a 51 caracteres. GPTH lo resolvió con `_shortenName`: "`'$filename.json'.length > 51`" ([json_extractor.dart](https://github.com/TheLastGimbus/GooglePhotosTakeoutHelper/blob/master/lib/date_extractors/json_extractor.dart)). GPTH Neo aplica el mismo límite al formato `supplemental-metadata` ([json_metadata_matcher_service.dart](https://github.com/Xentraxx/GooglePhotosTakeoutHelper_Neo/blob/main/lib/common/services/json_metadata_services/json_metadata_matcher_service.dart), "If the full name would exceed 51, try truncated variants"). Otros reportes hablan de 46 o 47 caracteres según cómo se cuente ([foro de ExifTool](https://exiftool.org/forum/index.php?msg=89337)).
- **`supplemental-metadata`.** GPTH Neo lo prueba primero: "Try supplemental-metadata format first — this is the format produced" por los exports actuales (mismo archivo). No hay anuncio oficial del cambio. Los reportes de usuarios lo ubican en 2024 ([foro de ExifTool](https://exiftool.org/forum/index.php?msg=89337)).
- **`(1)` cambiado de lugar.** "image(11).jpg -> image.jpg(11).json" (`_bracketSwap` en el json_extractor.dart de GPTH). Con el formato nuevo aparecen también `IMG_2367.HEIC.supplemental-metadata(1).json` y `IMG_2367.HEIC(1).supplemental-metadata.json` (comentarios del matcher de GPTH Neo). Ojo: el `(1)` significa "otro archivo con el mismo nombre en la misma carpeta", no una copia.
- **Editadas sin JSON.** "Edited images may not have corresponding JSON" (doc de immich-go, con ejemplo de `-modifié`).

**Consecuencia práctica:** emparejar foto y JSON por nombre de archivo exige una cascada de heurísticas, y aun así GPTH Neo marca algunos emparejamientos como inseguros (puede apuntar al JSON de otra foto, [GPTH Neo #139](https://github.com/Xentraxx/GooglePhotosTakeoutHelper_Neo/issues/139)). Para el Catálogo hay un atajo: **arrancar por los JSON que tienen `description`** (son pocos) y buscar su archivo, en vez de recorrer todas las fotos.

## 3. Campos del JSON

### JSON de cada foto

**[Comunidad]** Esquema según el [json.go de immich-go](https://github.com/simulot/immich-go/blob/main/adapters/googlePhotos/json.go), sus tests y los [tipos de revoco](https://pkg.go.dev/github.com/fulgidus/revoco@v0.1.5/metadata):

```json
{
  "title": "IMG_1559.HEIC",
  "description": "",
  "imageViews": "4",
  "creationTime":   { "timestamp": "1687792236", "formatted": "26 jun 2023, 15:10:36 UTC" },
  "photoTakenTime": { "timestamp": "1687792236", "formatted": "..." },
  "geoData":     { "latitude": 0.0, "longitude": 0.0, "altitude": 0.0, "latitudeSpan": 0.0, "longitudeSpan": 0.0 },
  "geoDataExif": { "...": "igual que geoData" },
  "people": [{ "name": "..." }],
  "url": "https://photos.google.com/photo/...",
  "googlePhotosOrigin": { "mobileUpload": { "deviceType": "IOS_PHONE" } },
  "favorited": true,
  "archived": false,
  "trashed": false
}
```

- `title`: el nombre **con el que se subió** a Google Photos. Puede ser distinto del nombre del archivo dentro del zip (doc de immich-go: "can be totally different of the image name in the archive").
- `description`: el texto que se escribe en "Agregar una descripción". Vacío (`""`) si no hay. Es el campo que lleva la metadata de la creadora. PhotoStructure también lo lee ("`.jpg.json` sidecars hold their own `title` and `description`").
- `photoTakenTime` / `creationTime`: segundos Unix como **string**, más una versión `formatted` en el idioma de la cuenta (no parsear esa). `photoTakenTime` a veces viene en `"0"` (json.go de immich-go: "PhotoTakenTime is always present, but sometimes it's nul").
- `favorited`, `archived`, `trashed`: solo aparecen si son verdaderos.
- **No hay** id estable de la foto ni del álbum ([timeliner](https://github.com/mholt/timeliner/wiki/Data-Source:-Google-Photos): "Takeout does not provide any IDs"). El único identificador es `url`, que [Sin confirmar] cambia o no entre exports.
- **No hay** campo de posición dentro del álbum.

### JSON del álbum (`metadatos.json`)

**[Comunidad]** Según los tests de immich-go y PhotoStructure:

```json
{
  "albumData": {
    "title": "ACC-001 Bolso de tela",
    "description": "",
    "access": "protected",
    "location": "",
    "date": { "timestamp": "1502439626", "formatted": "..." },
    "geoData": { "latitude": 0.0, "longitude": 0.0 }
  }
}
```

immich-go llama a ese formato con `albumData` "old albumJson" y también acepta la versión sin envolver (los mismos campos al primer nivel). Puede traer `enrichments` (textos y ubicaciones agregados al álbum). **No trae la lista de fotos ni su orden.**

## 4. Orden del álbum

**No se conserva.** Ninguna de las fuentes documenta un campo de orden: no está en el JSON de la foto, no está en el del álbum, y las herramientas de la comunidad no tienen lógica para reconstruirlo (GPTH Neo solo maneja pertenencia a álbumes en su [album_relationship_service](https://github.com/Xentraxx/GooglePhotosTakeoutHelper_Neo/blob/main/lib/common/services/media_services/album_relationship_service.dart)). El orden de los archivos en el zip tampoco sirve: el mismo archivo aparece en zips distintos con horas distintas (ejemplo de immich-go #380). Google tampoco lo menciona en la [ayuda de Takeout](https://support.google.com/accounts/answer/3024190?hl=es). [Comunidad, por ausencia; conviene confirmarlo con un export de prueba]

Los únicos órdenes que se pueden reconstruir son por `photoTakenTime` o `creationTime`. Si la creadora reordena a mano el álbum, ese orden se pierde.

## 5. Ediciones, HEIC, Live Photos y videos

- **Editadas.** Google Photos guarda la original y exporta la versión editada como otro archivo con sufijo **localizado**. Para español, las listas de la comunidad incluyen `-editado`, `-editada` y `-ha editado` ([extra_formats.dart de GPTH Neo](https://github.com/Xentraxx/GooglePhotosTakeoutHelper_Neo/blob/main/lib/common/constants/extra_formats.dart); el [extras.dart de GPTH](https://github.com/TheLastGimbus/GooglePhotosTakeoutHelper/blob/master/lib/extras.dart) solo tenía `-ha editado`). immich-go marca `-editado` como "sin confirmar". Hay otros sufijos que siempre están en inglés: `-effects`, `-smile`, `-mix`, `-collage`, `-animation`, `-motion`. [Comunidad] **Cuál sufijo usa una cuenta en español de Uruguay hoy queda [Sin confirmar]**: hay que verlo en un export real. En macOS los nombres con tilde pueden venir en NFD y no coincidir con una comparación simple (GPTH, [PR #247](https://github.com/TheLastGimbus/GooglePhotosTakeoutHelper/pull/247)).
- **HEIC.** Se exporta en el formato original: una foto de iPhone sale como `.HEIC`. Takeout no la convierte a JPG. El Catálogo va a necesitar convertirla. [Comunidad] (los nombres de ejemplo de todas las fuentes, como `IMG_1559.HEIC`)
- **Live Photos de iPhone.** Llegan como un `.HEIC` y un `.MP4` con el mismo nombre en la misma carpeta (GPTH Neo README: "arrive as a `.HEIC` file and a same-stem `.MP4` file"). A veces el MP4 no tiene JSON propio y comparte el del HEIC. [Comunidad]
- **Motion photos de Pixel.** Pueden venir como `.MP.jpg` o `.MP`. [Comunidad]
- **Videos.** Vienen como archivos aparte con su propio JSON. Los que Google no pudo leer van a una carpeta "Failed Videos" (doc de immich-go). [Comunidad]
- **Calidad.** Se exporta el archivo con la calidad con la que se subió ([timeliner](https://github.com/mholt/timeliner/wiki/Data-Source:-Google-Photos): "files uploaded in original quality"). [Comunidad] Las ediciones hechas en Google Photos quedan solo en el archivo `-editado`. La original no las tiene.

## 6. Cómo se parte en varios zip

**[Oficial]** [Cómo descargar tus datos de Google](https://support.google.com/accounts/answer/3024190?hl=es):

- Formato zip o tgz. Los tgz "can't have unicode characters in the file names": para nombres de álbum con tildes conviene zip.
- Elegís un tamaño máximo. "If the data you're downloading is larger than this size, multiple archives will be created." Para que se parta menos, la ayuda sugiere 50 GB.
- El archivo vence "in about 7 days" y se puede bajar 5 veces.
- Para Google Photos se pueden programar exports cada 2 meses durante un año, solo si Google Photos es el único producto elegido.

**[Comunidad]** La foto y su JSON pueden quedar en zips distintos (ejemplo de immich-go #380: el JSON en el `-003` y la foto en el `-004`). GPTH pide descomprimir todo y unir las carpetas `Takeout` antes de procesar. Un álbum de unas 20 fotos casi seguro entra en un solo zip de 2 GB, pero el script igual debería aceptar varios.

## 7. Alternativas a Takeout

- **Google Photos Library API: ya no sirve. [Oficial]** Desde el **31 de marzo de 2025** se eliminaron los scopes `photoslibrary.readonly`, `photoslibrary.sharing` y `photoslibrary`. "You can now only list, search, and retrieve albums and media items that were created by your app" ([updates](https://developers.google.com/photos/support/updates)). No se pueden leer los álbumes ni las descripciones que la creadora hace en la app.
- **Google Photos Picker API: no trae la descripción. [Oficial]** La usuaria elige fotos en una ventana de Google y la app recibe `PickedMediaItem` con `id`, `createTime`, `type` y `mediaFile` (`baseUrl`, `mimeType`, `filename`, `mediaFileMetadata`). No hay descripción ni álbum ([referencia de mediaItems](https://developers.google.com/photos/picker/reference/rest/v1/mediaItems)). Sirve para bajar fotos elegidas a mano, no para leer la metadata.
- **Data Portability API. [Oficial, sin confirmar para Photos]** Es la API para que una app pida una copia de los datos del usuario ([overview](https://developers.google.com/data-portability/user-guide/overview)). Exige verificación de la app, tiene restricciones por país, y no pude confirmar qué trae de Google Photos. Es demasiado pesada para este caso.
- **Library API con álbumes creados por la app. [Oficial, por deducción]** Si una app propia creara los álbumes y subiera las fotos (`photoslibrary.appendonly` y `.readonly.appcreateddata`), podría leerlos. Pero las fotos tienen que haberse subido con esa app, lo cual cambia el flujo de la creadora. Las descripciones agregadas después en la app de Google Photos, [Sin confirmar] si se ven por la API.

**Conclusión:** para leer descripciones escritas en Google Photos, Takeout es la única vía viable hoy.

## 8. Qué necesitaría una convención confiable

Lo siguiente no es una decisión: son los requisitos que salen de lo anterior, para que el ticket que defina la convención los tenga en cuenta.

1. **Todo lo que importa tiene que estar en la `description`.** No hay orden, no hay id estable, y el nombre del archivo y el de la carpeta pueden cambiar o venir localizados. El Código y el orden tienen que estar escritos en cada descripción.
2. **El orden tiene que ser explícito** (un número por foto, o "la primera es la portada"), porque el orden manual del álbum se pierde.
3. **El Código en cada descripción** hace que el álbum sea solo una ayuda para la creadora. Si el script usara el nombre del álbum, dependería de una carpeta que a veces viene vacía o duplicada.
4. **Un formato fácil de parsear y difícil de escribir mal**: un prefijo fijo (por ejemplo `ACC-001 #2`) o `clave: valor` por línea. Tiene que tolerar espacios, mayúsculas y saltos de línea del celular. Hay que definir qué pasa con una descripción que no respeta el formato: ignorarla o avisar.
5. **Decidir qué archivo usar cuando hay versión editada.** La descripción vive en el JSON de la original, pero la foto que la creadora ve en el álbum es la editada. Probablemente convenga publicar `-editado` cuando exista y tomar la metadata de la original, lo que obliga a emparejarlas por nombre.
6. **Tolerar los nombres raros de los JSON**: varias variantes de nombre, recorte a ~51 caracteres, `(1)` cambiado de lugar, foto y JSON en zips distintos, foto solo en la carpeta del año. Conviene arrancar por los JSON con `description` no vacía y buscar su archivo.
7. **Detectar duplicados**: la misma foto aparece en el álbum y en la carpeta del año con el mismo JSON. Hay que deduplicar por Código y orden, no por archivo.
8. **Convertir HEIC** (y decidir qué hacer con los MP4 de las Live Photos: ignorarlos parece lo natural).
9. **Validar con un export real** de una cuenta en español antes de cerrar la convención. Lo pendiente: nombres de carpetas y del JSON del álbum, sufijo de edición, si elegir solo álbumes trae también las carpetas por año, y si `url` es estable entre exports.
