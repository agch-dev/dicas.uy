<?php

declare(strict_types=1);

namespace App\Landing;

use App\Sitio;

/**
 * El JSON-LD de schema.org de la landing (como datos_estructurados() de dicas-landing): DICAS como
 * LocalBusiness y, con Feria, la Feria como Event.
 */
final class DatosEstructurados
{
    /** @param ?Feria $feria la Feria si la landing la muestra; sin Feria, null */
    public static function json(Sitio $sitio, array $documento, ?Feria $feria): string
    {
        $negocio = [
            '@type' => 'LocalBusiness',
            '@id' => $sitio->url . '/#dicas',
            'name' => $sitio->nombre,
            'description' => $documento['sitio']['descripcion'],
            'url' => $sitio->url,
            'logo' => $sitio->url . '/LogoDicas_blanco.png',
            'image' => self::imagenJpg($sitio, $documento['sitio']['foto_compartir']),
            'telephone' => '+' . $sitio->whatsappNumero,
            'address' => ['@type' => 'PostalAddress', 'addressLocality' => $sitio->ciudad(), 'addressCountry' => 'UY'],
            'areaServed' => $sitio->ciudad(),
            'sameAs' => [$sitio->instagramUrl()],
        ];
        $grafo = [$negocio];

        if ($feria !== null) {
            $dias = $feria->dias();
            $grafo[] = [
                '@type' => 'Event',
                'name' => $feria->tituloConAnio(),
                'description' => $documento['portada_feria']['bajada'],
                'startDate' => $dias[0]['abre']->format('c'),
                'endDate' => end($dias)['cierra']->format('c'),
                'eventStatus' => 'https://schema.org/EventScheduled',
                'eventAttendanceMode' => 'https://schema.org/OfflineEventAttendanceMode',
                'image' => [self::imagenJpg($sitio, $feria->folleto())],
                'isAccessibleForFree' => true,
                'location' => [
                    '@type' => 'Place',
                    'name' => $feria->calleConEsquina(),
                    'address' => [
                        '@type' => 'PostalAddress',
                        'streetAddress' => $feria->calleConEsquina(),
                        'addressLocality' => $feria->barrioConCiudad(),
                        'addressCountry' => 'UY',
                    ],
                ],
                'organizer' => ['@id' => $negocio['@id']],
            ];
        }

        // JSON_HEX_TAG: un "</script>" del contenido no cierra el bloque
        return json_encode(
            ['@context' => 'https://schema.org', '@graph' => $grafo],
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT | JSON_HEX_TAG | JSON_THROW_ON_ERROR,
        );
    }

    /** URL absoluta del JPG de una imagen de la landing: og:image no siempre acepta WebP */
    public static function imagenJpg(Sitio $sitio, string $imagen): string
    {
        return $sitio->url . Imagen::ruta($imagen, 'jpg');
    }
}
