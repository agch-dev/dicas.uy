<?php

declare(strict_types=1);

namespace App;

use PDO;

/**
 * Aplica los archivos de app/migrations/*.sql que todavía no se corrieron, en orden alfabético.
 * Cada archivo se aplica una sola vez; se registra en la tabla `migrations`.
 */
final class Migrator
{
    public function __construct(private PDO $db, private string $dir)
    {
    }

    /** @return list<string> nombres de las migraciones aplicadas en esta corrida */
    public function run(): array
    {
        $this->db->exec(
            'CREATE TABLE IF NOT EXISTS migrations (
                name VARCHAR(191) PRIMARY KEY,
                applied_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
            )'
        );
        $done = $this->db->query('SELECT name FROM migrations')->fetchAll(PDO::FETCH_COLUMN);

        $files = glob($this->dir . '/*.sql');
        sort($files);

        $applied = [];
        foreach ($files as $file) {
            $name = basename($file);
            if (in_array($name, $done, true)) {
                continue;
            }

            // Una sentencia por vez: si una falla, PDO lo reporta (con varias juntas puede no hacerlo)
            foreach (preg_split('/;\s*$/m', file_get_contents($file)) as $statement) {
                if (trim($statement) !== '') {
                    $this->db->exec($statement);
                }
            }

            $this->db->prepare('INSERT INTO migrations (name) VALUES (?)')->execute([$name]);
            $applied[] = $name;
        }

        return $applied;
    }
}
