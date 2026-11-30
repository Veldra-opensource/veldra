<?php

declare(strict_types=1);

namespace AtlasTorrent\Core\Database;

use RuntimeException;

/**
 * Exécute et annule les migrations.
 *
 * Les migrations appliquées sont consignées en base avec leur lot (`batch`),
 * ce qui permet d'annuler d'un coup le dernier groupe déployé.
 */
final class Migrator
{
    private const TABLE = 'migrations';

    public function __construct(
        private readonly Connection $connection,
        private readonly string $path,
    ) {
    }

    /**
     * Applique les migrations en attente.
     *
     * @return array<int, string> Migrations appliquées.
     */
    public function up(): array
    {
        $this->ensureRegistry();

        $applied = $this->appliedNames();
        $batch = $this->currentBatch() + 1;
        $ran = [];

        foreach ($this->available() as $name => $migration) {
            if (in_array($name, $applied, true)) {
                continue;
            }

            // Pas de transaction ici : MySQL valide implicitement toute
            // instruction DDL, si bien qu'un rollback ne défairait rien tout en
            // donnant une fausse impression d'atomicité. Une migration doit
            // donc rester courte et ne toucher qu'une table.
            $migration->up($this->connection);

            $this->connection->execute(
                'INSERT INTO `' . self::TABLE . '` (`migration`, `batch`, `applied_at`) VALUES (:m, :b, NOW())',
                ['m' => $name, 'b' => $batch],
            );

            $ran[] = $name;
        }

        return $ran;
    }

    /**
     * Annule le dernier lot appliqué.
     *
     * @return array<int, string> Migrations annulées.
     */
    public function rollback(): array
    {
        $this->ensureRegistry();

        $batch = $this->currentBatch();

        if ($batch === 0) {
            return [];
        }

        $rows = $this->connection->select(
            'SELECT `migration` FROM `' . self::TABLE . '` WHERE `batch` = :b ORDER BY `id` DESC',
            ['b' => $batch],
        );

        $available = $this->available();
        $reverted = [];

        foreach ($rows as $row) {
            $name = (string) $row['migration'];

            if (!isset($available[$name])) {
                throw new RuntimeException("Migration introuvable pour annulation : {$name}");
            }

            $available[$name]->down($this->connection);

            $this->connection->execute(
                'DELETE FROM `' . self::TABLE . '` WHERE `migration` = :m',
                ['m' => $name],
            );

            $reverted[] = $name;
        }

        return $reverted;
    }

    /**
     * @return array<string, array{applied: bool, description: string}>
     */
    public function status(): array
    {
        $this->ensureRegistry();

        $applied = $this->appliedNames();
        $status = [];

        foreach ($this->available() as $name => $migration) {
            $status[$name] = [
                'applied' => in_array($name, $applied, true),
                'description' => $migration->description(),
            ];
        }

        return $status;
    }

    /**
     * Migrations présentes sur le disque, triées par nom de fichier.
     *
     * @return array<string, Migration>
     */
    private function available(): array
    {
        $files = glob($this->path . '/*.php') ?: [];
        sort($files);

        $migrations = [];

        foreach ($files as $file) {
            $migration = require $file;

            if (!$migration instanceof Migration) {
                throw new RuntimeException(
                    sprintf('Le fichier %s doit retourner une instance de Migration.', basename($file))
                );
            }

            $migrations[basename($file, '.php')] = $migration;
        }

        return $migrations;
    }

    /**
     * @return array<int, string>
     */
    private function appliedNames(): array
    {
        return array_map(
            static fn (array $row): string => (string) $row['migration'],
            $this->connection->select('SELECT `migration` FROM `' . self::TABLE . '`'),
        );
    }

    private function currentBatch(): int
    {
        return (int) $this->connection->scalar('SELECT COALESCE(MAX(`batch`), 0) FROM `' . self::TABLE . '`');
    }

    private function ensureRegistry(): void
    {
        $this->connection->execute(
            'CREATE TABLE IF NOT EXISTS `' . self::TABLE . '` (
                `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
                `migration` VARCHAR(191) NOT NULL,
                `batch` INT UNSIGNED NOT NULL,
                `applied_at` DATETIME NOT NULL,
                PRIMARY KEY (`id`),
                UNIQUE KEY `uniq_migration` (`migration`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );
    }
}
