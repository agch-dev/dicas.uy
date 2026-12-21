<?php

declare(strict_types=1);

namespace Tests\Landing;

use App\Landing\Formulario;
use App\Landing\Validacion;

/** Un documento de contenido de la landing válido, para partir de él en los tests. */
final class DocumentoDePrueba
{
    public static function valido(): array
    {
        return [
            'modo' => 'auto',
            'sitio' => [
                'titulo' => 'DICAS · Creaciones artesanales hechas a mano en Montevideo',
                'descripcion' => 'Accesorios, flores y más.',
                'foto_compartir' => 'ban-flor',
            ],
            'feria' => [
                'titulo' => 'Feria Navideña',
                'dias' => [
                    ['fecha' => '2026-11-20', 'abre' => '17:00', 'cierra' => '20:00'],
                    ['fecha' => '2026-11-21', 'abre' => '11:00', 'cierra' => '20:00'],
                ],
                'calle' => 'Yacó 1478',
                'esquina' => 'Almería',
                'barrio' => 'Malvín',
                'mapa_url' => '',
                'folleto' => 'folleto',
                'folleto_texto' => 'Folleto de la Feria',
                'nota_a_mano' => '',
                'antetitulo' => 'Próximo encuentro',
                'extras' => [['icono' => 'gift', 'titulo' => 'Sorteo', 'texto' => 'Entre asistentes.']],
            ],
            'portada_feria' => ['titulo' => 'Creaciones hechas a mano.', 'bajada' => 'Vení a la Feria.'],
            'portada_sin_feria' => [
                'etiqueta' => '',
                'titulo' => 'Accesorios, flores y más.',
                'bajada' => 'Encargá tu pedido.',
                'datos' => [
                    ['icono' => 'palette', 'principal' => 'Encargos a medida', 'secundario' => 'colores a elección'],
                    ['icono' => 'gift', 'principal' => 'Ideas para regalar', 'secundario' => 'para cada fecha'],
                ],
                'polaroids' => [
                    ['foto' => 'ban-flor', 'texto' => 'Flores'],
                    ['foto' => 'ban-acc', 'texto' => 'Accesorios'],
                    ['foto' => 'ban-cem2', 'texto' => 'Cemento'],
                ],
                'aviso_feria' => 'La Feria vuelve en noviembre.',
                'aviso_feria_bajada' => 'Seguime en Instagram.',
            ],
            'sobre' => [
                'antetitulo' => 'de mi taller a tus manos',
                'titulo' => 'Sobre mis creaciones',
                'texto' => "Cada pieza es única.\n\nLas fotos son representativas.",
            ],
            'creaciones' => [
                'antetitulo' => 'Dicas y sus productos',
                'titulo' => 'Un poco de todo, hecho por mí.',
                'intro' => 'Cada material abre una posibilidad.',
                'categorias' => [['categoria' => 'accesorios', 'texto' => 'Collares y bolsos.']],
                'mas_antetitulo' => '…y hay mucho más',
                'mas_texto' => 'Esto es solo una muestra.',
                'mas_boton' => 'Ver catálogo completo',
            ],
            'cuadro_contacto' => [
                'antetitulo_feria' => '¿No podés venir a la feria?',
                'antetitulo_sin_feria' => '¿No pudiste venir a la feria?',
                'titulo' => 'Escribime y lo coordinamos.',
                'texto' => 'Encargos y colores personalizados: respondo por WhatsApp e Instagram.',
            ],
            'encabezado_preguntas' => ['antetitulo' => '¿tenés dudas?'],
            'preguntas' => [
                ['pregunta' => '¿Cómo compro una creación?', 'respuesta' => "Consultá por WhatsApp.\n\nCoordinamos el pago."],
                ['pregunta' => '¿Hacen envíos?', 'respuesta' => 'A todo el país.'],
            ],
            'catalogo' => [
                'antetitulo' => 'Piezas hechas a mano, una por una.',
                'intro' => 'Elegí lo que te guste y escribime.',
                'oportunidades' => 'Piezas para liberar',
                'ayuda_whatsapp' => 'Escribime para coordinar.',
                'ayuda_sin_stock' => 'Ahora no hay, pero escribime.',
                'entrega' => 'Retiro en Malvín o envío a todo el país',
                'artesanal' => 'Cada pieza es artesanal y puede variar',
                'fotos_con_ia' => 'Algunas fotos están hechas con IA.',
                'whatsapp_creacion' => '¡Hola! Me interesa *{nombre}* ({codigo}): {link}',
                'whatsapp_sin_stock' => '¡Hola! ¿Va a volver a haber *{nombre}* ({codigo})? {link}',
                'sin_resultados_titulo' => '¿Tenés algo en mente?',
                'sin_resultados_texto' => 'Contame qué buscás.',
            ],
            'pie' => ['titulo' => 'Accesorios, flores y más.', 'lema' => 'Creaciones artesanales con identidad propia'],
        ];
    }

    /** El documento como se guardaba antes de que los textos del sitio y los nuevos del Catálogo fueran editables */
    public static function sinTextosDelSitio(): array
    {
        $documento = self::valido();
        unset($documento['encabezado_preguntas'], $documento['pie'], $documento['sitio']['titulo']);
        unset($documento['creaciones']['antetitulo'], $documento['creaciones']['titulo']);
        unset($documento['cuadro_contacto']['titulo'], $documento['cuadro_contacto']['texto']);
        $documento['catalogo'] = array_intersect_key(
            $documento['catalogo'],
            array_flip(['entrega', 'fotos_con_ia', 'whatsapp_creacion', 'whatsapp_sin_stock']),
        );

        return $documento;
    }

    /** El documento válido con ese modo y la Feria y la Portada con Feria vacías: con `sin feria`, también es válido */
    public static function conFeriaVacia(string $modo = 'sin feria'): array
    {
        // Formulario arma cada sección con Validacion::ESQUEMA: sin nada enviado, textos vacíos y listas sin filas
        $vacio = Formulario::documento([]);
        $documento = ['modo' => $modo] + self::valido();
        foreach (Validacion::SOLO_CON_FERIA as $seccion) {
            $documento[$seccion] = $vacio[$seccion];
        }

        return $documento;
    }
}
