<?php

declare(strict_types=1);

namespace App;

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
        /** Texto que ya aparece escrito al abrir WhatsApp */
        public readonly string $whatsappMensaje,
        public readonly string $zona,
    ) {
    }

    public static function load(string $file): self
    {
        return new self(...require $file);
    }

    public function instagramUrl(): string
    {
        return 'https://www.instagram.com/' . $this->instagram . '/';
    }

    public function whatsappUrl(): string
    {
        return 'https://wa.me/' . $this->whatsappNumero . '?text=' . rawurlencode($this->whatsappMensaje);
    }
}
