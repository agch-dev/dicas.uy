<?php

declare(strict_types=1);

namespace App\Admin;

use Closure;

/**
 * Los ítems de la navegación del admin (sidebar en computadora, panel en celular).
 * Los datos que muestra se piden recién cuando se dibuja el marco, y una sola vez.
 */
final class Navegacion
{
    private ?int $total = null;

    private ?bool $pendiente = null;

    /**
     * @param Closure(): int $totalCreaciones
     * @param Closure(): bool $importacionPendiente si hay una Importación empezada sin aplicar ni descartar
     */
    public function __construct(private Closure $totalCreaciones, private Closure $importacionPendiente)
    {
    }

    public function importacionPendiente(): bool
    {
        return $this->pendiente ??= ($this->importacionPendiente)();
    }

    /**
     * @param string $activo clave de la sección que se está viendo ('' si ninguna)
     * @return list<array{clave: string, texto: string, ruta: string, icono: string, activo: bool, nota: ?string, aviso: bool}>
     *         `nota` va a la derecha del ítem; `aviso` la resalta en dorado
     */
    public function items(string $activo): array
    {
        $pendiente = $this->importacionPendiente();
        $items = [
            ['clave' => 'creaciones', 'texto' => 'Creaciones', 'ruta' => '/admin/creaciones', 'icono' => 'shirt',
                'nota' => $pendiente ? '1 pendiente' : (string) ($this->total ??= ($this->totalCreaciones)()), 'aviso' => $pendiente],
            ['clave' => 'categorias', 'texto' => 'Categorías', 'ruta' => '/admin/categorias', 'icono' => 'tags',
                'nota' => null, 'aviso' => false],
            ['clave' => 'contenido', 'texto' => 'Contenido del sitio', 'ruta' => '/admin/contenido', 'icono' => 'template',
                'nota' => null, 'aviso' => false],
        ];

        return array_map(fn (array $item) => $item + ['activo' => $item['clave'] === $activo], $items);
    }
}
