<?php

declare(strict_types=1);

namespace App\Landing;

/**
 * La sección `catalogo` del documento de contenido: «Sobre nuestras creaciones», «Cómo comprar», el texto de entrega
 * y las plantillas del mensaje de WhatsApp de cada Creación. Son texto plano: una línea en blanco separa párrafos.
 */
final class TextosDelCatalogo
{
    /** Lo que puede usar una plantilla: {nombre}, {codigo} y {link} */
    public const MARCADORES = ['nombre', 'codigo', 'link'];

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
     * El mensaje del botón de WhatsApp del detalle: la plantilla de Sin stock si la Creación está Sin stock,
     * y la general si no (también Por encargo). Un marcador que no existe queda tal cual.
     * @param string $link la URL absoluta del detalle
     */
    public static function mensaje(array $textos, array $creacion, string $link): string
    {
        $plantilla = $creacion['disponibilidad'] === 'sin_stock' ? $textos['whatsapp_sin_stock'] : $textos['whatsapp_creacion'];

        // strtr reemplaza una sola vez: un nombre con "{codigo}" no se vuelve a reemplazar
        return strtr($plantilla, ['{nombre}' => $creacion['nombre'], '{codigo}' => $creacion['codigo'], '{link}' => $link]);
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
