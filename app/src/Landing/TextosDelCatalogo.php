<?php

declare(strict_types=1);

namespace App\Landing;

use App\Vistas;

/**
 * La sección `catalogo` del documento de contenido: «Sobre nuestras creaciones», «Cómo comprar», el texto de entrega
 * y las plantillas del mensaje de WhatsApp de cada Creación. Son texto plano: una línea en blanco separa párrafos.
 */
final class TextosDelCatalogo
{
    /** Lo que puede usar una plantilla: {nombre}, {codigo} y {link}. El formulario y admin-contenido.js los toman de acá */
    public const MARCADORES = ['nombre', 'codigo', 'link'];

    /** La Disponibilidad (una clave de Vistas::DISPONIBILIDADES) que tiene su propia plantilla; las demás usan la general */
    private const PLANTILLAS = ['sin_stock' => 'whatsapp_sin_stock'];

    /**
     * Para un documento guardado antes de que existiera la sección. «Sobre nuestras creaciones» y «Cómo comprar»
     * quedan vacíos hasta que los cargue la carga inicial de los textos web o el admin: mientras tanto no se muestran.
     */
    public const POR_DEFECTO = [
        'sobre' => '',
        'como_comprar' => '',
        'entrega' => 'Retiro en Malvín o envío a todo el país',
        'whatsapp_creacion' => '¡Hola! Me interesa *{nombre}* ({codigo}): {link}',
        'whatsapp_sin_stock' => '¡Hola! ¿Va a volver a haber *{nombre}* ({codigo})? {link}',
    ];

    /**
     * El mensaje del botón de WhatsApp del detalle. Un marcador que no existe queda tal cual.
     * @param string $link la URL absoluta del detalle (Sitio::urlDeCreacion)
     */
    public static function mensaje(array $textos, array $creacion, string $link): string
    {
        return self::completar(self::plantilla($textos, $creacion['disponibilidad']), $creacion['nombre'], $creacion['codigo'], $link);
    }

    /**
     * La plantilla de una Disponibilidad: la de Sin stock para «Consultar si vuelve a haber», la general para las demás
     * (también Por encargo).
     * @throws \InvalidArgumentException si no es una Disponibilidad
     */
    public static function plantilla(array $textos, string $disponibilidad): string
    {
        if (!isset(Vistas::DISPONIBILIDADES[$disponibilidad])) {
            throw new \InvalidArgumentException("Disponibilidad desconocida: {$disponibilidad}");
        }

        return $textos[self::PLANTILLAS[$disponibilidad] ?? 'whatsapp_creacion'];
    }

    /** La plantilla con sus marcadores reemplazados */
    public static function completar(string $plantilla, string $nombre, string $codigo, string $link): string
    {
        // strtr reemplaza una sola vez: un nombre con "{codigo}" no se vuelve a reemplazar
        return strtr($plantilla, ['{nombre}' => $nombre, '{codigo}' => $codigo, '{link}' => $link]);
    }

    /** @return list<string> los marcadores de la plantilla que no existen, sin repetir ("precio" por {precio}) */
    public static function marcadoresDesconocidos(string $plantilla): array
    {
        preg_match_all('/\{([^{}\s]+)\}/u', $plantilla, $encontrados);

        return array_values(array_unique(array_diff($encontrados[1], self::MARCADORES)));
    }

    /** El bloque del pie de /catalogo y sus links desde el detalle se muestran solo con los dos textos */
    public static function completos(array $textos): bool
    {
        return trim($textos['sobre'] ?? '') !== '' && trim($textos['como_comprar'] ?? '') !== '';
    }

    /** @return list<string> los párrafos del texto (los separa una línea en blanco), sin los vacíos */
    public static function parrafos(string $texto): array
    {
        $parrafos = preg_split('/\n[ \t]*\n/', str_replace(["\r\n", "\r"], "\n", $texto));

        return array_values(array_filter(array_map('trim', $parrafos), fn (string $parrafo) => $parrafo !== ''));
    }
}
