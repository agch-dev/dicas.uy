<?php

declare(strict_types=1);

namespace App\Products;

use PDO;

final class ProductRepository
{
    public function __construct(private PDO $db)
    {
    }

    /** Todos los productos, más nuevos primero, con `cover` = nombre de su foto principal (o null). */
    public function all(): array
    {
        return $this->db->query(
            'SELECT p.*,
                (SELECT i.filename FROM product_images i WHERE i.product_id = p.id ORDER BY i.position LIMIT 1) AS cover
             FROM products p
             ORDER BY p.created_at DESC, p.id DESC'
        )->fetchAll();
    }

    /** El producto con `images` = lista de nombres de sus fotos en orden, o null si no existe. */
    public function findBySlug(string $slug): ?array
    {
        $stmt = $this->db->prepare('SELECT * FROM products WHERE slug = ?');
        $stmt->execute([$slug]);
        $product = $stmt->fetch();

        if ($product === false) {
            return null;
        }

        $product['images'] = $this->imagesOf((int) $product['id']);

        return $product;
    }

    /** @param list<string> $images nombres devueltos por ImageStore::store, la primera es la principal */
    public function create(string $name, ?string $description, ?string $price, array $images): int
    {
        $this->db->beginTransaction();

        $this->db->prepare('INSERT INTO products (slug, name, description, price) VALUES (?, ?, ?, ?)')
            ->execute([$this->uniqueSlug($name), $name, $description, $price]);
        $id = (int) $this->db->lastInsertId();

        $insertImage = $this->db->prepare('INSERT INTO product_images (product_id, filename, position) VALUES (?, ?, ?)');
        foreach ($images as $position => $filename) {
            $insertImage->execute([$id, $filename, $position]);
        }

        $this->db->commit();

        return $id;
    }

    /** Borra el producto y devuelve los nombres de sus fotos, para borrarlas del disco. */
    public function delete(int $id): array
    {
        $images = $this->imagesOf($id);
        $this->db->prepare('DELETE FROM products WHERE id = ?')->execute([$id]);

        return $images;
    }

    /** @return list<string> */
    private function imagesOf(int $productId): array
    {
        $stmt = $this->db->prepare('SELECT filename FROM product_images WHERE product_id = ? ORDER BY position');
        $stmt->execute([$productId]);

        return $stmt->fetchAll(PDO::FETCH_COLUMN);
    }

    /** "Vestido Azul Ñandú" → "vestido-azul-nandu" (o "vestido-azul-nandu-2" si ya existe) */
    private function uniqueSlug(string $name): string
    {
        $text = strtr(mb_strtolower($name), ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n']);
        $base = trim(preg_replace('/[^a-z0-9]+/', '-', $text), '-') ?: 'producto';

        $exists = $this->db->prepare('SELECT 1 FROM products WHERE slug = ?');
        $slug = $base;
        for ($n = 2; $exists->execute([$slug]) && $exists->fetchColumn(); $n++) {
            $slug = "{$base}-{$n}";
        }

        return $slug;
    }
}
