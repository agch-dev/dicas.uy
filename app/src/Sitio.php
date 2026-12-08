<?php

declare(strict_types=1);

namespace App;

use Psr\Http\Message\ServerRequestInterface;
use Slim\Routing\RouteContext;

/**
 * Identidad y contacto de DICAS (app/sitio.php). Está en el repo, no en la base:
 * cambia casi nunca. La usan el menú y el pie del sitio público.
 */
final class Sitio
{
    public function __construct(
        public readonly string $url,
        public readonly string $nombre,
        public readonly string $titulo,
        /** Usuario sin la @ */
        public readonly string $instagram,
        /** Con código de país (598), sin el 0 inicial, sin espacios ni + */
        public readonly string $whatsappNumero,
        public readonly string $telefonoVisible,
        /** Texto que ya aparece escrito al abrir WhatsApp desde los botones que no son de una Creación (menú, pie, landing) */
        public readonly string $whatsappMensaje,
        /** "Malvín, Montevideo": la última parte es la ciudad */
        public readonly string $zona,
        /** Las fechas y horarios de la Feria son de acá ("America/Montevideo") */
        public readonly string $zonaHoraria,
    ) {
    }

    public static function load(string $file): self
    {
        return new self(...require $file);
    }

    /** "Montevideo": se agrega a la dirección de la Feria */
    public function ciudad(): string
    {
        $partes = explode(',', $this->zona);

        return trim(end($partes));
    }

    public function instagramUrl(): string
    {
        return 'https://www.instagram.com/' . $this->instagram . '/';
    }

    /**
     * La URL absoluta del detalle de una Creación (el {link} del mensaje de WhatsApp), en el sitio donde se abrió:
     * esquema, host y subcarpeta salen del pedido, así en staging no lleva a dicas.uy.
     */
    public function urlDeCreacion(ServerRequestInterface $request, string $slug): string
    {
        $uri = $request->getUri();
        $base = $request->getAttribute(RouteContext::BASE_PATH) ?? '';

        return "{$uri->getScheme()}://{$uri->getAuthority()}{$base}/catalogo/producto/{$slug}";
    }

    /** @param ?string $mensaje otro mensaje en vez del general (el de una Creación, armado con TextosDelCatalogo::mensaje) */
    public function whatsappUrl(?string $mensaje = null): string
    {
        return 'https://wa.me/' . $this->whatsappNumero . '?text=' . rawurlencode($mensaje ?? $this->whatsappMensaje);
    }
}
