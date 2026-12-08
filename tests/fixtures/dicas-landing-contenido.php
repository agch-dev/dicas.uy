<?php
/*
 * =====================================================================
 *  CONTENIDO DE LA PÁGINA DE DICAS
 * =====================================================================
 *
 *  Acá están TODOS los textos, fechas, fotos y datos de contacto.
 *  Para cambiar algo de la página, cambiás este archivo y nada más.
 *
 *  Reglas para no romper nada (leé COMO-EDITAR.md si tenés dudas):
 *
 *   1. Cambiá solo lo que está ENTRE COMILLAS SIMPLES: 'así'.
 *   2. Si tu texto lleva un apóstrofo (') escribilo así: \'
 *   3. Cada línea termina con una coma. No la borres.
 *   4. Lo que empieza con // es un comentario: es para vos, no se ve
 *      en la página.
 *
 *  Las fotos se escriben con su ruta en el servidor, por ejemplo
 *  '/fotos/ban_acc.jpg'.
 *  Los íconos se escriben con su nombre, por ejemplo 'gift'. Tienen que
 *  existir en la carpeta /iconos (ver COMO-EDITAR.md).
 * =====================================================================
 */

return [

    // -----------------------------------------------------------------
    //  ¿QUÉ VERSIÓN DE LA PÁGINA SE MUESTRA?
    // -----------------------------------------------------------------
    //  'auto'      → la página cambia sola: muestra la feria hasta el
    //                último día de la feria (inclusive) y al día
    //                siguiente pasa a la versión "sin feria".
    //  'feria'     → muestra siempre la versión con feria.
    //  'sin feria' → muestra siempre la versión sin feria.
    'modo' => 'auto',


    // -----------------------------------------------------------------
    //  DATOS GENERALES (lo que ve Google y lo que aparece al compartir
    //  el link por WhatsApp o Instagram)
    // -----------------------------------------------------------------
    'sitio' => [
        'url'         => 'https://dicas.uy',
        'nombre'      => 'DICAS',
        'titulo'      => 'DICAS · Creaciones artesanales hechas a mano en Montevideo',
        'descripcion' => 'Accesorios, flores, cemento, objetos útiles, infantiles y temáticos hechos a mano en Montevideo. Encargos a medida por WhatsApp e Instagram.',
        // Foto que aparece al compartir el link cuando NO hay feria.
        // (Durante la feria se usa el folleto de la feria.)
        'foto_compartir' => '/fotos/ban_flor.jpg',
    ],


    // -----------------------------------------------------------------
    //  CONTACTO
    // -----------------------------------------------------------------
    'contacto' => [
        // Usuario de Instagram, sin la @.
        'instagram' => 'dicas.uy',
        // Número de WhatsApp con código de país (598), sin el 0 inicial,
        // sin espacios ni +.
        'whatsapp_numero' => '59898796918',
        // Cómo se muestra el teléfono en la página.
        'telefono_visible' => '098 796918',
        // Mensaje que ya aparece escrito cuando alguien toca un botón
        // de WhatsApp. Lo pueden cambiar antes de mandarlo.
        'whatsapp_mensaje' => '¡Hola! Vi la página de DICAS y quería consultarte por ',
        // Zona que aparece en el pie de página.
        'zona' => 'Malvín, Montevideo',
    ],


    // -----------------------------------------------------------------
    //  MENÚ DE ARRIBA
    // -----------------------------------------------------------------
    //  "Feria" solo aparece en la versión con feria.
    'menu' => [
        'creaciones' => 'Creaciones',
        'feria'      => 'Feria 2026',
        'contacto'   => 'Contacto',
    ],


    // -----------------------------------------------------------------
    //  LA FERIA
    // -----------------------------------------------------------------
    //  Para la feria del año que viene: cambiá las fechas en 'dias' y
    //  revisá todos los textos de esta sección y de 'portada_feria'.
    'feria' => [
        'nombre' => 'Feria Navideña 2026',

        // Un renglón por día. Fecha en formato AÑO-MES-DÍA y horas en
        // formato 24 hs ('17:00', '19:30'...).
        // El nombre del día ("Viernes") y del mes ("noviembre") se
        // escriben solos a partir de la fecha.
        'dias' => [
            ['fecha' => '2026-11-20', 'abre' => '17:00', 'cierra' => '20:00'],
            ['fecha' => '2026-11-21', 'abre' => '11:00', 'cierra' => '20:00'],
            ['fecha' => '2026-11-22', 'abre' => '11:00', 'cierra' => '19:00'],
        ],

        'direccion' => 'Yacó 1478 esq. Almería',
        'barrio'    => 'Malvín, Montevideo',
        // Link de Google Maps. Si lo dejás vacío ('') se arma solo con
        // la dirección y el barrio de arriba.
        'mapa_url'  => 'https://maps.app.goo.gl/D57WLyyS19YztY8N6',

        // Folleto de la feria (se ve en la portada y al compartir el link).
        'folleto'       => '/fotos/Feria2026_posteo.png',
        'folleto_texto' => 'Folleto de la Feria Navideña 2026 de DICAS',
        // Papelito escrito a mano arriba del folleto. Dejalo vacío ('')
        // para que no aparezca.
        'nota_a_mano' => '¡hay sorteo! ★',

        // Textos de la sección de la feria.
        'antetitulo' => 'Próximo encuentro',
        'titulo'     => 'Feria Navideña 2026',
        'boton_mapa'    => 'Abrir en Google Maps',
        'boton_agendar' => 'Agendar',

        // Lista de cosas lindas de la feria. Podés agregar o sacar
        // bloques enteros (desde [ hasta ],).
        // Si escribís un usuario de Instagram con @ (por ejemplo
        // @decomar.uy), se convierte solo en un link a su perfil.
        'extras' => [
            [
                'icono'  => 'credit-card',
                'titulo' => 'Efectivo, transferencia o MercadoPago',
                'texto'  => 'Pagá como te quede más cómodo.',
            ],
            [
                'icono'  => 'gift',
                'titulo' => 'Sorteo entre asistentes',
                'texto'  => '¡Si me seguís en Instagram tenés doble chance!',
            ],
            [
                'icono'  => 'sparkles',
                'titulo' => 'Artesana invitada: @decomar.uy',
                'texto'  => 'Más propuestas hechas a mano para regalar.',
            ],
        ],
    ],


    // -----------------------------------------------------------------
    //  PORTADA (lo primero que se ve) — VERSIÓN CON FERIA
    // -----------------------------------------------------------------
    'portada_feria' => [
        // Etiqueta chiquita arriba del título. Vacía ('') no se muestra.
        'etiqueta'  => 'Feria Navideña · 20, 21 y 22 de noviembre',
        'titulo'    => 'Creaciones hechas a mano, para descubrir en persona.',
        'bajada'    => 'Accesorios, flores, cemento, textiles, deco, objetos útiles, materas personalizables y muchas cosas más. Vení a regalarte y a solucionar tus compras navideñas con tiempo.',
        'boton_principal'  => 'Saber más de la feria',
        'boton_secundario' => 'Ver creaciones',
        // Los dos datos con ícono debajo de los botones.
        'datos' => [
            ['icono' => 'calendar', 'principal' => 'Vie 20 a dom 22', 'secundario' => 'de noviembre'],
            ['icono' => 'map-pin',  'principal' => 'Yacó 1478',       'secundario' => 'esq. Almería, Malvín'],
        ],
    ],


    // -----------------------------------------------------------------
    //  PORTADA — VERSIÓN SIN FERIA
    // -----------------------------------------------------------------
    'portada_sin_feria' => [
        // Etiqueta chiquita arriba del título. Vacía ('') no se muestra.
        'etiqueta'  => '',
        'titulo'    => 'Accesorios, flores y más, con identidad propia.',
        'bajada'    => 'Accesorios, flores, cemento, textiles, deco, objetos útiles y muchas cosas más. Elegí entre lo que ya está hecho o encargá tu pedido a medida.',
        'boton_principal'  => 'Ver creaciones',
        'boton_secundario' => 'Comunicate por WhatsApp',
        'datos' => [
            ['icono' => 'palette', 'principal' => 'Encargos a medida',  'secundario' => 'colores y telas a elección'],
            ['icono' => 'gift',    'principal' => 'Ideas para regalar', 'secundario' => 'para cada fecha especial'],
        ],
        // Las tres fotos tipo polaroid. 'texto' es lo escrito a mano abajo.
        'polaroids' => [
            ['foto' => '/fotos/ban_flor.jpg', 'texto' => 'Flores'],
            ['foto' => '/fotos/ban_acc.jpg',  'texto' => 'Accesorios'],
            ['foto' => '/fotos/ban_cem2.jpg', 'texto' => 'Cemento'],
        ],
        // Franja que avisa que la feria vuelve.
        'aviso_feria'        => 'La Feria Navideña vuelve en noviembre.',
        'aviso_feria_bajada' => 'Seguime en Instagram para enterarte primero de las fechas →',
    ],


    // -----------------------------------------------------------------
    //  CREACIONES (las categorías con foto)
    // -----------------------------------------------------------------
    'creaciones' => [
        'antetitulo' => 'Dicas y sus productos',
        'titulo'     => 'Un poco de todo, hecho por mí.',
        'intro'      => 'Cada material abre una nueva posibilidad de crear. Elegí entre lo que ya está hecho o encargá tu pieza en los colores que quieras.',

        // Una categoría por bloque. Se muestran de a dos por fila, en
        // este orden. Las fotos se ven mejor si son apaisadas, como las
        // actuales (632 × 250 píxeles).
        'categorias' => [
            [
                'nombre' => 'Accesorios',
                'texto'  => 'Collares, gargantillas, corbatas, bolsos, prendedores, carteras, bandanas y sujetalentes.',
                'foto'   => '/fotos/ban_acc.jpg',
            ],
            [
                'nombre' => 'Flores',
                'texto'  => 'De tela, de papel y con elementos naturales, en los colores que elijas.',
                'foto'   => '/fotos/ban_flor.jpg',
            ],
            [
                'nombre' => 'Objetos útiles',
                'texto'  => 'Soportes para cartas, colgadores de viaje, blackout para el auto, porta tés y portareposeras.',
                'foto'   => '/fotos/ban_obj.jpg',
            ],
            [
                'nombre' => 'Cemento',
                'texto'  => 'Portavelas, floreros, adornos, topes de puerta, posavasos y borlas.',
                'foto'   => '/fotos/ban_cem2.jpg',
            ],
            [
                'nombre' => 'Infantiles',
                'texto'  => 'Almohadones, deco y soportes para cartas pensados para los más chicos.',
                'foto'   => '/fotos/ban_ninos.jpg',
            ],
            [
                'nombre' => 'Temáticos',
                'texto'  => 'Navidad, Pascuas y otras fechas especiales para decorar y regalar.',
                'foto'   => '/fotos/ban_navi.jpg',
            ],
        ],

        // Cierre de la sección, que invita a ver todo en Instagram.
        // El usuario de Instagram se pone solo (es el de 'contacto').
        'mas_antetitulo' => '…y hay mucho más',
        'mas_texto'      => 'Esto es solo una muestra. El catálogo completo, con todo lo disponible y las novedades, está en Instagram.',
        'mas_boton'      => 'Ver catálogo completo',
    ],


    // -----------------------------------------------------------------
    //  CUADRO DE CONTACTO (abajo de todo, antes del pie)
    // -----------------------------------------------------------------
    'cuadro_contacto' => [
        'antetitulo_feria'     => '¿No podés venir a la feria?',
        'antetitulo_sin_feria' => '¿No pudiste venir a la feria?',
        'titulo' => 'Escribime y lo coordinamos.',
        'texto'  => 'Encargos y colores personalizados: respondo por WhatsApp e Instagram.',
        // El número de teléfono se agrega solo al final de este texto.
        'boton_whatsapp' => 'WhatsApp',
    ],


    // -----------------------------------------------------------------
    //  PIE DE PÁGINA
    // -----------------------------------------------------------------
    'pie' => [
        'frase'   => 'Accesorios, flores y más.',
        'lugar'   => 'Montevideo, Uruguay',
        // El año (© 2026, © 2027...) se pone solo adelante.
        'derechos' => 'DICAS · Creaciones artesanales con identidad propia',
    ],

];
