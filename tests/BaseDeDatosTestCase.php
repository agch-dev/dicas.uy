<?php

declare(strict_types=1);

namespace Tests;

use App\Database;
use App\Migrator;
use PDO;
use PHPUnit\Framework\TestCase;

/**
 * Cada test arranca con una base vacía y todas las migraciones aplicadas.
 * Usa la base `galeria_test` (ver README); se puede cambiar con las variables TEST_DB_*.
 */
abstract class BaseDeDatosTestCase extends TestCase
{
    protected PDO $db;

    /** @var list<string> migraciones aplicadas al preparar el test */
    protected array $migraciones;

    protected function setUp(): void
    {
        $this->db = Database::connect([
            'host' => getenv('TEST_DB_HOST') ?: 'db',
            'port' => (int) (getenv('TEST_DB_PORT') ?: 3306),
            'name' => getenv('TEST_DB_NAME') ?: 'galeria_test',
            'user' => getenv('TEST_DB_USER') ?: 'galeria',
            'password' => getenv('TEST_DB_PASSWORD') ?: 'galeria',
        ]);

        $this->db->exec('SET FOREIGN_KEY_CHECKS = 0');
        foreach ($this->db->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $tabla) {
            $this->db->exec("DROP TABLE `{$tabla}`");
        }
        $this->db->exec('SET FOREIGN_KEY_CHECKS = 1');

        $this->migraciones = (new Migrator($this->db, dirname(__DIR__) . '/app/migrations'))->run();
    }
}
