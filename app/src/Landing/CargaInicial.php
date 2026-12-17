<?php

declare(strict_types=1);

namespace App\Landing;

use Closure;

/**
 * Pasa el contenido.php de dicas-landing al documento de contenido de la landing. Se usa una sola vez,
 * desde app/bin/cargar-contenido-landing.php.
 */
final class CargaInicial
{
    private const FOTOS_URL = 'https://dicas.uy';

    /** El texto de «Sobre mis creaciones» no está en contenido.php: lo carga después la de los textos web */
    public const VACIOS = ['sobre.texto'];

    /**
     * "/fotos/ban_acc.jpg" → "https://dicas.uy/fotos/ban_acc.jpg". Solo acepta rutas de /fotos/,
     * así el script no baja nada de otro lado aunque contenido.php traiga otra cosa.
     * @throws \InvalidArgumentException
     */
    public static function urlDeFoto(string $ruta): string
    {
        if (!str_starts_with($ruta, '/fotos/') || str_contains($ruta, '@') || str_contains($ruta, '..') || str_contains($ruta, '://')) {
            throw new \InvalidArgumentException("La foto «{$ruta}» no es una ruta de /fotos/");
        }

        return self::FOTOS_URL . $ruta;
    }

    /**
     * @param Closure(string $ruta, bool $conJpg): string $importarImagen recibe la ruta vieja ("/fotos/ban_acc.jpg")
     *        y devuelve el nombre base de la imagen procesada. Se llama una vez por imagen.
     */
    public static function convertir(array $viejo, Closure $importarImagen, string $ciudad): array
    {
        // El folleto y la foto para compartir son og:image, así que también van en JPG
        $conJpg = [$viejo['sitio']['foto_compartir'], $viejo['feria']['folleto']];
        $importadas = [];
        $imagen = function (string $ruta) use ($importarImagen, $conJpg, &$importadas): string {
            return $importadas[$ruta] ??= $importarImagen($ruta, in_array($ruta, $conJpg, true));
        };

        $f = $viejo['feria'];
        // "Yacó 1478 esq. Almería" → calle y esquina
        [$calle, $esquina] = array_pad(array_map('trim', explode(' esq. ', $f['direccion'], 2)), 2, '');
        $p = $viejo['portada_sin_feria'];
        $c = $viejo['creaciones'];

        return [
            'modo' => $viejo['modo'],
            'sitio' => [
                'titulo' => $viejo['sitio']['titulo'],
                'descripcion' => $viejo['sitio']['descripcion'],
                'foto_compartir' => $imagen($viejo['sitio']['foto_compartir']),
            ],
            'feria' => [
                'titulo' => self::sinAnio($f['titulo']),
                'dias' => $f['dias'],
                'calle' => $calle,
                'esquina' => $esquina,
                // "Malvín, Montevideo" → "Malvín": la ciudad es fija
                'barrio' => preg_replace('/,\s*' . preg_quote($ciudad, '/') . '$/u', '', $f['barrio']),
                'mapa_url' => $f['mapa_url'],
                'folleto' => $imagen($f['folleto']),
                'folleto_texto' => $f['folleto_texto'],
                'nota_a_mano' => $f['nota_a_mano'],
                'antetitulo' => $f['antetitulo'],
                'extras' => $f['extras'],
            ],
            'portada_feria' => [
                'titulo' => $viejo['portada_feria']['titulo'],
                'bajada' => $viejo['portada_feria']['bajada'],
            ],
            'portada_sin_feria' => [
                'etiqueta' => $p['etiqueta'],
                'titulo' => $p['titulo'],
                'bajada' => $p['bajada'],
                'datos' => $p['datos'],
                'polaroids' => array_map(fn (array $polaroid) => ['foto' => $imagen($polaroid['foto']), 'texto' => $polaroid['texto']], $p['polaroids']),
                'aviso_feria' => $p['aviso_feria'],
                'aviso_feria_bajada' => $p['aviso_feria_bajada'],
            ],
            'sobre' => SobreMisCreaciones::POR_DEFECTO,
            'creaciones' => [
                'antetitulo' => $c['antetitulo'],
                'titulo' => $c['titulo'],
                'intro' => $c['intro'],
                'categorias' => array_map(
                    fn (array $categoria) => ['nombre' => $categoria['nombre'], 'texto' => $categoria['texto'], 'foto' => $imagen($categoria['foto'])],
                    $c['categorias'],
                ),
                'mas_antetitulo' => $c['mas_antetitulo'],
                'mas_texto' => $c['mas_texto'],
                'mas_boton' => $c['mas_boton'],
            ],
            'cuadro_contacto' => [
                'antetitulo_feria' => $viejo['cuadro_contacto']['antetitulo_feria'],
                'antetitulo_sin_feria' => $viejo['cuadro_contacto']['antetitulo_sin_feria'],
                'titulo' => $viejo['cuadro_contacto']['titulo'],
                'texto' => $viejo['cuadro_contacto']['texto'],
            ],
            'encabezado_preguntas' => TextosDelSitio::POR_DEFECTO['encabezado_preguntas'],
            'preguntas' => [],
            'catalogo' => TextosDelCatalogo::POR_DEFECTO,
            'pie' => [
                'titulo' => $viejo['pie']['frase'],
                // "DICAS · Creaciones artesanales…": el nombre del negocio va aparte
                'lema' => TextosDelSitio::POR_DEFECTO['pie']['lema'],
            ],
        ];
    }

    /** "Feria Navideña 2026" → "Feria Navideña": el año sale de las fechas */
    private static function sinAnio(string $titulo): string
    {
        return preg_replace('/\s+\d{4}$/', '', $titulo);
    }
}
