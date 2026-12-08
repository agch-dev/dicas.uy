<?php

declare(strict_types=1);

namespace App\Landing;

use App\Catalogo;
use App\Images\ImageStore;
use Intervention\Image\ImageManager;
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
    private const OTRO_NOMBRE = ['cemento' => 'decoracion'];

    /** Como ImageStore::storeRecorte de #42: {nombre}.webp hasta 1600 de ancho y {nombre}-thumb.webp de 800 */
    private const ANCHO = ImageStore::LARGE_SIZE;
    private const ANCHO_CHICA = 800;

    /** @var list<string> lo que hizo con cada foto, para el informe del script */
    public array $informe = [];

    /**
     * @param string $landing la carpeta de las imágenes de la landing (public/uploads/landing)
     * @param string $categorias la de las imágenes de las Categorías (public/uploads/categorias)
     */
    public function __construct(private PDO $db, private Contenido $contenido, private string $landing, private string $categorias)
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
        $json = $this->db->query('SELECT documento FROM landing_contenido WHERE id = 1')->fetchColumn();
        if ($json === false) {
            return false;
        }
        $documento = json_decode($json, true, flags: JSON_THROW_ON_ERROR);
        if (!self::faltaMigrar($documento)) {
            return false;
        }

        $this->contenido->guardar($this->convertir($documento));

        return true;
    }

    /**
     * El documento con las tarjetas migradas. Pone la foto de cada tarjeta como imagen de su Categoría, si no tiene.
     * @throws TarjetasSinCategoria antes de tocar las Categorías
     */
    public function convertir(array $documento): array
    {
        $categorias = array_column((new Catalogo($this->db))->categorias(), null, 'slug');
        $tarjetas = $documento['creaciones']['categorias'];

        $slugs = array_map(fn (array $tarjeta) => self::categoriaDe($tarjeta['nombre'], $categorias), $tarjetas);
        $sinCategoria = array_values(array_map(fn (array $tarjeta) => $tarjeta['nombre'], array_filter($tarjetas, fn ($tarjeta, $i) => $slugs[$i] === null, ARRAY_FILTER_USE_BOTH)));
        if ($sinCategoria) {
            throw new TarjetasSinCategoria($sinCategoria);
        }

        $nuevas = [];
        foreach ($tarjetas as $i => $tarjeta) {
            $categoria = $categorias[$slugs[$i]];
            if ($categoria['imagen'] !== null) {
                $this->informe[] = "{$tarjeta['nombre']} → {$categoria['nombre']}: la Categoría ya tiene imagen, se conserva";
            } elseif (($tarjeta['foto'] ?? '') !== '' && is_file($foto = "{$this->landing}/{$tarjeta['foto']}.webp")) {
                $imagen = $this->recortar($foto);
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
        $slug = self::OTRO_NOMBRE[mb_strtolower(trim($nombre))] ?? Catalogo::slug($nombre);

        return isset($categorias[$slug]) ? $slug : null;
    }

    /** El recorte 5:2 más grande, al centro, como lo guarda el admin de Categorías; devuelve el nombre base */
    private function recortar(string $foto): string
    {
        if (!is_dir($this->categorias)) {
            mkdir($this->categorias, 0755, true);
        }
        $nombre = bin2hex(random_bytes(8));
        $imagen = ImageManager::gd()->read($foto);
        $ancho = (int) min($imagen->width(), floor($imagen->height() * 5 / 2));
        $alto = (int) round($ancho * 2 / 5);
        $imagen->crop($ancho, $alto, intdiv($imagen->width() - $ancho, 2), intdiv($imagen->height() - $alto, 2))->scaleDown(width: self::ANCHO);
        $imagen->toWebp(quality: ImageStore::LARGE_QUALITY)->save("{$this->categorias}/{$nombre}.webp");
        $imagen->scaleDown(width: self::ANCHO_CHICA)->toWebp(quality: ImageStore::THUMB_QUALITY)->save("{$this->categorias}/{$nombre}-thumb.webp");

        return $nombre;
    }
}
