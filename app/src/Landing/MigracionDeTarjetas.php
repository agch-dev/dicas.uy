<?php

declare(strict_types=1);

namespace App\Landing;

use App\Catalogo;
use App\Categorias;
use App\Images\ImageStore;
use PDO;

/**
 * Pasa las tarjetas de Creaciones del documento de (nombre, texto, foto) a (Categoría del Catálogo, texto): el nombre
 * y la imagen pasan a ser los de la Categoría. Cada tarjeta va a la Categoría que se llama como ella («Cemento» va a
 * Decoración), y su foto pasa a ser la imagen de esa Categoría, recortada al centro en 5:2, si todavía no tiene una.
 * Se corre una vez, con app/bin/migrar-tarjetas-de-creaciones.php; la carga inicial también pasa por acá.
 */
final class MigracionDeTarjetas
{
    /** Las tarjetas que no se llaman como su Categoría, por nombre en minúsculas */
    private const CATEGORIA_POR_NOMBRE = ['cemento' => 'decoracion'];

    /** @var list<string> lo que hizo con cada foto, para el informe del script */
    public array $informe = [];

    /**
     * @param string $landing la carpeta de las imágenes de la landing (public/uploads/landing)
     * @param ImageStore $categorias la de las imágenes de las Categorías (public/uploads/categorias)
     */
    public function __construct(private PDO $db, private Contenido $contenido, private string $landing, private ImageStore $categorias)
    {
    }

    /**
     * Migra el documento guardado y publica el snapshot.
     * @return bool false si no había nada que migrar (no hay documento o ya está migrado)
     * @throws TarjetasSinCategoria sin tocar el documento ni las Categorías
     * @throws DocumentoInvalido si el documento migrado no es válido
     */
    public function correr(): bool
    {
        $documento = $this->contenido->deLaBase();
        if ($documento === null || !self::faltaMigrar($documento)) {
            return false;
        }

        $this->contenido->guardar($this->convertir($documento));

        return true;
    }

    /**
     * El documento con las tarjetas migradas. Pone la foto de cada tarjeta como imagen de su Categoría, si no tiene.
     * Las tarjetas que ya tienen su Categoría quedan como están.
     * @throws TarjetasSinCategoria antes de tocar las Categorías
     */
    public function convertir(array $documento): array
    {
        $categorias = array_column((new Catalogo($this->db))->categorias(), null, 'slug');
        $tarjetas = $documento['creaciones']['categorias'];

        $slugs = array_map(fn (array $tarjeta) => $tarjeta['categoria'] ?? self::categoriaDe($tarjeta['nombre'], $categorias), $tarjetas);
        $sinCategoria = [];
        foreach ($tarjetas as $i => $tarjeta) {
            if ($slugs[$i] === null) {
                $sinCategoria[] = $tarjeta['nombre'];
            }
        }
        if ($sinCategoria) {
            throw new TarjetasSinCategoria($sinCategoria);
        }

        $nuevas = [];
        foreach ($tarjetas as $i => $tarjeta) {
            if (isset($tarjeta['categoria'])) {
                $nuevas[] = $tarjeta;
                continue;
            }
            $categoria = $categorias[$slugs[$i]];
            if ($categoria['imagen'] !== null) {
                $this->informe[] = "{$tarjeta['nombre']} → {$categoria['nombre']}: la Categoría ya tiene imagen, se conserva";
            } elseif (($tarjeta['foto'] ?? '') !== '' && is_file($foto = "{$this->landing}/{$tarjeta['foto']}.webp")) {
                // El recorte 5:2 más grande, al centro, como lo guarda el admin de Categorías
                $imagen = $this->categorias->storeRecorte(file_get_contents($foto), null, Categorias::PROPORCION_IMAGEN);
                $this->db->prepare('UPDATE categorias SET imagen = ? WHERE slug = ?')->execute([$imagen, $categoria['slug']]);
                $categorias[$categoria['slug']]['imagen'] = $imagen;
                $this->informe[] = "{$tarjeta['nombre']} → {$categoria['nombre']}: la foto {$tarjeta['foto']} pasa a ser su imagen ({$imagen})";
            } else {
                $this->informe[] = "{$tarjeta['nombre']} → {$categoria['nombre']}: sin foto, queda el placeholder";
            }
            $nuevas[] = ['categoria' => $categoria['slug'], 'texto' => $tarjeta['texto']];
        }
        $documento['creaciones']['categorias'] = $nuevas;

        return $documento;
    }

    /** Si alguna tarjeta todavía tiene la forma vieja (sin Categoría) */
    public static function faltaMigrar(array $documento): bool
    {
        foreach ($documento['creaciones']['categorias'] ?? [] as $tarjeta) {
            if (!isset($tarjeta['categoria'])) {
                return true;
            }
        }

        return false;
    }

    /** @param array<string, array{nombre: string}> $categorias por slug */
    private static function categoriaDe(string $nombre, array $categorias): ?string
    {
        $slug = self::CATEGORIA_POR_NOMBRE[mb_strtolower(trim($nombre))] ?? Catalogo::slug($nombre);

        return isset($categorias[$slug]) ? $slug : null;
    }
}
