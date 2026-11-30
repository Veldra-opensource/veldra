<?php

declare(strict_types=1);

namespace AtlasTorrent\Tasks;

use AtlasTorrent\Core\Scheduler\Task;

/**
 * Sauvegarde automatique des deux bases et des fichiers déposés.
 *
 * Délègue à bin/backup : dumps `atlas_web` et `atlas_tracker` compressés,
 * archive des uploads, vérification immédiate de chaque production et
 * rotation selon `BACKUP_RETENTION_DAYS` (14 jours par défaut).
 *
 * Exécution quotidienne : le backup est coûteux, la rétention est là pour
 * couvrir la fenêtre de restauration, pas pour durer plus longtemps.
 */
final class BackupTask implements Task
{
    public function __construct(private readonly string $basePath)
    {
    }

    public function name(): string
    {
        return 'backup';
    }

    public function interval(): int
    {
        return 1440;
    }

    public function run(): string
    {
        $script = $this->basePath . '/bin/backup';

        if (!is_file($script)) {
            return 'bin/backup introuvable, ignoré.';
        }

        $sortie = [];
        $code = 0;

        exec(PHP_BINARY . ' ' . escapeshellarg($script) . ' 2>&1', $sortie, $code);

        $derniereLigne = $sortie !== [] ? (string) end($sortie) : '';

        if ($code !== 0) {
            throw new \RuntimeException('Backup échoué : ' . implode(' | ', $sortie));
        }

        return $derniereLigne !== '' ? $derniereLigne : 'Sauvegarde terminée.';
    }
}
