<?php

declare(strict_types=1);

namespace App\Twig;

/**
 * Filtro `con_instagram`: escapa el texto y convierte cada @usuario en un link a su perfil
 * (como e_con_instagram() de dicas-landing). Los usuarios de Instagram no terminan en punto,
 * así que el punto final de una oración queda afuera del link; un mail (x@y.com) no se toca.
 */
final class Instagram
{
    public static function conLinks(string $texto): string
    {
        return preg_replace_callback(
            '/(?<![\w@])@([A-Za-z0-9_](?:[A-Za-z0-9_.]*[A-Za-z0-9_])?)/',
            fn (array $m) => '<a href="https://www.instagram.com/' . $m[1] . '/" target="_blank" rel="noopener">@' . $m[1] . '</a>',
            htmlspecialchars($texto, ENT_QUOTES, 'UTF-8'),
        );
    }
}
