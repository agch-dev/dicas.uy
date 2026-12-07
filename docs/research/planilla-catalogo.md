# Análisis de la planilla `catalogo.ods`

Investigación del ticket #5 (mapa #4). Describe qué trae la planilla y dónde choca con el modelo. **No decide el modelo**: deja hechos, opciones y preguntas para la artesana.

**Fuente:** `catalogo.ods` (generada con ONLYOFFICE 9.4), leída celda por celda desde `content.xml`. Se tuvieron en cuenta las filas y columnas repetidas, los saltos de línea dentro de una celda, las celdas combinadas o cubiertas (no hay), las fórmulas (no hay), los comentarios (no hay) y los fondos de color (hay uno solo, en Listado). Las referencias `R<n>` son números de fila de la planilla.

Vocabulario: la planilla dice *Sección/Subsección* y *producto*. Acá se usa **Categoría/Subcategoría** y **Creación** (ver `GLOSSARY.md`).

## Resumen

- Hay **156 Creaciones** en Productos, con 156 Códigos únicos y bien formados (`PREFIJO-NNN`). Ninguna fila es un placeholder vacío: todas tienen nombre y precio. **146 están completas**: descripción corta, descripción larga, medidas y precio. Las otras 10 tienen huecos. Seis son borradores `OPO-030…035`, que solo tienen nombre y precio.
- Productos, Clasificación y Fotografías se **relacionan por Código**. Clasificación y Fotografías cubren exactamente los mismos 156 Códigos y los nombres coinciden en las tres hojas.
- **El precio es texto libre** en las 156 filas, nunca un número: `$1500`, `$200 c/u`, `1: $450\n2: $850`, `Pack de 4: $350`, `A convenir según dificultad`. 115 son un precio simple y 41 no.
- **Fotografías está prácticamente vacía**: solo `ACC-001` tiene archivos (`f1, f2, f3, f4`).
- **Listado no tiene Códigos.** Es una lista de precios anterior (158 renglones agrupados por rubro) que no se puede cruzar de forma confiable con Productos. Su columna **`oport` está vacía en todas las filas**, así que no se puede inferir qué significa.
- No hay **celdas corridas** en Productos, Clasificación ni Fotografías: en cada fila los valores están en la columna que corresponde. Los problemas de calidad son de contenido: precios libres, huecos, dos textos web intercambiados y dos filas de Clasificación sin `Principal`.

## Hoja por hoja

### Estructura (30 filas de datos)

Define el árbol de Categorías y Subcategorías.

| Columna | Significado | Valores |
|---|---|---|
| `NIVEL` | Tipo de fila | `SECCIÓN` (8), `SUB-SECCIÓN` (22) |
| `sección padre` | Nombre de la Categoría, en mayúsculas | 8 Categorías |
| `código de sección` | Prefijo de Código | `ACC`, `DECO`, `FLOR`, `INF`, `MESA`, `UTIL`, `TEM`, `OPO` |
| `Subsección` | Nombre de la Subcategoría (vacío en las filas `SECCIÓN`) | 22 nombres |
| `Al seleccionar, muestra` | Qué se ve al entrar | `subsecciones` (en las 4 Categorías que tienen Subcategorías), `productos` (en las demás y en todas las Subcategorías) |
| `orden` | Orden dentro del nivel | Numérico: 1–8 para Categorías y 1–n dentro de cada Categoría |
| `visible` | Si se muestra | `si` (29), `no` (1: *Accesorios › Cuellos y puños*) |

Árbol, con la cantidad de filas de Clasificación que apunta a cada nodo:

- **ACCESORIOS** (ACC): Bolsos y carteras 5 · Fajines y cinturones 4 · Con corbatas 9 · Collares, gargantillas y pañuelos 12 · Prendedores 6 · Cuellos y puños **0** (`visible=no`) · Brazaletes y pulseras 1 · Caravanas 1 · Para la cabeza 1 · Sujetalentes 4 · Mascotas 1 · Otros 4
- **DECORACIÓN** (DECO): Cemento 27 · Textiles **0** · Otros materiales 6
- **FLORES** (FLOR): Tela 18 · Papel 2 · Otros materiales 2 · Difusoras 4
- **INFANTILES** (INF), sin Subcategorías: 9
- **MESA** (MESA), sin Subcategorías: 15
- **OBJETOS ÚTILES** (UTIL), sin Subcategorías: 24 (solo 3 como Clasificación principal)
- **TEMÁTICOS** (TEM): Navidad 11 · Pascua 3 · Otros **0**
- **OPORTUNIDADES** (OPO), sin Subcategorías: 33

Observaciones:
- Las Subcategorías no tienen un código propio. Se identifican por *(nombre de Categoría, nombre de Subcategoría)*, y hay nombres repetidos entre Categorías: «Otros» y «Otros materiales».
- Las demás hojas apuntan a las Categorías por su **nombre en mayúsculas** (`ACCESORIOS`), no por el código.
- Hay Subcategorías visibles sin ninguna Creación: *Decoración › Textiles* y *Temáticos › Otros*.

### Productos (156 filas de datos, 12 columnas)

| Columna | Significado (inferido) | Completitud y dominio |
|---|---|---|
| `prioridad` | Ver [prioridad y pronto](#prioridad-y-pronto) | 156/156. `1` (86), `2` (17), `3` (53). Numérico |
| `pronto` | Ver [prioridad y pronto](#prioridad-y-pronto) | 1/156: solo `ACC-001` = `si` |
| `CÓDIGO` | Código de la Creación | 156/156, únicos, formato `[A-Z]+-\d{3}` |
| `Nombre del producto` | Nombre | 156/156, todos distintos |
| `Descripción corta` | Bajada de una línea | 150/156 (26–166 caracteres) |
| `Descripción larga` | Texto de detalle | 148/156 (hasta 411 caracteres). 2 tienen saltos de línea |
| `Medidas` | Texto libre | 148/156. 5 tienen saltos de línea |
| `Precio (UYU)` | Precio, en texto | 156/156, siempre texto (ver [Precios](#precios)) |
| `Disponibilidad` | Stock o forma de venta | `Disponible` (144), `Por encargo` (11), `No Disponible` (1) |
| `Estado en el catálogo` | Publicación | `visible` (147), `borrador` (8), `no visible` (1) |
| `Destacado` | Para destacar en la web | `no` en las 156 filas: hoy no se usa |
| `Notas` | Notas internas | Vacía en las 156 filas |

**Códigos por prefijo:** ACC 38 · DECO 32 · OPO 32 · FLOR 22 · TEM 12 · INF 9 · MESA 8 · UTIL 3.
Faltan números en la secuencia: `DECO-007`, `DECO-012`, `DECO-034`, `UTIL-002`, `OPO-019`, `OPO-025` y `OPO-027`. Probablemente son Creaciones dadas de baja. Las filas no siempre siguen el orden del Código: `FLOR-022` está entre `FLOR-018` y `FLOR-019`, y `TEM-012` entre `TEM-004` y `TEM-005`. Las dos se agregaron después: en Listado eran una misma fila con otra Creación.

**Completitud** de los campos de contenido (descripción corta, descripción larga, medidas y precio):

- Completas: **146**.
- Sin descripción larga: `ACC-007` y `ACC-013`.
- Sin medidas: `OPO-028` y `OPO-029` (los dos son borradores).
- Solo nombre y precio: `OPO-030` a `OPO-035` (los seis son borradores).

**Disponibilidad × Estado × prioridad**: todas las Creaciones `borrador` son `Disponible` con prioridad 3. La única `No Disponible` (`DECO-021`) es también la única `no visible`. Las 11 `Por encargo` están visibles.

**Información estructurada que hoy está en texto libre:**
- **Medidas.** Mezcla formatos (`Aprox 24 x 38 cm`, `9 cm de diámetro`, `Entre 9 y 10 cm…`, `Largo regulable…`). A veces trae información que no es una medida: `FLOR-010` dice «22 cm y vienen en un sobre de papel kraft». A veces le falta la unidad: `INF-009` dice «28, 24 y 21 de diámetro». Hay medidas en varias líneas, como `DECO-011`, con una línea por variante de 4 y de 6 integrantes.
- **Pieza única.** Algunas descripciones largas lo dicen en el texto: `DECO-023` dice «Producto único. No se realizan reproducciones.».
- **Variantes.** `DECO-011` se llama «Family con base cemento. Hasta 5 integrantes.» y en Listado había otra fila para «Más de 5 integrantes» a $50 por integrante adicional. En Productos ese recargo no aparece.

### Precios

Hay 156 precios, todos como texto. Se dividen así:

| Forma | Cantidad | Ejemplos |
|---|---|---|
| Precio simple `$N` | 115 | `$1500` |
| Precio por unidad `$N c/u` | 9 | `FLOR-019 $200 c/u`, `MESA-003 $30 c/u` |
| Escalonado por cantidad (2 o más escalones) | 27 | `DECO-001 1: $450\n2: $850`, `FLOR-011 1: $60\n5 o más: $50 c/u`, `TEM-004 1: $180\n2: $300\n3: $420` |
| Solo pack (`N: $X` o `Pack de N: $X`) | 4 | `DECO-033 4: $420`, `MESA-005 6: $390`, `OPO-002 2: $180`, `MESA-007 Pack de 4: $350` |
| Sin precio | 1 | `INF-008 A convenir según dificultad` |

Inconsistencias dentro de los precios escalonados:
- **Separador**: casi siempre `N: $X`, pero `FLOR-022` y `TEM-012` usan `N x $X`.
- **Total o unitario**: en `1: $450\n2: $850` el `$850` es el total por 2. En `UTIL-003` (`1: $1500\n2: $1400 c/u`) el `$1400` es por unidad. En `FLOR-011` (`5 o más: $50 c/u`) es por unidad desde 5. Sin el sufijo `c/u` no siempre queda claro.
- **Rangos abiertos** («5 o más», «3 o más») mezclados con cantidades exactas.
- Hay espacios sobrantes antes del salto de línea, como en `1: $450 \n2: $850`.

Con `price DECIMAL(10,2)` del POC solo entran los 115 precios simples, y con algo de normalización los 9 `c/u`.

### Clasificación (202 filas de datos)

| Columna | Significado | Dominio |
|---|---|---|
| `CÓDIGO` | Código de la Creación | Los 156 de Productos, ni uno más ni uno menos |
| `Nombre del producto` | Copia del nombre | Coincide con Productos en todas las filas |
| `Sección` | Categoría (nombre en mayúsculas) | Las 8 de Estructura |
| `Subsección` | Subcategoría (vacía si la Categoría no tiene) | Las de Estructura. Ninguna fila apunta a una que no exista |
| `Principal` | Si es la Clasificación principal | `si` (154), `no` (46), vacío (2) |

- Cada Creación tiene **1 fila** (111 Creaciones), **2 filas** (44) o **3 filas** (1: `ACC-034`). No hay filas duplicadas.
- **Clasificación principal**: 154 Creaciones tienen exactamente una. **`ACC-037` y `ACC-038` no tienen ninguna**: su única fila tiene `Principal` vacío.
- **El prefijo del Código no siempre es la Categoría principal.** `OPO-004` tiene como principal *Temáticos › Navidad* y como secundaria *Oportunidades*. Al revés, `MESA-006` es de Mesa y también aparece como secundaria en *Oportunidades*. O sea que una Creación puede estar en Oportunidades sin tener prefijo `OPO`.
- Patrones de las clasificaciones secundarias: las Creaciones con corbata tienen como principal *Accesorios › Con corbatas* y como secundaria su tipo (Fajines, Collares, Prendedores…). *Objetos útiles* casi siempre es secundaria (21 de 24 filas). Las flores mecha tienen como principal *Flores › Difusoras* y como secundaria *Flores › Tela*.

### Fotografías (156 filas de datos)

| Columna | Completitud |
|---|---|
| `CÓDIGO`, `Nombre del producto` | 156/156, en el mismo orden que Productos |
| `Archivo` | 1/156: `ACC-001` → `f1, f2, f3, f4` (varios archivos en una celda, separados por coma) |
| `orden`, `Tipo`, `Visible`, `Notas` | 0/156 |

La hoja está armada pero sin datos. Se ve que la idea era una fila por Creación con varios archivos en una celda, aunque las columnas `orden`, `Tipo` y `Visible` sugieren que se pensó en una fila por foto. Además, el mapa ya decidió que las fotos salen de Google Photos y que la metadata va en la descripción de cada foto. Esta hoja tendría que alinearse con esa decisión o desaparecer.

### Listado (158 renglones de producto, sin Códigos)

Es una **lista de precios plana y anterior a Productos**. Cada renglón tiene `prioridad` (columna A, sin título), el nombre (B), `precio` (C) y `oport` (D). Los renglones están agrupados bajo títulos en mayúsculas que **no coinciden con las Categorías**: `ACCESORIOS`, `ASAS`, `CEMENTO`, `FLORES`, `INFANTILES`, `MESA`, `NAVIDAD`, `OBJETOS ÚTILES`, `VARIOS`, `OPORTUNIDADES DICAS` y `OPORTUNIDADES DICAS 2`.

- La **prioridad** solo está cargada en el bloque ACCESORIOS y muchas veces no coincide con la de Productos. Por ejemplo, Bandana tiene 3 en Listado y 1 en Productos.
- **`oport`** solo existe como título: **está vacía en todas las filas**.
- La única celda con color de fondo es la fila **R19** («Collar cuentas tela doble», en gris). En Productos esa Creación (`ACC-016`) es `Por encargo` y es la única de ese bloque del Listado que lo es. La otra de Accesorios, `ACC-036`, no figura en el Listado. Por eso el gris puede querer decir «no disponible / por encargo».
- En R198 dice «Total de productos= Renglones -33» con el valor **158**, cargado como número y no como fórmula. Productos tiene 156.
- Después del total (R210–R216) aparecen 7 renglones más, que no están en Productos: «Ramitas eucalipto arpillera», «Flores de lana», «Flores de tela y chala», «Flores de hojas secas», «Cuadro cubiertos antiguos en yeso», «Pelota rugby bebé» y «Almohadones Hogwarts». Parecen ideas o Creaciones pendientes.
- El precio está como **número** en 102 renglones, como **texto escalonado** en 56 (`1 x 450\n2 x 850`, `320 sola\n400 con frasco`, `(50 x c/adic.)`) y **vacío** en 9 (casi todo el bloque MESA).
- **Relación con Productos:** como no hay Código, solo se puede cruzar por nombre, y los nombres cambian: «Blackout auto» pasa a «Cortinita blackout para el auto» y «Perchero plegable para viaje» a «Colgador plegable para viaje». Hay renglones que en Productos se separaron en varias Creaciones: «Fajines OBI (Milano, Firenze y Venezia)» quedó como `ACC-019/020/021`, «Arbolitos cemento…\nGorritos rojos» como `TEM-004` y `TEM-012`, y «Flor mecha Hortensias 320 sola / 400 con frasco» como `FLOR-004` y `FLOR-005`. Algunos renglones aparecen en dos grupos y con precios distintos. Por ejemplo, «Sujeta cartas» vale `4 x 900` en INFANTILES y `4 x 800` en VARIOS.
- **Precios que cambiaron entre Listado y Productos** (con correspondencia clara por nombre). Muchas veces se perdió el escalón por cantidad:
  - Florero todo mimbre: `1 x 550 / 2 x 1000` → `DECO-002 $550`.
  - Fanal chico, Botellones, Pajaritos (los dos), Portavelas mini, donut y con yute, Angelitos, Almohadones lápices (`4 x 2500`), Flores grandes y XL con agapantos: en Listado tenían escalón y en Productos tienen solo el precio por unidad.
  - Portarreposeras: `2 x 1300 c/u` → `UTIL-003 2: $1400 c/u`.
  - Portavelas de lata: `3 x 500` → `OPO-021 3: $550`.
  - Corazones y estrellas: `3 o + 50` → `OPO-009 5 o más: $50 c/u`.
  - Maceteritos: `3 o + 80` → `OPO-016 3 o más: $90 c/u`.
  - Posavasos loto/mandala: `6 x 600` → `OPO-023 6: $800`.
  - Sujeta cartas personalizados: `1 x 350 / 4 x 1300` → `INF-008 A convenir según dificultad`.
  - Flores de hojas secas chatas: Productos suma el escalón `3: $500`.
- Hay Creaciones de Productos sin renglón en Listado, como `ACC-012` (Collar flor lienzo largo), `ACC-036` (Bandana para perros) y `ACC-038` (Collar estilo africano). Y hay renglones de Listado sin Creación en Productos, como «Pañuelos», «Individuales arpillera (set x 6)», «Tul para comidas», «Capillita» y «Topes sujeta puertas casitas».

**Conclusión sobre Listado:** sirve como historia o borrador de precios, pero no le aporta a la Importación ningún dato que Productos no tenga mejor. Además, sin Código no se puede cruzar de forma confiable.

### Textos web (13 textos)

| Columna | Dominio |
|---|---|
| `ID TEXTO` | `WEB-001` a `WEB-013` |
| `TÍTULO` | `Sobre nuestras creaciones`, `Cómo comprar` e `Introducción` (11) |
| `SECCIÓN` / `SUBSECCIÓN` | Nombre de Categoría o Subcategoría, o `—` si es un texto general |

Hay textos generales («Sobre nuestras creaciones» y «Cómo comprar»), introducciones de Categoría (Accesorios, Flores y Oportunidades) e introducciones de Subcategoría (Fajines y cinturones, Difusoras, Tela, Cemento, Otros materiales, Con corbatas, Collares… y Prendedores). Están escritos con saltos de párrafo. Problemas:
- **`WEB-012` y `WEB-013` están intercambiados.** El texto asignado a *Collares, gargantillas y pañuelos* habla de prendedores, y el asignado a *Prendedores* habla de collares.
- **Notas internas mezcladas con el texto publicable.** `WEB-003` termina con «Tema de disponibilidad de telas y que me puedan traer sus telas» y `WEB-009` es «(mejorar texto) explicar que pueden venir con su florero…».
- **Textos duplicados o en borrador.** `WEB-005` y `WEB-006` son casi iguales. Los dos (incluido el de *Tela*) mencionan el líquido difusor. `WEB-007` y `WEB-008` son una sola frase en minúscula.
- «Cómo comprar» tiene solo dos líneas: precios en pesos uruguayos y que no hay envíos fuera de Uruguay.

## Relaciones entre hojas

```
Estructura (Categoría[nombre, código] → Subcategoría[nombre])
     ▲ por NOMBRE de Categoría/Subcategoría
     │
Clasificación (Código, Categoría, Subcategoría, Principal)  ── N filas por Código
     │ por Código
Productos (Código, …)  ── 1 fila por Código
     │ por Código
Fotografías (Código, Archivo, …)  ── 1 fila por Código (vacía)

Textos web  ── por NOMBRE de Categoría/Subcategoría (o «—»)
Listado     ── sin clave. Solo se puede cruzar por nombre aproximado
```

En las tres hojas que tienen Código, los Códigos y los nombres son exactamente los mismos. El nombre está copiado en Clasificación y en Fotografías, y si se edita en un solo lugar puede quedar distinto.

## prioridad y pronto

La planilla no lo explica. Lo que sigue es lo que se puede inferir de los datos:
- **`pronto`** (en Uruguay, «pronto» es «listo»). La marca `si` aparece **solo en `ACC-001`**, que también es **la única Creación con fotos cargadas** en Fotografías. Lo más probable es que signifique «terminada y lista para publicar»: datos y fotos completos.
- **`prioridad`** (1/2/3). Todas las Oportunidades tienen 2 o 3 (29 de 32 tienen 3) y los 8 borradores tienen 3. Las Creaciones principales de cada Categoría tienen casi todas 1: UTIL 3/3, TEM 9/12, DECO 24/32 y ACC 28/38. Parece un **orden de trabajo** (qué cargar o fotografiar primero) o un **orden de importancia para mostrar**. No se puede saber cuál de los dos.
- **`oport`** (Listado): no hay ningún valor. Por el nombre, podría marcar candidatas a Oportunidades o precios rebajados, pero los datos no lo confirman.

## Productos frente al esquema del POC

`app/migrations/001_products.sql` tiene `products(id, slug, name, description, price DECIMAL(10,2), created_at, updated_at)` y `product_images(product_id, filename, position)`.

| Planilla | POC | Brecha |
|---|---|---|
| `CÓDIGO` | — (hay `slug` e `id`) | Falta el Código, que es la clave de la Importación y de las fotos |
| `Nombre del producto` | `name` | OK |
| `Descripción corta` + `Descripción larga` | `description` (una sola) | Faltan dos campos de texto |
| `Medidas` | — | Falta (texto libre de varias líneas) |
| `Precio (UYU)` | `price DECIMAL` | Entran 115 de 156. Los escalonados, packs, `c/u` y «a convenir» no entran |
| `Disponibilidad` | — | Falta (3 valores) |
| `Estado en el catálogo` | — | Falta (visible / borrador / no visible) |
| `Destacado` | — | Falta (hoy siempre `no`) |
| `prioridad`, `pronto`, `Notas` | — | Faltan (son de uso interno) |
| Clasificación (N por Creación + principal) | — | No hay tablas de Categoría, Subcategoría ni de la relación de muchos a muchos |
| Estructura (orden, visible, «muestra») | — | Faltan |
| Fotografías (`orden`, `Tipo`, `Visible`) | `product_images.position` | `position` sirve para `orden`. Faltan tipo, visible y descripción |
| Textos web | — | Faltan (ver «Not yet specified» del mapa) |
| Historial de Cambios | `created_at` y `updated_at` | Falta (ya está decidido en el mapa) |

## Opciones que surgen (para los tickets de decisión)

Son opciones para discutir, no recomendaciones:

- **Precio.** (a) Texto libre tal cual, solo para mostrar. (b) Un precio base numérico más un texto de escalones. (c) Una lista estructurada de escalones *(cantidad mínima, precio, total o unitario)*. (d) Que la artesana normalice la planilla con un formato fijo. Hay que decidir qué hacer con «A convenir».
- **Clasificación.** Una tabla de muchos a muchos con una marca de principal. Además, hay que decidir si el prefijo del Código se trata solo como identificador (por el caso de `OPO-004`) o si tiene que coincidir con la Categoría principal.
- **Oportunidades.** ¿Es una Categoría más dentro de la Clasificación, como hoy, o es un atributo de la Creación, como un precio rebajado? Hoy pasan las dos cosas: hay Creaciones con prefijo `OPO` y hay Creaciones de otras Categorías clasificadas como secundarias en Oportunidades.
- **Identidad de Subcategoría.** Hoy se identifica por *(Categoría, nombre)*. Se le puede dar un código propio o un slug.
- **Qué hojas se importan.** Las candidatas son Estructura, Productos y Clasificación. Textos web probablemente va aparte, porque es contenido editable. Listado se puede ignorar. Fotografías se puede reemplazar por Takeout.
- **Validaciones de la Importación** que estos datos ya exigen:
  - Código con formato válido y único.
  - Exactamente una Clasificación principal por Creación (hoy fallan `ACC-037` y `ACC-038`).
  - Categoría y Subcategoría que existan en Estructura.
  - Dominio cerrado para Disponibilidad y Estado.
  - Avisar si hay campos vacíos en Creaciones visibles (`ACC-007` y `ACC-013` son visibles y no tienen descripción larga).

## Preguntas para la artesana

1. ¿Qué significan **`prioridad`** (1/2/3) y **`pronto`**? ¿Son solo para tu organización o algo de eso se ve en la web (orden, destacados)?
2. ¿Qué ibas a poner en **`oport`** del Listado? ¿El **Listado** se sigue usando o quedó reemplazado por Productos?
3. **Precios escalonados**: en `1: $450 / 2: $850`, ¿el segundo valor es el total por 2? En `UTIL-003 2: $1400 c/u`, ¿es por unidad? ¿Te sirve escribirlos siempre con un mismo formato?
4. Hay escalones del Listado que no pasaron a Productos (Florero todo mimbre `2 x 1000`, Fanal chico `2 x 650`, Almohadones lápices `4 x 2500`…). ¿Los sacaste a propósito? ¿Qué precio vale?
5. `ACC-037` y `ACC-038` no tienen Clasificación principal. ¿Cuál les corresponde?
6. `OPO-004` tiene como principal *Temáticos › Navidad*. ¿Es una Oportunidad o una Creación de Navidad que también aparece en Oportunidades? ¿Qué quiere decir el prefijo del Código?
7. ¿Las Creaciones de **Oportunidades** tienen un precio anterior o un descuento que convenga mostrar, o el precio que figura ya es el rebajado?
8. **Textos web**: ¿`WEB-012` y `WEB-013` están intercambiados? ¿Las frases entre paréntesis o al final (`WEB-003`, `WEB-009`) son notas para vos?
9. **Fotografías**: con las fotos de Google Photos y la descripción en cada foto, ¿esta hoja sigue teniendo sentido? ¿Qué querías decir con `Tipo` (principal, ambientación, foto con IA…)?
10. *Cuellos y puños* está oculta y vacía, y *Decoración › Textiles* y *Temáticos › Otros* están visibles pero vacías. ¿Las Subcategorías sin Creaciones se tienen que ver en la web?
11. ¿Las **Medidas** siempre van a ser texto libre, o te interesa separar alto, ancho y diámetro?
12. ¿Se va a usar **`Destacado`**? Hoy está en `no` para todas.
13. Los renglones que están después del total en Listado (Flores de lana, Pelota rugby bebé, Almohadones Hogwarts…), ¿son Creaciones que vas a cargar?
