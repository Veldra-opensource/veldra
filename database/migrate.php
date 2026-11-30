<?php

declare(strict_types=1);

use AtlasTorrent\Core\Config;
use AtlasTorrent\Core\Database\Connection;
use AtlasTorrent\Core\Database\Migrator;
use AtlasTorrent\Core\Env;
use AtlasTorrent\Core\Log\Logger;

/**
 * Lanceur de migrations.
 *
 * Usage :
 *   php database/migrate.php            applique les migrations en attente
 *   php database/migrate.php --rollback annule le dernier lot
 *   php database/migrate.php --status   liste l'état de chaque migration
 *   php database/migrate.php --seed     exécute les seeders
 *
 * Se connecte avec le compte de migration, seul porteur des privilèges DDL :
 * le compte applicatif ne peut pas modifier le schéma (SECURITY.md).
 */

if (PHP_SAPI !== 'cli') {
    exit("Ce script s'exécute en ligne de commande uniquement.\n");
}

$basePath = dirname(__DIR__);

require $basePath . '/vendor/autoload.php';

Env::load($basePath . '/.env');

$config = new Config($basePath . '/config');
$config->load();

$logger = new Logger($basePath . '/storage/logs', 'error');
$connection = new Connection((array) $config->get('database.connections.migration', []), $logger);
$migrator = new Migrator($connection, __DIR__ . '/migrations');

$command = $argv[1] ?? '--up';

try {
    match ($command) {
        '--up', '--migrate' => runUp($migrator),
        '--rollback' => runRollback($migrator),
        '--status' => showStatus($migrator),
        '--seed' => runSeeders($connection, __DIR__ . '/seeders'),
        default => exit("Commande inconnue : {$command}\n"),
    };
} catch (Throwable $exception) {
    fwrite(STDERR, "\n\033[31mÉchec :\033[0m " . $exception->getMessage() . "\n");
    exit(1);
}

function runUp(Migrator $migrator): void
{
    $applied = $migrator->up();

    if ($applied === []) {
        echo "Aucune migration en attente.\n";

        return;
    }

    foreach ($applied as $name) {
        echo "  \033[32m✓\033[0m {$name}\n";
    }

    printf("\n%d migration(s) appliquée(s).\n", count($applied));
}

function runRollback(Migrator $migrator): void
{
    $reverted = $migrator->rollback();

    if ($reverted === []) {
        echo "Rien à annuler.\n";

        return;
    }

    foreach ($reverted as $name) {
        echo "  \033[33m↩\033[0m {$name}\n";
    }

    printf("\n%d migration(s) annulée(s).\n", count($reverted));
}

function showStatus(Migrator $migrator): void
{
    foreach ($migrator->status() as $name => $state) {
        printf(
            "  %s %-50s %s\n",
            $state['applied'] ? "\033[32m✓\033[0m" : "\033[90m·\033[0m",
            $name,
            $state['description'],
        );
    }
}

function runSeeders(Connection $connection, string $path): void
{
    $files = glob($path . '/*.php') ?: [];
    sort($files);

    foreach ($files as $file) {
        $seeder = require $file;
        $count = $seeder($connection);

        printf("  \033[32m✓\033[0m %-45s %d enregistrement(s)\n", basename($file, '.php'), $count);
    }
}
