<?php

// Los textos de la hoja «Textos web» de catalogo.ods, limpios para la carga inicial (#46). Los aplica, una sola vez,
// app/bin/cargar-textos-web.php: solo completa lo vacío. Después se editan en el admin (Categorías y Contenido del sitio).
//
// Fuera de lo marcado, los textos están como en la planilla: texto plano, una línea en blanco separa párrafos y un
// salto de línea solo se muestra como salto dentro del párrafo. Las Categorías y Subcategorías van con su nombre en el
// sitio, no en mayúsculas como en la planilla.
//
// REVISAR: lo que se tocó o se duda. Lo aprueba la artesana antes de mergear.

return [
    'generales' => [
        // WEB-001, el texto de «Sobre mis creaciones». REVISAR: en el tercer y el quinto renglón hay dos espacios seguidos entre oraciones
        // («…no vuelven a repetirse.  Cuando…» y «…su propia identidad.  Las fotografías…»): ¿eran párrafos aparte?
        // Así como están, se ven como una sola oración seguida de la otra.
        'sobre' => <<<'TEXTO'
        Una forma de crear, muchas propuestas diferentes.

        Me gusta cambiar, experimentar y crear cosas nuevas. Por eso, muchos de mis productos se realizan en pequeñas cantidades y algunas creaciones no vuelven a repetirse.  Cuando quedan las últimas unidades de productos que ya no forman parte de mis nuevas propuestas, sus precios pueden tener bonificaciones especiales. Esto no se limita a la sección Oportunidades: también podés encontrar productos con precios bonificados dentro de las distintas secciones del catálogo.

        Cada producto de DICAS es elaborado artesanalmente, uno a uno, por lo que puede presentar pequeñas variaciones en color, forma, textura y terminación. Estas particularidades son propias del trabajo artesanal y hacen que cada pieza tenga su propia identidad.  Las fotografías son representativas de los productos. Aunque procuramos reproducir sus colores lo más fielmente posible, pueden existir pequeñas diferencias respecto al producto real, debido a la iluminación y a la configuración de cada pantalla.
        Algunas imágenes de personas o ambientaciones fueron creadas con IA para ilustrar el uso del producto, intentando que el mismo se viera lo más parecido posible al producto real.
        TEXTO,
        // WEB-002, la respuesta de la Pregunta frecuente «¿Cómo compro una creación?». REVISAR: son solo dos líneas (precios en pesos y que no hay envíos al exterior).
        'como_comprar' => <<<'TEXTO'
        Los precios son en pesos uruguayos.
        No se realizan envíos al exterior del Uruguay.
        TEXTO,
    ],
    'intros' => [
        // WEB-003. REVISAR: se sacó la nota interna del final: «Tema de disponibilidad de telas y que me puedan traer sus telas».
        [
            'categoria' => 'Accesorios',
            'subcategoria' => null,
            'intro' => <<<'TEXTO'
                En DICAS creamos accesorios a partir de materiales diversos, dando nueva vida a elementos que tienen su propia historia. Entre ellos, las corbatas ocupan un lugar especial: las transformamos en piezas originales y con identidad propia.
                TEXTO,
        ],
        // WEB-004
        [
            'categoria' => 'Accesorios',
            'subcategoria' => 'Fajines y cinturones',
            'intro' => <<<'TEXTO'
                El complemento versátil y atemporal para transformar cualquier look, desde el día a día hasta una ocasión especial.
                Confeccionados a mano, los fajines se presentan en dos versiones: realizados a partir de corbatas o con telas seleccionadas. Las corbatas utilizadas son mayoritariamente de seda, aunque algunos modelos son de otros materiales. En los fajines de tela, podés consultar las opciones disponibles o traer tu propia tela para crear una pieza a tu gusto.
                Cada fajín tiene características propias. Como las piezas se cortan y confeccionan individualmente, la disposición de los estampados puede variar, haciendo que cada uno sea único.
                TEXTO,
        ],
        // WEB-011
        [
            'categoria' => 'Accesorios',
            'subcategoria' => 'Con corbatas',
            'intro' => <<<'TEXTO'
                Las corbatas utilizadas para estas creaciones son mayoritariamente de seda, aunque algunos modelos pueden estar confeccionados con otros materiales. Por eso, los diseños y las texturas pueden variar de una pieza a otra.
                TEXTO,
        ],
        // WEB-013. REVISAR: en la planilla está en Prendedores, intercambiado con WEB-012 (este habla de collares).
        [
            'categoria' => 'Accesorios',
            'subcategoria' => 'Collares, gargantillas y pañuelos',
            'intro' => <<<'TEXTO'
                Entre nuestros collares encontrarás modelos realizados a partir de corbatas, mayoritariamente de seda, aunque algunas son de otros materiales. La variedad de estampados y texturas hace que cada pieza tenga su propia identidad.
                TEXTO,
        ],
        // WEB-012. REVISAR: en la planilla está en Collares, gargantillas y pañuelos, intercambiado con WEB-013
        // (este habla de prendedores).
        [
            'categoria' => 'Accesorios',
            'subcategoria' => 'Prendedores',
            'intro' => <<<'TEXTO'
                Algunos de nuestros prendedores están confeccionados a partir de corbatas, mayoritariamente de seda, aunque también utilizamos otros materiales. Cada corbata aporta sus propios colores y estampados, haciendo que cada pieza tenga un diseño particular.
                TEXTO,
        ],
        // WEB-007. REVISAR: en la planilla está en minúscula y sin punto («todos los portavelas vienen con una vela incluida»).
        [
            'categoria' => 'Decoración',
            'subcategoria' => 'Cemento',
            'intro' => <<<'TEXTO'
                Todos los portavelas vienen con una vela incluida.
                TEXTO,
        ],
        // WEB-008. REVISAR: igual que WEB-007, pasado a oración.
        [
            'categoria' => 'Decoración',
            'subcategoria' => 'Otros materiales',
            'intro' => <<<'TEXTO'
                Todos los portavelas vienen con una vela incluida.
                TEXTO,
        ],
        // WEB-006. REVISAR: casi igual a WEB-005 (Difusoras): suma la frase de los tallos. También habla del líquido
        // difusor, que parece ser solo de Difusoras.
        [
            'categoria' => 'Flores',
            'subcategoria' => 'Tela',
            'intro' => <<<'TEXTO'
                Cada flor es realizada artesanalmente, por lo que puede presentar pequeñas variaciones en su forma y tamaño. Las medidas indicadas son aproximadas y pueden variar ligeramente de una pieza a otra. Muchas tienen tallos de ramas naturales que varían un poco de largo.
                El líquido difusor de aroma, que se vende por separado y se consigue en comercios especializados en aromas y en droguerías.
                TEXTO,
        ],
        // WEB-005. REVISAR: casi igual a WEB-006 (Tela).
        [
            'categoria' => 'Flores',
            'subcategoria' => 'Difusoras',
            'intro' => <<<'TEXTO'
                Cada flor es realizada artesanalmente, por lo que puede presentar pequeñas variaciones en su forma y tamaño. Las medidas indicadas son aproximadas y pueden variar ligeramente de una pieza a otra.
                El líquido difusor de aroma, que se vende por separado y se consigue en comercios especializados en aromas y en droguerías.
                TEXTO,
        ],
        // WEB-010
        [
            'categoria' => 'Oportunidades',
            'subcategoria' => null,
            'intro' => <<<'TEXTO'
                En esta sección vas a encontrar propuestas a precios especialmente bonificados.
                Algunas son piezas únicas que no volveré a realizar; otras tienen pequeñas imperfecciones o detalles de terminación que no afectan su uso, pero que hacen que tengan un precio más conveniente.
                Cada producto tiene su propia historia y es una oportunidad para encontrar algo diferente a un precio especial.
                Las características particulares de cada pieza se indican en su descripción.
                TEXTO,
        ],
        // WEB-009 (Flores) no se carga: en la planilla es solo una nota interna, «(mejorar texto) explicar que pueden venir
        // con su florero y probar distintas flores». REVISAR: Flores queda sin intro hasta que la escriba la artesana.
    ],
];
